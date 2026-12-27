<?php
// What the tests share: the panel, people of our own, and $see and $ask. Used by watch.php and letters.php.
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use News\Desk;
use News\Models\Note;
use News\Options;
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
$app->make(\Illuminate\Contracts\Console\Kernel::class)->all();
$minute = collect($app->make(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($event): bool => $event->description === 'news:minute');
$minute->expiresAt = 15;
for ($n = 0; ! $minute->mutex->create($minute); $n++) { if ($n > 90) { exit("the schedule does not let go\n"); } sleep(1); }
$args = $argv; $argv = ['people.php', 'add', $tag];
require __DIR__.'/people.php';
$asked = $wrong = 0;
$see = function (string $name, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want, 320).', got '.json_encode($got, 320)."\n"; }
};
$ask = function (?User $user, string $method, string $path, array $body = [], array $server = []) use ($app, $kernel): array {
    $r = Request::create($path, $method, server: $server + ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'en'], content: json_encode($body));
    $app->instance('request', $r); $app['auth']->forgetGuards(); if ($user) $app['auth']->guard('web')->setUser($user);
    $a = $kernel->handle($r);
    return [$a->getStatusCode(), json_decode((string) $a->getContent(), true), (string) $a->getContent(), $a];
};
$c = '/api/client/extensions/news'; $d = "$c/desk"; $s = '/api/admin/extensions/news';
$fields = fn (array $answer): array => array_column(array_column($answer[1]['errors'] ?? [], 'meta'), 'source_field');
$why = fn (array $answer): array => array_map(fn (array $one): array => [$one['meta']['source_field'] ?? '', $one['detail'] ?? ''], $answer[1]['errors'] ?? []);
$who = fn (string $name): User => User::query()->where('username', "$name-$tag")->firstOrFail();
[$admin, $person, $stranger] = [$who('news-admin'), $who('news-person'), $who('news-stranger')];
$server = Server::query()->where('name', "News server $tag")->firstOrFail();
$node = Node::query()->where('name', "News node $tag")->firstOrFail();
$before = Options::all();
$last = (int) Note::query()->max('id');
$kept = [];
foreach (['newsx_nodes', 'newsx_checks', 'newsx_check_days', 'newsx_guests', 'newsx_texts'] as $table) { $kept[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all(); }
$body = fn (array $more = []): array => $more + ['published' => true, 'kind' => 'info', 'place' => 'everywhere', 'targets' => [], 'texts' => ['en' => ['title' => 'Hello', 'text' => 'Text']], 'main' => 'en',
    'link' => null, 'signin' => false, 'status' => false, 'closable' => true, 'pinned' => false, 'starts_at' => null, 'ends_at' => null, 'ahead' => 0, 'repeat' => 'none', 'repeat_until' => null, 'zone' => 'Europe/Vienna', 'mail' => false];
$put = function (array $more) use ($before): void { Options::save($more + $before); Desk::changed(); };
$end = function () use (&$asked, &$wrong, $kept, $last, $before, $minute, $tag, $person, $stranger, $admin): void {
    Carbon\CarbonImmutable::setTestNow(); Illuminate\Support\Carbon::setTestNow();
    Note::query()->where('id', '>', $last)->delete();
    DB::table('newsx_to')->whereNotIn('note_id', Note::query()->select('id'))->delete();
    DB::table('newsx_people')->whereIn('user_id', [$person->id, $stranger->id, $admin->id])->delete();
    foreach (array_reverse(array_keys($kept)) as $table) { DB::table($table)->delete(); }
    foreach ($kept as $table => $rows) { foreach (array_chunk($rows, 100) as $some) { DB::table($table)->insert($some); } }
    Options::save($before); Desk::changed();
    $minute->mutex->forget($minute);
    $argv = ['people.php', 'remove', $tag]; require __DIR__.'/people.php';
    echo "$asked asked, $wrong wrong\n";
};
