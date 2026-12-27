<?php
// Asks every route as an administrator, a writer, a person, a stranger and nobody, with right and wrong input, on a test panel.
// docker cp tests <panel>:/tmp/news-tests && docker exec <panel> php /tmp/news-tests/rules.php
// It makes people and notes of its own and removes them. The settings are put back at the end. No letter leaves: they go into the memory of this script. No node is asked either.
use Carbon\CarbonImmutable as Time;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use News\Auto;
use News\Desk;
use News\Letter;
use News\Letters;
use News\Measure;
use News\Models\Note;
use News\Options;
use News\SendLetter;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
$app->bind(\Illuminate\Routing\Middleware\ThrottleRequests::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
$tag = bin2hex(random_bytes(3));
// The panel's own schedule waits meanwhile: it would measure our nodes and send our letters.
$app->make(\Illuminate\Contracts\Console\Kernel::class)->all();
$minute = collect($app->make(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($event): bool => $event->description === 'news:minute');
$minute->expiresAt = 15;
for ($n = 0; ! $minute->mutex->create($minute); $n++) { if ($n > 90) { exit("the schedule does not let go\n"); } sleep(1); }
$argv = ['people.php', 'add', $tag];
require __DIR__.'/people.php';

$asked = $wrong = 0;
$see = function (string $name, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want, 320).', got '.json_encode($got, 320)."\n"; }
};
$ask = function (?User $user, string $method, string $path, array $body = []) use ($app, $kernel): array {
    $r = Request::create($path, $method, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'en'], content: json_encode($body));
    $app->instance('request', $r); $app['auth']->forgetGuards(); if ($user) $app['auth']->guard('web')->setUser($user);
    $a = $kernel->handle($r);
    return [$a->getStatusCode(), json_decode((string) $a->getContent(), true), (string) $a->getContent(), $a];
};
$c = '/api/client/extensions/news'; $d = "$c/desk"; $s = '/api/admin/extensions/news';
$fields = fn (array $answer): array => array_column(array_column($answer[1]['errors'] ?? [], 'meta'), 'source_field');
$who = fn (string $name): User => User::query()->where('username', "$name-$tag")->firstOrFail();
[$admin, $person, $stranger] = [$who('news-admin'), $who('news-person'), $who('news-stranger')];
$server = Server::query()->where('name', "News server $tag")->firstOrFail();
$node = Node::query()->where('name', "News node $tag")->firstOrFail();
DB::table('newsx_people')->whereIn('user_id', [$person->id, $stranger->id])->delete();
$before = Options::all();
$rows = DB::table('newsx_nodes')->get()->map(fn ($row) => (array) $row)->all();
$last = (int) Note::query()->max('id');
$body = fn (array $more = []): array => $more + ['published' => true, 'kind' => 'info', 'place' => 'everywhere', 'targets' => [], 'texts' => ['en' => ['title' => 'Hello', 'text' => 'Text'], 'de' => ['title' => 'Hallo', 'text' => '']], 'main' => 'en',
    'link' => null, 'signin' => false, 'status' => false, 'closable' => true, 'pinned' => false, 'starts_at' => null, 'ends_at' => null, 'ahead' => 0, 'repeat' => 'none', 'repeat_until' => null, 'zone' => 'Europe/Vienna', 'mail' => false];
$titles = fn (array $answer): array => array_values(array_intersect(array_column($answer[1]['notes'] ?? [], 'title'), ['Hello', 'List', 'Mine', 'Other', 'Boss', 'Guest', 'Later', 'Draft', 'Down', 'Clock']));
$at = fn (string $when): string => Time::parse($when)->toAtomString();

try {
    // Who may what
    foreach ([['GET', "$c/now"], ['GET', "$c/all"], ['POST', "$c/seen"], ['PUT', "$c/mail"], ['GET', $d], ['POST', $d], ['GET', "$s/options"], ['GET', "$s/writers"]] as [$method, $path]) { $see("nobody $method $path", 401, $ask(null, $method, $path)[0]); }
    $note = $ask($admin, 'POST', $d, $body());
    $see('write', 201, $note[0]); $id = $note[1]['id'];
    foreach ([['GET', $d], ['POST', $d], ['GET', "$d/people?place=admins"], ['GET', "$d/targets/servers"], ['GET', "$d/$id"], ['PUT', "$d/$id"], ['DELETE', "$d/$id"], ['POST', "$d/$id/end"], ['POST', "$d/$id/updates"], ['DELETE', "$d/$id/updates/1"]] as [$method, $path]) {
        $see("person $method $path", 404, $ask($person, $method, $path, $body())[0]);
    }
    foreach ([['GET', 'options'], ['PUT', 'options'], ['PUT', 'things'], ['POST', 'checks'], ['POST', 'checks/try'], ['PUT', 'checks/1'], ['DELETE', 'checks/1'], ['DELETE', 'guests'], ['GET', 'writers'], ['POST', 'writers'], ['DELETE', "writers/{$person->id}"]] as [$method, $path]) { $see("person admin $method $path", 403, $ask($person, $method, "$s/$path")[0]); }

    // A writer writes, and gets nothing else
    $see('writer unknown', ['who'], $fields($ask($admin, 'POST', "$s/writers", ['who' => 'nobody-at-all'])));
    $see('writer is admin', ['who'], $fields($ask($admin, 'POST', "$s/writers", ['who' => "news-admin-$tag"])));
    $see('writer by email', 200, $ask($admin, 'POST', "$s/writers", ['who' => "news-stranger-$tag@example.test"])[0]);
    $see('writer reads', 200, $ask($stranger, 'GET', $d)[0]);
    $see('writer is told', true, $ask($stranger, 'GET', "$c/now")[1]['writer']);
    $see('writer has no settings', 403, $ask($stranger, 'GET', "$s/options")[0]);
    $see('names only', ['id', 'name'], array_keys($ask($admin, 'GET', "$d/targets/nodes?search=News")[1]['targets'][0] ?? []));
    $see('percent sign is a letter', [], $ask($admin, 'GET', "$d/targets/nodes?search=%25")[1]['targets']);
    $see('writer removed', 204, $ask($admin, 'DELETE', "$s/writers/{$stranger->id}")[0]);
    $see('no writer any more', 404, $ask($stranger, 'GET', $d)[0]);

    // What does not fit
    $see('empty', true, count($fields($ask($admin, 'POST', $d, []))) > 5);
    foreach ([
        'title of the first language' => [['texts' => ['en' => ['title' => ' ']]], 'texts.en.title'], 'text without title' => [['texts' => ['en' => ['title' => 'a'], 'de' => ['title' => '', 'text' => 'b']]], 'texts.de.title'],
        'kind' => [['kind' => 'loud'], 'kind'], 'place' => [['place' => 'moon'], 'place'], 'language' => [['main' => 'xx'], 'main'], 'zone' => [['zone' => 'Mars/One'], 'zone'],
        'script link' => [['link' => 'javascript:alert(1)'], 'link'], 'link with mark' => [['link' => 'https://a.example/"><script>'], 'link'], 'long title' => [['texts' => ['en' => ['title' => str_repeat('a', 121)]]], 'texts.en.title'],
        'no nodes' => [['place' => 'nodes'], 'targets'], 'unknown node' => [['place' => 'nodes', 'targets' => [999999]], 'targets'], 'work without end' => [['kind' => 'work', 'starts_at' => $at('+1 day')], 'ends_at'],
        'ends before' => [['starts_at' => $at('+2 day'), 'ends_at' => $at('+1 day')], 'ends_at'], 'longer than a day, daily' => [['kind' => 'work', 'repeat' => 'daily', 'starts_at' => $at('+1 day'), 'ends_at' => $at('+3 day')], 'ends_at'],
        'last before first' => [['kind' => 'work', 'repeat' => 'daily', 'starts_at' => $at('+3 day'), 'ends_at' => $at('+3 day 1 hour'), 'repeat_until' => $at('+1 day')], 'repeat_until'],
    ] as $name => [$more, $field]) { $answer = $ask($admin, 'POST', $d, $body($more)); $see("refused: $name", [422, true], [$answer[0], in_array($field, $fields($answer), true)]); }

    // Who sees what
    $make = fn (string $title, array $more): int => $ask($admin, 'POST', $d, $body($more + ['texts' => ['en' => ['title' => $title, 'text' => '']]]))[1]['id'];
    $make('List', ['place' => 'list']); $mine = $make('Mine', ['place' => 'servers', 'targets' => [$server->id]]);
    $make('Other', ['place' => 'nodes', 'targets' => [Node::query()->whereKeyNot($node->id)->value('id')]]);
    $boss = $make('Boss', ['place' => 'admins', 'signin' => true, 'status' => true]); $guest = $make('Guest', ['place' => 'signin']);
    $make('Later', ['starts_at' => $at('+1 day')]); $make('Draft', ['published' => false]);
    $sorted = function (array $all): array { sort($all); return $all; };
    $see('person sees', ['Hello', 'List', 'Mine'], $sorted($titles($ask($person, 'GET', "$c/now"))));
    $see('stranger sees', ['Hello', 'List'], $sorted($titles($ask($stranger, 'GET', "$c/now"))));
    $see('stranger, server of another', ['Hello', 'List'], $sorted($titles($ask($stranger, 'GET', "$c/now?server={$server->uuidShort}"))));
    $see('administrator sees', ['Boss', 'Hello', 'List'], $sorted($titles($ask($admin, 'GET', "$c/now"))));
    $see('administrator on the server', ['Boss', 'Hello', 'List', 'Mine'], $sorted($titles($ask($admin, 'GET', "$c/now?server={$server->uuidShort}"))));
    $see('all, stranger', ['Hello', 'List'], $sorted($titles($ask($stranger, 'GET', "$c/all"))));
    $see('language', 'Hallo', collect($ask($person, 'GET', "$c/now?language=de")[1]['notes'])->firstWhere('id', $id)['title']);
    $see('falls back', 'Mine', collect($ask($person, 'GET', "$c/now?language=ar")[1]['notes'])->firstWhere('id', $mine)['title']);
    $see('guests see', ['Guest'], $titles($ask(null, 'GET', '/status/sign-in.json')));
    $see('admins only stays inside', [false, false], [Note::query()->find($boss)->signin, Note::query()->find($boss)->status]);

    // Reading and closing
    $unread = $ask($person, 'GET', "$c/now")[1]['unread'];
    $see('close of another', 404, $ask($stranger, 'POST', "$c/notes/$mine/close")[0]);
    $see('close', 204, $ask($person, 'POST', "$c/notes/$mine/close")[0]);
    $see('closed', false, in_array('Mine', $titles($ask($person, 'GET', "$c/now")), true));
    $see('one less', $unread - 1, $ask($person, 'GET', "$c/now")[1]['unread']);
    $see('still in all', true, in_array('Mine', $titles($ask($person, 'GET', "$c/all")), true));
    $see('seen', 204, $ask($person, 'POST', "$c/seen")[0]);
    $see('nothing unread', 0, $ask($person, 'GET', "$c/now")[1]['unread']);
    $see('closed stays closed', false, in_array('Mine', $titles($ask($person, 'GET', "$c/now")), true));
    $see('edit', [200, false], [($edited = $ask($admin, 'PUT', "$d/$id", $body(['closable' => false])))[0], $edited[1]['closable']]);
    $see('not to be closed', 409, $ask($person, 'POST', "$c/notes/$id/close")[0]);
    $see('GET changes nothing', 405, $ask($person, 'GET', "$c/seen")[0]);

    // A trouble with updates
    $down = $make('Down', ['kind' => 'trouble', 'status' => true]);
    $see('update only for trouble', 409, $ask($admin, 'POST', "$d/$id/updates", ['state' => 'found', 'texts' => []])[0]);
    $see('update wrong', ['state'], $fields($ask($admin, 'POST', "$d/$down/updates", ['state' => 'x', 'texts' => []])));
    $see('update', 201, $ask($admin, 'POST', "$d/$down/updates", ['state' => 'found', 'texts' => ['en' => '<b>x</b>']])[0]);
    $see('unread again', 1, $ask($person, 'GET', "$c/now")[1]['unread']);
    $solved = $ask($admin, 'POST', "$d/$down/updates", ['state' => 'solved', 'texts' => (object) []]);
    $see('solved', [true, 'live'], [$solved[1]['solved'], $solved[1]['state']]);
    $see('open again', [false, null], [($again = $ask($admin, 'POST', "$d/$down/updates", ['state' => 'looking', 'texts' => (object) []]))[1]['solved'], $again[1]['ends_at']]);
    $see('update of another note', 404, $ask($admin, 'DELETE', "$d/$id/updates/{$again[1]['updates'][0]['id']}")[0]);
    $see('update removed', 2, count($ask($admin, 'DELETE', "$d/$down/updates/{$again[1]['updates'][0]['id']}")[1]['updates']));

    // Settings and the page for guests
    $all = $before + []; $all['page'] = false; $see('settings', 200, $ask($admin, 'PUT', "$s/options", $all)[0]);
    foreach (['/status', '/status/status.json', '/status/feed.atom'] as $path) { $see("off: $path", 404, $ask(null, 'GET', $path)[0]); }
    $see('settings wrong', ['line', 'after', 'pace'], $fields($ask($admin, 'PUT', "$s/options", ['line' => 'x', 'after' => 0, 'pace' => 0] + $all)));
    $see('node without name', ['things.0.name'], $fields($ask($admin, 'PUT', "$s/things", ['things' => [['id' => $node->id, 'check' => false, 'name' => '', 'shown' => true]]])));
    $see('node with address', ['things.0.name'], $fields($ask($admin, 'PUT', "$s/things", ['things' => [['id' => $node->id, 'check' => false, 'name' => 'at 127.0.0.1', 'shown' => true]]])));
    $see('nodes', 200, $ask($admin, 'PUT', "$s/things", ['things' => [['id' => $node->id, 'check' => false, 'name' => 'Vienna <1>', 'shown' => true]]])[0]);
    $ask($admin, 'PUT', "$s/options", ['page' => true, 'auto' => 'publish', 'after' => 2, 'intro' => ['en' => '<script>x</script>']] + $all);
    $page = $ask(null, 'GET', '/status');
    $see('page', 200, $page[0]);
    $see('no script', [false, true], [str_contains($page[2], '<script'), str_contains($page[2], '&lt;script&gt;')]);
    $see('update is text', true, str_contains($page[2], '&lt;b&gt;x&lt;/b&gt;'));
    $see('no address, no own name', [false, false], [str_contains(str_replace(url('/'), '', $page[2]), '127.0.0.1'), str_contains($page[2], "News node $tag")]);
    $see('only what is marked', [false, false, true], [str_contains($page[2], 'Boss'), str_contains($page[2], 'Mine'), str_contains($page[2], 'Down')]);
    $see('no cookies', [], $page[3]->headers->getCookies());
    $see('kept by caches', true, str_contains((string) $page[3]->headers->get('Cache-Control'), 'public'));
    foreach (['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans', 'xx', '"><script>'] as $language) { $one = $ask(null, 'GET', '/status?lang='.urlencode($language)); $see("page in $language", [200, false], [$one[0], (bool) preg_match('/(all|section|node|legend|step|kind)\.[a-z]+</', $one[2])]); }
    $see('odd question', 200, $ask(null, 'GET', '/status?lang[]=a')[0]);
    $feed = $ask(null, 'GET', '/status/feed.atom'); $xml = simplexml_load_string($feed[2]);
    $see('feed', [200, true], [$feed[0], $xml !== false && count($xml->entry) > 0]);
    $see('json', ['name', 'page', 'state', 'measured', 'nodes', 'checks', 'troubles', 'work', 'news'], array_keys($ask(null, 'GET', '/status/status.json')[1]));

    // Measuring. Each node says what we tell it to: a number, or null for no answer at all.
    Note::query()->whereKey($down)->delete();
    $says = []; $during = null; $verify = [];
    Http::fake(function ($request, array $options) use (&$says, &$during, &$verify) {
        $verify[] = $options['verify'] ?? null;
        if ($during !== null) { [$do, $during] = [$during, null]; $do(); }
        $port = parse_url($request->url(), PHP_URL_PORT);
        $say = array_key_exists($port, $says) ? $says[$port] : 200;
        return $say === null ? throw new Illuminate\Http\Client\ConnectionException('nobody') : Http::response(['version' => 'x'], $say);
    });
    $nodes = [$node];
    // Ports no other node of this panel has, or their silence would count as ours.
    $taken = Node::query()->pluck('daemonListen')->all(); for ($gate = 9000; array_intersect(range($gate + 1, $gate + 5), $taken) !== []; $gate += 10);
    foreach ([2, 3, 4, 5] as $n) { $one = $node->replicate(); $one->forceFill(['uuid' => (string) Str::uuid(), 'name' => "News node $tag $n", 'daemon_token_id' => Str::random(16), 'daemonListen' => $gate + $n])->save(); $nodes[] = $one; }
    $node->forceFill(['daemonListen' => $gate + 1])->save();
    $clear = function () use (&$says, $nodes, $last): void {
        $says = []; Note::query()->where('id', '>', $last)->where('auto', true)->delete();
        DB::table('newsx_nodes')->update(['answers' => null, 'minute' => 0, 'row' => 0]); DB::table('newsx_days')->whereIn('node_id', array_map(fn (Node $one): int => $one->id, $nodes))->delete();
    };
    $days = fn (Node $one): array => ($day = DB::table('newsx_days')->where('node_id', $one->id)->first()) ? [(int) $day->good, (int) $day->bad] : [];
    $clear();
    $now = Time::now()->addYear()->startOfDay()->addHours(3);
    $auto = fn () => Note::query()->where('auto', true)->where('id', '>', $last)->orderBy('id')->get();
    $minutes = function (int $from, int $to) use ($now): void { for ($n = $from; $n <= $to; $n++) { (new Measure)->run($now->addMinutes($n)); } };
    (new Measure)->run($now); (new Measure)->run($now);
    $see('one minute counts once', [1, 0], $days($node));
    $see('the certificate is always checked', [true], array_values(array_unique($verify)));
    foreach ([200 => true, 204 => true, 301 => false, 401 => false, 403 => false, 404 => false, 500 => false, 503 => false] as $code => $good) {
        $clear(); $says = [$gate + 1 => $code]; (new Measure)->run($now); $see("$code is an answer", $good ? [1, 0] : [0, 1], $days($node));
    }
    // Somebody else checks while we wait for the nodes
    $clear(); $during = fn () => (new Measure)->run($now); (new Measure)->run($now);
    $see('two at once count once', [1, 0], $days($node));
    $clear(); $during = fn () => DB::table('newsx_nodes')->where('node_id', $node->id)->update(['minute' => intdiv($now->getTimestamp(), 60), 'answers' => true]); (new Measure)->run($now);
    $see('without the lock it counts once too', [[], [1, 0]], [$days($node), $days($nodes[1])]);
    $see('the lock is given back', true, Cache::lock('newsx:measure', 1)->get(fn (): bool => true));
    // A node is deleted while we wait for it
    $lost = $nodes[4]; $clear(); DB::table('newsx_nodes')->where('node_id', $lost->id)->delete(); $during = fn () => DB::table('nodes')->where('id', $lost->id)->delete(); (new Measure)->run($now);
    $see('a deleted node does not come back', [0, 0], [DB::table('newsx_nodes')->where('node_id', $lost->id)->count(), DB::table('newsx_days')->where('node_id', $lost->id)->count()]);
    $see('the others count', [1, 0], $days($node));

    // One node stops: a note by itself, and its end
    $clear(); $says = [$gate + 1 => null]; (new Measure)->run($now); $see('not at once', 0, $auto()->count());
    $minutes(1, 3); $see('one note by itself', 1, $auto()->count());
    $note = $auto()->first();
    $see('with the chosen name', ['Vienna <1>: does not answer', true, 7, false], [$note->texts['en']['title'], $note->published, count($note->texts), $note->status]);
    $see('guests see the node, not the note', [true, false], [str_contains($page2 = $ask(null, 'GET', '/status')[2], 'Vienna'), str_contains($page2, 'does not answer:')]);
    $says = []; $minutes(4, 4); $see('one answer is not back', false, $auto()->first()->solved_at !== null);
    $minutes(5, 5); $see('back', true, $auto()->first()->solved_at !== null);
    // Drafts of the panel: gone when the node is back and nobody used them, marked when somebody did
    Options::save(['auto' => 'draft'] + Options::all());
    foreach (['unused' => 0, 'used' => 1] as $how => $left) {
        $clear(); $minutes(0, 0); $says = [$gate + 1 => null]; $minutes(1, 4); $row = $ask($admin, 'GET', $d)[1]['notes'][0];
        $see("draft $how", ['draft', true, true, false], [$row['state'], $row['auto'], $row['unused'], $row['solved']]);
        if ($how === 'used') { $full = $ask($admin, 'GET', "$d/{$row['id']}")[1]; $ask($admin, 'PUT', "$d/{$row['id']}", ['published' => false] + $full); $see('no longer unused', false, $ask($admin, 'GET', $d)[1]['notes'][0]['unused']); }
        $says = []; $minutes(5, 7); $see("draft $how, node back", [$left, $left ? true : null], [$auto()->count(), $auto()->first()?->solved_at === null ? null : true]);
    }
    $clear(); $stale = Note::query()->create(['published' => false, 'auto' => true, 'kind' => 'trouble', 'place' => 'nodes', 'targets' => [$node->id], 'main' => 'en', 'texts' => ['en' => ['title' => 'Old', 'text' => '']], 'solved_at' => now()]);
    $minutes(0, 2); $see('an old solved draft goes too', false, Note::query()->whereKey($stale->id)->exists());
    Options::save(['auto' => 'publish'] + Options::all());
    // All stop at once: perhaps it is us
    $clear(); $minutes(0, 0); foreach ([$gate + 1, $gate + 2, $gate + 3, $gate + 4] as $port) { $says[$port] = null; } $others = Node::query()->whereNotIn('id', array_map(fn (Node $one): int => $one->id, $nodes))->pluck('daemonListen')->all(); foreach ($others as $port) { $says[$port] = null; }
    $minutes(1, 5); $see('all at once: one draft', [1, false, true, 'Nearly no node answers'], [$auto()->count(), $auto()->first()?->published, $auto()->first()?->blind, $auto()->first()?->texts['en']['title']]);
    $see('and nobody reads it', false, str_contains(json_encode($ask($person, 'GET', "$c/now")[1]), 'Nearly no node'));
    $says = [$gate + 2 => null]; $minutes(6, 6);
    $see('the panel sees again: the one still away is told', [1, true, [$nodes[1]->id]], [$auto()->count(), $auto()->first()?->published, $auto()->first()?->targets]);
    // One was away long before, and one of several is no reason to doubt ourselves
    $see('blind', [false, false, true, true, false, true], [Auto::isBlind(1, 1), Auto::isBlind(1, 2), Auto::isBlind(2, 2), Auto::isBlind(4, 5), Auto::isBlind(3, 5), Auto::isBlind(80, 100)]);
    // Planned work
    $clear(); $ask($admin, 'POST', $d, $body(['kind' => 'work', 'place' => 'nodes', 'targets' => [$node->id], 'starts_at' => $now->toAtomString(), 'ends_at' => $now->addHours(3)->toAtomString()]));
    $see('work is known', true, in_array($node->id, Measure::underWork($now->addHour()), true));
    $says = [$gate + 1 => null]; $minutes(0, 4);
    $see('no note during work', 0, $auto()->count());
    $see('work is not missed', [5, 0], [(int) DB::table('newsx_days')->where('node_id', $node->id)->sum('work'), (int) DB::table('newsx_days')->where('node_id', $node->id)->sum('bad')]);

    // What guests read: every place, both switches on, once as it is saved and once as if the switches stood in the table anyway
    Note::query()->where('id', '>', $last)->delete(); Desk::changed();
    $aim = ['people' => [$person->id], 'nodes' => [$node->id], 'eggs' => [$server->egg_id], 'servers' => [$server->id]];
    foreach (['saved', 'forced'] as $how) {
        foreach (Note::PLACES as $place) {
            foreach (['info', 'work', 'trouble', 'good'] as $kind) {
                $name = "Public-$how-$place-$kind"; $open = in_array($place, ['everywhere', 'list', 'signin'], true);
                $one = $ask($admin, 'POST', $d, $body(['kind' => $kind, 'place' => $place, 'targets' => $aim[$place] ?? [], 'signin' => true, 'status' => true, 'starts_at' => $kind === 'work' ? $at('-1 hour') : null, 'ends_at' => $kind === 'work' ? $at('+1 hour') : null, 'texts' => ['en' => ['title' => $name, 'text' => '']]]));
                if ($how === 'forced') { DB::table('newsx_notes')->where('id', $one[1]['id'])->update(['signin' => true, 'status' => true]); Desk::changed(); }
                if ($how === 'saved') { $see("switches $name", [$open, $open], [$one[1]['signin'], $one[1]['status']]); }
                foreach (['/status', '/status/status.json', '/status/feed.atom', '/status/sign-in.json'] as $path) { $see("$path: $name", $open, str_contains($ask(null, 'GET', $path)[2], $name)); }
                Note::query()->whereKey($one[1]['id'])->delete(); Desk::changed();
            }
        }
    }
    // Made for everybody, later only for administrators
    $one = $ask($admin, 'POST', $d, $body(['signin' => true, 'status' => true]))[1]['id']; $ask($admin, 'PUT', "$d/$one", $body(['place' => 'admins', 'signin' => true, 'status' => true]));
    foreach (['/status', '/status/status.json', '/status/feed.atom', '/status/sign-in.json'] as $path) { $see("$path: closed later", false, str_contains($ask(null, 'GET', $path)[2], 'Hello')); }

    // A writer is no administrator: every route of the desk, for a note of administrators and for servers of others
    $writer = $person; $ask($admin, 'POST', "$s/writers", ['who' => "news-person-$tag"]);
    $door = DB::table('allocations')->insertGetId(['node_id' => $node->id, 'ip' => '127.0.0.9', 'port' => 9999]);
    $other = $server->replicate(); $other->forceFill(['uuid' => $uuid = (string) Str::uuid(), 'uuidShort' => substr($uuid, 0, 8), 'external_id' => null, 'name' => "News server $tag of others", 'owner_id' => $stranger->id, 'allocation_id' => $door, 'egg_id' => Pterodactyl\Models\Egg::query()->whereKeyNot($server->egg_id)->value('id')])->saveQuietly();
    $foreign = Server::query()->whereKeyNot($server->id)->where('owner_id', '!=', $person->id)->where('egg_id', '!=', $server->egg_id)->first();
    $notes = ['admins' => $one, 'node of others' => $make('Foreign', ['place' => 'nodes', 'targets' => [$nodes[1]->id]]), 'own and foreign' => $make('Foreign', ['place' => 'nodes', 'targets' => [$node->id, $nodes[1]->id]])];
    $see('foreign egg and server in the test', true, $foreign !== null);
    if ($foreign !== null) { $notes['egg of others'] = $make('Foreign', ['place' => 'eggs', 'targets' => [$foreign->egg_id]]); $notes['server of others'] = $make('Foreign', ['place' => 'servers', 'targets' => [$foreign->id]]); }
    foreach ($notes as $name => $id2) {
        $trouble = Note::query()->findOrFail($id2); $trouble->update(['kind' => 'trouble']); $step = Desk::add($trouble, 'found', ['en' => 'Secret step']);
        foreach ([['GET', "$d/$id2"], ['PUT', "$d/$id2"], ['DELETE', "$d/$id2"], ['POST', "$d/$id2/end"], ['POST', "$d/$id2/updates"], ['DELETE', "$d/$id2/updates/{$step->id}"]] as [$method, $path]) { $see("writer, $name: $method", 404, $ask($writer, $method, $path, $body(['state' => 'solved', 'texts' => ['en' => ['title' => 'x']]]))[0]); }
        $see("untouched: $name", [true, null], [Note::query()->findOrFail($id2)->published, Note::query()->findOrFail($id2)->solved_at]);
    }
    foreach (['open', 'over'] as $view) { $list = $ask($writer, 'GET', "$d?view=$view")[2]; $see("list of a writer, $view", [false, false], [str_contains($list, 'Foreign'), str_contains($list, 'Hello')]); }
    $see('an administrator lists them', true, str_contains($ask($admin, 'GET', $d)[2], 'Foreign'));
    $see('writer writes to administrators', [422, ['place']], [($no = $ask($writer, 'POST', $d, $body(['place' => 'admins'])))[0], $fields($no)]);
    $see('writer writes to a node of others', ['targets'], $fields($ask($writer, 'POST', $d, $body(['place' => 'nodes', 'targets' => [$nodes[1]->id]]))));
    if ($foreign !== null) { $see('to an egg and a server of others', [['targets'], ['targets']], [$fields($ask($writer, 'POST', $d, $body(['place' => 'eggs', 'targets' => [$foreign->egg_id]]))), $fields($ask($writer, 'POST', $d, $body(['place' => 'servers', 'targets' => [$foreign->id]])))]); }
    $own = $ask($writer, 'POST', $d, $body(['place' => 'servers', 'targets' => [$server->id], 'texts' => ['en' => ['title' => 'Own']]]));
    $see('writer writes to the own server', 201, $own[0]);
    $see('and does not widen it', ['targets'], $fields($ask($writer, 'PUT', "$d/{$own[1]['id']}", $body(['place' => 'nodes', 'targets' => [$node->id, $nodes[1]->id]]))));
    $see('writer for everybody', 201, $ask($writer, 'POST', $d, $body(['texts' => ['en' => ['title' => 'All']]]))[0]);
    $rowsOf = array_column($ask($writer, 'GET', $d)[1]['notes'], 'author', 'title');
    $make('By admin', []); $see('no sign-in name of an administrator', [null, "news-person-$tag"], [array_column($ask($writer, 'GET', $d)[1]['notes'], 'author', 'title')['By admin'] ?? null, $rowsOf['Own']]);
    $see('counting administrators', 404, $ask($writer, 'GET', "$d/people?place=admins")[0]);
    $see('counting people of others', 404, $ask($writer, 'GET', "$d/people?place=nodes&targets[]={$nodes[1]->id}")[0]);
    $see('counting the own', 200, $ask($writer, 'GET', "$d/people?place=servers&targets[]={$server->id}")[0]);
    foreach (['nodes', 'eggs', 'servers'] as $kind) {
        foreach (['', '?search=', '?search=N', '?search=%20%20N'] as $q) { $see("writer searches $kind $q", [[], true], array_values($ask($writer, 'GET', "$d/targets/$kind$q")[1])); }
        $ids = array_column($ask($writer, 'GET', "$d/targets/$kind?".http_build_query(['ids' => range(1, 500)]))[1]['targets'], 'id');
        $see("writer asks for all numbers of $kind", true, array_diff($ids, Desk::reach($writer)[$kind]) === []);
    }
    $see('writer finds the own node only', [$node->id], array_column($ask($writer, 'GET', "$d/targets/nodes?search=News")[1]['targets'], 'id'));
    $ask($admin, 'DELETE', "$s/writers/{$writer->id}");

    // The words, also for guests
    foreach (['ar' => 'الأخبار', 'zh-CN' => null, 'xx' => 'News'] as $code => $title) { $got = $ask(null, 'GET', "/status/words/$code"); $see("words $code", [200, true], [$got[0], $title === null ? ($got[1]['words']['title'] ?? 'News') !== 'News' : $got[1]['words']['title'] === $title]); }

    // Times: what was meant is what is kept and what happens, in every zone of the panel, also around the change of the clocks
    $zone = config('app.timezone'); $queue = Queue::getFacadeRoot();
    foreach (['summer begins' => ['2027-03-28T00:30:00Z', '2027-03-28T01:30:00Z'], 'summer ends' => ['2027-10-31T00:30:00Z', '2027-10-31T01:30:00Z'], 'summer begins, New York' => ['2027-03-14T06:30:00Z', '2027-03-14T07:30:00Z'], 'summer ends, New York' => ['2027-11-07T05:30:00Z', '2027-11-07T06:30:00Z'], 'winter' => ['2027-01-15T12:00:00+01:00', '2027-01-15T13:00:00+01:00']] as $name => [$from, $to]) {
        Note::query()->where('id', '>', $last)->delete(); $begin = Time::parse($from); $close = Time::parse($to);
        Time::setTestNow($begin->subDay()); Illuminate\Support\Carbon::setTestNow($begin->subDay());
        $kept = $ask($admin, 'POST', $d, $body(['kind' => 'work', 'ahead' => 0, 'starts_at' => $from, 'ends_at' => $to, 'mail' => true, 'texts' => ['en' => ['title' => 'Clock']]]))[1]['id'];
        $back = Note::query()->findOrFail($kept); $see("$zone, $name: kept", [$begin->getTimestamp(), $close->getTimestamp()], [$back->starts_at->getTimestamp(), $back->ends_at->getTimestamp()]);
        $said = $ask($admin, 'GET', "$d/$kept")[1]; $see("$zone, $name: told", [$begin->getTimestamp(), $close->getTimestamp()], [strtotime($said['starts_at']), strtotime($said['ends_at'])]);
        // Saved again without a change it stays
        $ask($admin, 'PUT', "$d/$kept", ['published' => true] + $said); $see("$zone, $name: saved again", $begin->getTimestamp(), Note::query()->findOrFail($kept)->starts_at->getTimestamp());
        foreach ([[-60, 'planned'], [60, 'live'], [3540, 'live'], [3660, 'over']] as [$second, $want]) {
            Time::setTestNow($begin->addSeconds($second)); Illuminate\Support\Carbon::setTestNow($begin->addSeconds($second)); Desk::changed();
            $exact = Time::createFromTimestamp($begin->getTimestamp() + $second, $zone);
            $see("$zone, $name: state at $second", $want, Note::query()->findOrFail($kept)->state($exact));
            // The pretended clock of the tests loses the hour that exists twice; the real one does not. What asks the clock itself is looked at in all other hours.
            if ($second === -60 || $second === 60) { Queue::fake(); (new Letters)->run($exact); $see("$zone, $name: letters at $second", $want === 'live', DB::table('newsx_letters')->where('note_id', $kept)->exists()); }
            if (Time::now()->getTimestamp() !== $exact->getTimestamp()) { continue; }
            $see("$zone, $name: read at $second", $want === 'live', in_array('Clock', $titles($ask($person, 'GET', "$c/now")), true));
            $see("$zone, $name: list at $second", $want === 'over', in_array('Clock', array_column($ask($admin, 'GET', "$d?view=over")[1]['notes'], 'title'), true));
        }
        // The queue: handed over again after an hour, not before
        $see("$zone, $name: waits an hour", [0, 1], [DB::table('newsx_letters')->where('note_id', $kept)->where('next_at', '<=', $begin->addMinutes(60)->utc())->count(), min(1, DB::table('newsx_letters')->where('note_id', $kept)->where('next_at', '<=', $begin->addMinutes(62)->utc())->count())]);
        Time::setTestNow(); Illuminate\Support\Carbon::setTestNow(); DB::table('newsx_letters')->where('note_id', $kept)->delete();
    }
    Queue::swap($queue);
    // 22:00 on the wall stays 22:00
    $turn = Note::query()->create(['published' => true, 'kind' => 'work', 'place' => 'everywhere', 'main' => 'en', 'texts' => ['en' => ['title' => 'Daily']], 'starts_at' => Time::parse('2027-03-20 22:00', 'Europe/Berlin'), 'ends_at' => Time::parse('2027-03-20 23:00', 'Europe/Berlin'), 'repeat' => 'daily', 'zone' => 'Europe/Berlin'])->fresh();
    foreach (['2027-03-27', '2027-03-28', '2027-07-01', '2027-10-31', '2027-12-01'] as $day) { $see("$zone: 22:00 on $day", "$day 22:00", $turn->turn(Time::parse("$day 12:00", 'Europe/Berlin'))['start']->setTimezone('Europe/Berlin')->format('Y-m-d H:i')); }

    // One line stays one line
    $one = $ask($admin, 'POST', $d, $body(['texts' => ['en' => ['title' => "Two\r\nBcc: a@example.test\u{2028}lines", 'text' => "a\nb", 'link_text' => "c\nd"]]]))[1];
    $see('title in one line', ['Two Bcc: a@example.test lines', "a\nb", 'c d'], array_values([$one['texts']['en']['title'], $one['texts']['en']['text'], $one['texts']['en']['link_text']]));

    // Letters, really sent, into the memory: the right people, at the pace, never twice, not to whoever said no, and one bad address stops nobody
    Note::query()->where('id', '>', $last)->delete();
    $old = DB::table('newsx_letters')->whereNull('sent_at')->pluck('id'); DB::table('newsx_letters')->whereIn('id', $old)->update(['sent_at' => now()]);
    config(['mail.default' => 'array', 'queue.default' => 'sync', 'logging.default' => 'null']); app('mail.manager')->forgetMailers();
    $bad = null; $box = [];
    Event::listen(Illuminate\Mail\Events\MessageSending::class, function ($event) use (&$bad): void { if ($bad !== null && $event->message->getTo()[0]->getAddress() === $bad) { throw new RuntimeException('550 no such address'); } });
    Event::listen(Illuminate\Mail\Events\MessageSent::class, function ($event) use (&$box): void { $box[] = $event->message->getTo()[0]->getAddress(); });
    $mails = function (User $user) use (&$box): int { return count(array_filter($box, fn (string $to): bool => $to === $user->email)); };
    $see('people of a server', 1, $ask($admin, 'GET', "$d/people?place=servers&targets[]={$server->id}")[1]['people']);
    $see('people of the sign-in page', 0, $ask($admin, 'GET', "$d/people?place=signin")[1]['people']);
    DB::table('subusers')->insert(['user_id' => $stranger->id, 'server_id' => $server->id, 'permissions' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    $mail = fn (array $more = []): int => $make('Mail', $more + ['place' => 'servers', 'targets' => [$server->id], 'mail' => true]);
    $letters = fn (int $of) => DB::table('newsx_letters')->where('note_id', $of)->orderBy('user_id')->get();
    $bad = $person->email; $first = $mail(); (new Letters)->run(); (new Letters)->run();
    $see('a bad address stops nobody', [0, 1], [$mails($person), $mails($stranger)]);
    $see('and is not called sent', [null, 1, null], [($row = $letters($first)[0])->sent_at, (int) $row->tries, $row->failed_at]);
    $bad = null; (new Letters)->run(Time::now()->addMinutes(6)); (new Letters)->run(Time::now()->addMinutes(80));
    $see('later it arrives, and nobody gets two', [1, 1], [$mails($person), $mails($stranger)]);
    $bad = $person->email; $box = []; $second = $mail(); foreach ([0, 6, 20, 60, 200] as $later) { (new Letters)->run(Time::now()->addMinutes($later)); }
    $see('three tries, then it says so', [3, true, 1], [(int) $letters($second)[0]->tries, $letters($second)[0]->failed_at !== null, array_column($ask($admin, 'GET', $d)[1]['notes'], 'letters', 'id')[$second]['failed']]);
    // Between the list and the letter
    $bad = null;
    $between = function (string $name, Closure $do, array $want, array $more = []) use (&$box, $mail, $mails, $person, $stranger, $see): void {
        $box = []; Queue::fake(); $id = $mail($more); (new Letters)->run(); $jobs = Queue::pushed(SendLetter::class)->all(); $do($id);
        foreach ([...$jobs, ...$jobs] as $job) { $job->handle(); }
        $see($name, $want, [$mails($person), $mails($stranger)]);
    };
    $between('the same letter twice in the queue', fn () => null, [1, 1]);
    $between('solved in between', fn (int $id) => Desk::add(Note::query()->findOrFail($id), 'solved', []), [0, 0], ['kind' => 'trouble']);
    $between('taken back in between', fn (int $id) => Note::query()->whereKey($id)->update(['published' => false]), [0, 0]);
    $between('deleted in between', fn (int $id) => Note::query()->whereKey($id)->delete(), [0, 0]);
    $between('only for administrators in between', fn (int $id) => Note::query()->whereKey($id)->update(['place' => 'admins']), [0, 0]);
    $between('no longer on the server', fn () => DB::table('subusers')->where('user_id', $stranger->id)->delete(), [1, 0]);
    $between('said no in between', fn () => $ask($person, 'PUT', "$c/mail", ['mail' => false]), [0, 0]);
    $see('mail wrong', ['mail'], $fields($ask($person, 'PUT', "$c/mail", [])));
    $see('nobody is left', 0, $ask($admin, 'GET', "$d/people?place=servers&targets[]={$server->id}")[1]['people']);
    // The queue itself is away
    $ask($person, 'PUT', "$c/mail", ['mail' => true]); $box = []; $third = $mail();
    app()->forgetInstance(Illuminate\Contracts\Bus\Dispatcher::class); app()->bind(Illuminate\Contracts\Bus\Dispatcher::class, fn () => throw new RuntimeException('no queue')); (new Letters)->run();
    $see('queue away: still to be sent', [null, null, 0], [$letters($third)[0]->sent_at, $letters($third)[0]->failed_at, $mails($person)]);
    // Solved before anybody was written to
    $fourth = $mail(['kind' => 'trouble']); Desk::add(Note::query()->findOrFail($fourth), 'solved', []); (new Letters)->run(); $see('solved before the list', 0, $letters($fourth)->count());
    $see('letter', 'Mail', (new Letter($first, 'ar'))->toMail()->subject);
    $html = (string) (new Letter($first, 'ar'))->toMail()->view['html'];
    $see('letter: no English words of the panel at its foot', [], array_values(array_filter(['Regards,', 'All rights reserved.', 'having trouble clicking'], fn (string $words): bool => str_contains($html, $words))));

    // The end of a note
    $id = $ask($admin, 'POST', $d, $body())[1]['id'];
    $see('end', 204, $ask($admin, 'POST', "$d/$id/end")[0]);
    $see('end twice', 409, $ask($admin, 'POST', "$d/$id/end")[0]);
    $see('gone from the line', false, in_array('Hello', $titles($ask($stranger, 'GET', "$c/now")), true));
    $see('kept in all', true, in_array('Hello', $titles($ask($stranger, 'GET', "$c/all")), true));
    $see('remove', 204, $ask($admin, 'DELETE', "$d/$id")[0]);
    $see('gone', 404, $ask($admin, 'GET', "$d/$id")[0]);
} finally {
    Time::setTestNow(); Illuminate\Support\Carbon::setTestNow();
    Note::query()->where('id', '>', $last)->delete();
    DB::table('servers')->where('name', "News server $tag of others")->delete(); DB::table('allocations')->where('node_id', $node->id)->where('ip', '127.0.0.9')->delete();
    DB::table('newsx_nodes')->delete(); DB::table('newsx_nodes')->insert($rows);
    DB::table('newsx_days')->whereIn('node_id', Node::query()->where('name', 'like', "News node $tag%")->select('id'))->delete(); DB::table('nodes')->where('name', 'like', "News node $tag %")->delete();
    DB::table('subusers')->where('user_id', $stranger->id)->delete();
    DB::table('newsx_days')->where('day', '>', Time::now()->addDays(2)->toDateString())->delete();
    DB::table('newsx_people')->whereIn('user_id', [$person->id, $stranger->id])->delete();
    Options::save($before); Desk::changed();
    if (isset($old)) { DB::table('newsx_letters')->whereIn('id', $old)->update(['sent_at' => null]); }
    $minute->mutex->forget($minute);
    $argv = ['people.php', 'remove', $tag]; require __DIR__.'/people.php';
}
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
