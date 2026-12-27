<?php
// Letters for guests, notes to chosen people, the louder kind, saved texts, tags, the badge and the box for another website. No letter leaves.
//   php tests/letters.php
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use News\Badge;
use News\Desk;
use News\Guests;
use News\Letters;
use News\Models\Note;
use News\Ring;
use News\SendGuest;
use News\SendLetter;
use News\TidyCommand;
use News\Words;
use Pterodactyl\Models\User;

require __DIR__.'/asks.php';
config(['mail.default' => 'array']); $app['mail.manager']->purge(); $app->forgetInstance('mailer');
$box = [];
Event::listen(\Illuminate\Mail\Events\MessageSent::class, function ($sent) use (&$box): void { $box[] = $sent->message; });
$form = function (string $path, array $body = [], string $visitor = '203.0.113.7', array $more = []) use ($app, $kernel): array {
    $r = \Illuminate\Http\Request::create($path, 'POST', $body, server: $more + ['REMOTE_ADDR' => $visitor, 'HTTP_ACCEPT' => 'text/html', 'HTTP_ACCEPT_LANGUAGE' => 'en']);
    $app->instance('request', $r); $app['auth']->forgetGuards(); $a = $kernel->handle($r);
    return [$a->getStatusCode(), (string) $a->getContent(), $a];
};
$free = function (): void { RateLimiter::clear('newsx:guests'); foreach (['203.0.113.7', '203.0.113.8', '203.0.113.9', '20010db800000001'] as $one) { RateLimiter::clear('newsx:guest:'.hash('sha256', $one)); } };
$run = function (): void { foreach (Queue::pushed(SendGuest::class)->all() as $job) { $job->handle(); } };

try {
    DB::table('newsx_guests')->delete(); $free();
    // Off until the owner turns it on
    $put(['page' => true, 'guests' => false]);
    $see('off: no field', false, str_contains($ask(null, 'GET', '/status')[2], '<form'));
    $see('off: nothing answers', [404, 0], [$form('/status/mail', ['email' => 'a@example.test'])[0], DB::table('newsx_guests')->count()]);
    $see('off: the page may send no form', true, str_contains((string) $ask(null, 'GET', '/status')[3]->headers->get('Content-Security-Policy'), "form-action 'none'"));
    $put(['page' => false, 'guests' => true]); $see('page off: nothing either', 404, $form('/status/mail', ['email' => 'a@example.test'])[0]);
    $put(['page' => true, 'guests' => true]);
    $see('on: a field', true, str_contains($ask(null, 'GET', '/status')[2], '<form'));
    Queue::fake();
    foreach (['', 'x', 'a@', "a@example.test\r\nBcc: b@example.test", 'a b@example.test', ['x'], str_repeat('a', 200).'@example.test'] as $bad) { $see('no address: '.json_encode($bad), 422, $form('/status/mail', ['email' => $bad])[0]); }
    $see('nothing was kept', 0, DB::table('newsx_guests')->count());
    $first = $form('/status/mail?lang=de', ['email' => ' Guest@Example.test ']); $see('asked', [200, 'no-store, private'], [$first[0], $first[2]->headers->get('Cache-Control')]);
    $row = DB::table('newsx_guests')->first(); $see('kept unreadable, not confirmed, in the language of the page', [false, null, 'de'], [str_contains(json_encode($row), 'example'), $row->confirmed_at, $row->language]);
    $see('the same again: the same answer, no second letter', [$first[1], 1], [$form('/status/mail?lang=de', ['email' => 'guest@example.test'])[1], Queue::pushed(SendGuest::class)->count()]);
    $see('a program fills in what nobody sees', [200, 1], [$form('/status/mail', ['email' => 'bot@example.test', 'website' => 'x'])[0], DB::table('newsx_guests')->count()]);
    $run(); $letter = $box[0]; $html = (string) $letter->getHtmlBody();
    $see('the letter asks, in German', [1, 'guest@example.test', 'Möchtest du E-Mails von '.config('app.name').'?'], [count($box), $letter->getTo()[0]->getAddress(), $letter->getSubject()]);
    $see('no English words of the panel', [], array_values(array_filter(['Regards,', 'All rights reserved.', 'having trouble clicking', 'Hello!'], fn (string $one): bool => str_contains($html, $one))));
    preg_match('#/status/mail/confirm/\d+/[a-f0-9]{40}#', $html, $yes);
    $see('its link leads to the panel, whatever Host the visitor sent', true, str_contains($html, rtrim(config('app.url'), '/').$yes[0]));
    // A link only shows a button
    $look = $ask(null, 'GET', $yes[0]); $see('looking says nothing yet', [200, null, true], [$look[0], DB::table('newsx_guests')->first()->confirmed_at, str_contains($look[2], '<button')]);
    $see('not for search engines, and no address in it', ['noindex', false], [$look[3]->headers->get('X-Robots-Tag'), str_contains($look[2], 'example.test')]);
    $forged = substr($yes[0], 0, -1).(str_ends_with($yes[0], '0') ? '1' : '0');
    $see('forged', [200, null, false], [$form($forged)[0], DB::table('newsx_guests')->first()->confirmed_at, str_contains($ask(null, 'GET', $forged)[2], '<button')]);
    $see('the key of one thing is no key for another', false, str_contains($ask(null, 'GET', str_replace('/confirm/', '/end/', $yes[0]))[2], '<button'));
    Time::setTestNow(Time::now()->addHours(49)); $form($yes[0]); $see('too old', null, DB::table('newsx_guests')->first()->confirmed_at); Time::setTestNow();
    $see('yes', 200, $form($yes[0])[0]); $see('is in the list', 1, Guests::count()); $see('twice yes is one', [200, 1], [$form($yes[0])[0], Guests::count()]);
    $see('already in: the same answer, no letter', [$first[1], 1], [$form('/status/mail?lang=de', ['email' => 'guest@example.test'])[1], Queue::pushed(SendGuest::class)->count()]);
    // Limits
    $free(); $codes = []; for ($n = 0; $n < 7; $n++) { $codes[] = $form('/status/mail', ['email' => "n$n@example.test"], '203.0.113.8')[0]; } $see('five wishes an hour for one visitor', [200, 200, 200, 200, 200, 429, 429], $codes);
    $codes = []; for ($n = 0; $n < 6; $n++) { $codes[] = $form('/status/mail', ['email' => "six$n@example.test"], "2001:db8:0:1::$n")[0]; } $see('one home with IPv6 is one visitor', 429, end($codes));
    RateLimiter::clear('newsx:guests'); for ($n = 0; $n < 60; $n++) { Guests::ask("many$n@example.test", 'en', "198.51.100.$n"); } $see('sixty an hour for all together', false, Guests::ask('last@example.test', 'en', '198.51.100.99')); $free();
    $row = fn (string $mail): ?object => DB::table('newsx_guests')->where('mark', hash_hmac('sha256', "news-guest|$mail", config('app.key')))->first();
    for ($n = 1; $n <= 5; $n++) { Time::setTestNow(Time::now()->addMinutes(61)); $free(); Guests::ask('again@example.test', 'en', "192.0.2.$n"); } $see('three letters to one address, then no more', 3, $row('again@example.test')->letters);
    Time::setTestNow(Time::now()->addHours(50)); Guests::tidy(); $see('who never said yes is forgotten', 1, DB::table('newsx_guests')->count()); Time::setTestNow();

    // A note reaches guests once, only when it is for the status page
    $box = []; Queue::fake(); $ids = [];
    $write = function (array $more) use ($ask, $admin, $d, $body, &$ids): int { $a = $ask($admin, 'POST', $d, $body($more)); if ($a[0] !== 201) { throw new RuntimeException($a[2]); } return $ids[] = $a[1]['id']; };
    $public = $write(['status' => true, 'kind' => 'trouble', 'texts' => ['en' => ['title' => 'Down', 'text' => 'We look'], 'de' => ['title' => 'Aus', 'text' => 'Wir sehen nach']]]);
    $write([]); $write(['place' => 'admins']); $write(['status' => true, 'published' => false]); $write(['status' => true, 'kind' => 'work', 'starts_at' => Time::now()->addDays(5)->toAtomString(), 'ends_at' => Time::now()->addDays(6)->toAtomString(), 'ahead' => 24]);
    $see('the editor counts guests', 1, $ask($admin, 'GET', "$d/people?place=everywhere&status=1")[1]['guests']);
    (new Letters)->run(); (new Letters)->run(); $see('one letter for the one public note', 1, Queue::pushed(SendGuest::class)->count());
    $run(); $run(); $see('sent once, although it was in the queue twice', [1, 'Aus'], [count($box), $box[0]->getSubject()]);
    $head = $box[0]->getHeaders(); preg_match('#/status/mail/end/\d+/[a-f0-9]{40}#', (string) $box[0]->getHtmlBody(), $no);
    $see('one press in the mail program', ['List-Unsubscribe=One-Click', true], [$head->get('List-Unsubscribe-Post')?->getBodyAsString(), str_contains((string) $head->get('List-Unsubscribe')?->getBodyAsString(), $no[0])]);
    $see('no names of the panel in it', false, str_contains((string) $box[0]->getHtmlBody(), '/account/'));
    Queue::fake(); $gone = $write(['status' => true, 'kind' => 'trouble', 'texts' => ['en' => ['title' => 'Short', 'text' => '']]]); (new Letters)->run(); Desk::add(Note::query()->findOrFail($gone), 'solved', []); $run(); $see('solved before it was sent: no letter', 1, count($box));
    $see('looking at the end ends nothing', [true, 1], [str_contains($ask(null, 'GET', $no[0])[2], '<button'), Guests::count()]);
    $put(['page' => true, 'guests' => false]); $see('ending works also when it is off', [200, 0], [$form($no[0], ['List-Unsubscribe' => 'One-Click'])[0], Guests::count()]); $see('ended twice', 200, $form($no[0])[0]); $put(['page' => true, 'guests' => true]);
    $see('taken out by the owner: unknown', ['email'], $fields($ask($admin, 'DELETE', "$s/guests", ['email' => 'nobody@example.test'])));
    $free(); Guests::ask('x@example.test', 'en', '203.0.113.9'); $see('taken out by the owner', [200, 0], [$ask($admin, 'DELETE', "$s/guests", ['email' => 'X@example.test'])[0], DB::table('newsx_guests')->count()]);
    Note::query()->whereIn('id', $ids)->delete(); Desk::changed();
    // The hour is full: whoever asks for an address in the list hears the same as for one that is not
    $free(); $form('/status/mail', ['email' => 'known@example.test']); for ($n = 0; $n < 60; $n++) { RateLimiter::hit('newsx:guests', 3600); }
    $known = $form('/status/mail', ['email' => 'known@example.test'], '203.0.113.8'); $new = $form('/status/mail', ['email' => 'new@example.test'], '203.0.113.9'); $see('a full hour tells nobody who is in the list', [429, $known[1]], [$new[0], $new[1]]); $see('the same number too', $known[0], $new[0]);
    $free(); for ($n = 0; $n < 5; $n++) { $form('/status/mail', ['email' => 'known@example.test'], '::ffff:203.0.113.8'); } $see('IPv4 in the coat of IPv6: each visitor counts alone', [429, 200], [$form('/status/mail', ['email' => 'known@example.test'], '203.0.113.8')[0], $form('/status/mail', ['email' => 'known@example.test'], '::ffff:203.0.113.9')[0]]);
    RateLimiter::clear('newsx:guest:'.hash('sha256', str_repeat('0', 16))); DB::table('newsx_guests')->delete(); $free();

    // Written to chosen people
    $secret = 'Secret-'.$tag; $now = fn (User $user, string $query = ''): string => $ask($user, 'GET', "$c/now$query")[2].$ask($user, 'GET', "$c/all")[2];
    $other = User::query()->where('username', 'admin')->firstOrFail();
    $see('nobody chosen', ['targets'], $fields($ask($admin, 'POST', $d, $body(['place' => 'people'])))); $see('nobody of this number', ['targets'], $fields($ask($admin, 'POST', $d, $body(['place' => 'people', 'targets' => [999999]]))));
    $to = $write(['place' => 'people', 'targets' => [$person->id], 'mail' => true, 'signin' => true, 'status' => true, 'texts' => ['en' => ['title' => $secret, 'text' => $secret]]]);
    $see('the person reads it', true, str_contains($now($person), $secret)); $see('a stranger does not', false, str_contains($now($stranger), $secret)); $see('nor another administrator, in no list', false, str_contains($now($other).$ask($other, 'GET', $d)[2].$ask($other, 'GET', "$d?state=live")[2], $secret));
    foreach ([['GET', "$d/$to"], ['PUT', "$d/$to"], ['DELETE', "$d/$to"], ['POST', "$d/$to/end"], ['POST', "$d/$to/updates"], ['DELETE', "$d/$to/updates/1"]] as [$method, $path]) { $see("another administrator: $method", 404, $ask($other, $method, $path, $body(['state' => 'solved']))[0]); }
    foreach (['/status', '/status/status.json', '/status/feed.atom', '/status/sign-in.json', '/status/box'] as $path) { $see("not on $path", false, str_contains($ask(null, 'GET', $path)[2], $secret)); }
    $see('not in the log', 0, DB::table('activity_logs')->where('properties', 'like', "%$secret%")->count());
    $see('a stranger can close nothing', 0, (function () use ($ask, $stranger, $c, $to): int { $ask($stranger, 'POST', "$c/notes/$to/close"); $ask($stranger, 'POST', "$c/seen", ['ids' => [$to]]); $ask($stranger, 'POST', "$c/notes/$to/heard"); return DB::table('newsx_seen')->where('note_id', $to)->where('user_id', $stranger->id)->count(); })());
    Queue::fake(); $box = []; (new Letters)->run(); foreach (Queue::pushed(SendLetter::class)->all() as $job) { $job->handle(); } $see('the letter goes to this person alone', [$person->email], array_map(fn ($one): string => $one->getTo()[0]->getAddress(), $box));
    $see('nobody finds people but administrators', [404, 200], [$ask($person, 'GET', "$d/targets/people?search=news")[0], $ask($admin, 'GET', "$d/targets/people?search=news")[0]]);
    $ask($admin, 'POST', "$s/writers", ['who' => $stranger->username]); $see('a writer finds and writes to no people', [404, ['place']], [$ask($stranger, 'GET', "$d/targets/people?search=news")[0], $fields($ask($stranger, 'POST', $d, $body(['place' => 'people', 'targets' => [$person->id]])))]);
    $see('a writer may not be loud', 'no', (function () use ($ask, $stranger, $d, $body): string { $a = $ask($stranger, 'POST', $d, $body(['loud' => 'dialog'])); $is = Note::query()->findOrFail($a[1]['id'])->loud; Note::query()->whereKey($a[1]['id'])->delete(); return $is; })());
    $see('the author changes whom it is for', 200, $ask($admin, 'PUT', "$d/$to", $body(['place' => 'people', 'targets' => [$stranger->id], 'texts' => ['en' => ['title' => $secret, 'text' => '']]]))[0]); $see('then the first person no longer reads it', [false, true], [str_contains($now($person), $secret), str_contains($now($stranger), $secret)]);

    // News 1.0, after a way back, shows every administrator all rows: what was written to chosen people lies where it does not look
    $ask($admin, 'PUT', "$d/$to", $body(['place' => 'people', 'kind' => 'trouble', 'targets' => [$stranger->id], 'link' => "https://$secret.example/", 'tags' => [$secret], 'texts' => ['en' => ['title' => $secret, 'text' => $secret]]])); $ask($admin, 'POST', "$d/$to/updates", ['state' => 'found', 'texts' => ['en' => "$secret found"]]);
    $raw = fn (): string => json_encode([array_diff_key((array) DB::table('newsx_notes')->where('id', $to)->first(), ['own' => 0]), DB::table('newsx_updates')->where('note_id', $to)->get()->map(fn (object $one): array => array_diff_key((array) $one, ['own' => 0]))]);
    $see('1.0 finds neither words nor people', [false, '[]'], [stripos($raw(), $secret) !== false, DB::table('newsx_notes')->where('id', $to)->value('targets')]);
    $mine = $ask($admin, 'GET', "$d/$to")[1]; $see('its writer and the person read all of it', [$secret, [$stranger->id], "$secret found", true], [$mine['texts']['en']['title'], $mine['targets'], $mine['updates'][0]['texts']['en'], str_contains($ask($stranger, 'GET', "$c/now")[2], "$secret found")]);
    $ask($admin, 'PUT', "$d/$to", $body(['place' => 'admins', 'kind' => 'trouble', 'texts' => ['en' => ['title' => 'Open now', 'text' => '']]])); $see('for all administrators now: its updates too', [true, null, null], [str_contains($ask($other, 'GET', "$c/now")[2], "$secret found"), DB::table('newsx_notes')->where('id', $to)->value('own'), DB::table('newsx_updates')->where('note_id', $to)->value('own')]);
    $ask($admin, 'PUT', "$d/$to", $body(['place' => 'people', 'kind' => 'trouble', 'targets' => [$stranger->id], 'texts' => ['en' => ['title' => $secret, 'text' => '']]])); $see('and back again', false, stripos($raw(), $secret) !== false);
    // 1.0 removes its own tables only. A key of ours on one of them would keep it there, and the next version would find half a database.
    $see('nothing of ours holds a table of 1.0', [], DB::table('information_schema.REFERENTIAL_CONSTRAINTS')->whereRaw('CONSTRAINT_SCHEMA = database()')->whereIn('REFERENCED_TABLE_NAME', ['newsx_notes', 'newsx_nodes', 'newsx_updates'])->whereIn('TABLE_NAME', ['newsx_to', 'newsx_guest_letters', 'newsx_checks', 'newsx_check_days', 'newsx_guests', 'newsx_texts'])->pluck('TABLE_NAME')->all());
    $short = $write(['place' => 'people', 'targets' => [$stranger->id]]); $ask($admin, 'DELETE', "$d/$short"); $see('removed with everything of it', 0, DB::table('newsx_to')->where('note_id', $short)->count());

    // The louder kind
    $mode = function (User $user, int $id, string $query = '') use ($ask, $c): ?string { return collect($ask($user, 'GET', "$c/now$query")[1]['notes'])->firstWhere('id', $id)['loud'] ?? null; };
    $dialog = $write(['loud' => 'dialog', 'closable' => true]); $banner = $write(['loud' => 'banner', 'closable' => false]); $quiet = $write([]);
    $see('three kinds', ['dialog', 'banner', 'no'], [$mode($person, $dialog), $mode($person, $banner), $mode($person, $quiet)]);
    $see('pressed', [204, 204], [$ask($person, 'POST', "$c/notes/$dialog/heard")[0], $ask($person, 'POST', "$c/notes/$banner/heard")[0]]);
    $see('gone, or quiet when it cannot be closed', [null, 'no'], [$mode($person, $dialog), $mode($person, $banner)]); $see('still loud for others', 'dialog', $mode($stranger, $dialog));
    $ask($admin, 'PUT', "$d/$banner", $body(['loud' => 'banner', 'closable' => false, 'texts' => ['en' => ['title' => 'Changed', 'text' => '']]])); $see('a change is not loud again', 'no', $mode($person, $banner));
    $own = $write(['loud' => 'dialog', 'place' => 'servers', 'targets' => [$server->id]]); $see('an administrator who looks at the server of somebody else is not stopped', ['no', 'dialog'], [$mode($admin, $own, "?server=$server->uuidShort"), $mode($person, $own)]);
    $see('no such kind', ['loud'], $fields($ask($admin, 'POST', $d, $body(['loud' => 'siren']))));

    // Tags
    $tagged = $write(['status' => true, 'tags' => ['security', 'Größe <1>']]); $one = fn (string $lang): array => collect($ask($person, 'GET', "$c/now?language=$lang")[1]['notes'])->firstWhere('id', $tagged)['tags'];
    $see('tags in the language of the reader, own words as they are', [['Security', 'Größe <1>'], ['الأمان', 'Größe <1>']], [$one('en'), $one('ar')]);
    $page = $ask(null, 'GET', '/status')[2]; $see('on the status page, and no code', [true, false], [str_contains($page, 'Größe &lt;1&gt;'), str_contains($page, 'Größe <1>')]);
    $see('four are too many', ['tags'], $fields($ask($admin, 'POST', $d, $body(['tags' => ['a', 'b', 'c', 'd']])))); $see('too long', true, str_starts_with($fields($ask($admin, 'POST', $d, $body(['tags' => [str_repeat('x', 31)]])))[0] ?? '', 'tags'));

    // Texts to use again
    $text = ['name' => 'Update night', 'shared' => false, 'kind' => 'work', 'main' => 'en', 'texts' => ['en' => ['title' => 'Update', 'text' => 'Soon']], 'link' => null, 'tags' => ['update'], 'minutes' => 90, 'ahead' => 24];
    $see('a person has no texts', [404, 404], [$ask($person, 'GET', "$d/texts")[0], $ask($person, 'POST', "$d/texts", $text)[0]]);
    $saved = $ask($admin, 'POST', "$d/texts", $text)[1]['texts']; $own = collect($saved)->firstWhere('name', 'Update night'); $see('kept with all it has', ['work', 90, ['update'], true], [$own['kind'], $own['minutes'], $own['tags'], $own['mine']]);
    $see('nobody else sees an own one', [false, 404], [str_contains($ask($other, 'GET', "$d/texts")[2], 'Update night'), $ask($other, 'DELETE', "$d/texts/{$own['id']}")[0]]);
    $ask($admin, 'POST', "$d/texts", ['shared' => true, 'minutes' => 30] + $text); $mine = collect($ask($stranger, 'GET', "$d/texts")[1]['texts'])->where('name', 'Update night')->values(); $see('the same name replaces it; shared ones are for writers', [1, 30, false], [count($mine), $mine[0]['minutes'], $mine[0]['mine']]);
    $see('a writer removes only own ones', 404, $ask($stranger, 'DELETE', "$d/texts/{$own['id']}")[0]); $see('removed', 204, $ask($admin, 'DELETE', "$d/texts/{$own['id']}")[0]);
    $see('no code as a link', ['link'], $fields($ask($admin, 'POST', "$d/texts", ['link' => 'javascript:alert(1)'] + $text)));

    // Whoever wrote it is no administrator any more: nobody could end it
    $admin->forceFill(['root_admin' => false])->save(); $app->call([$app->make(TidyCommand::class), 'handle']); $see('its writer may no longer write it: over', 'over', Note::query()->findOrFail($to)->state()); $admin->forceFill(['root_admin' => true])->save();
    Note::query()->findOrFail($to)->update(['ends_at' => null]);

    // The author or everybody it is for is gone
    $note = Note::query()->findOrFail($to); $note->forceFill(['author_id' => 999999])->save(); News\Desk::changed(); $tidy = $app->make(TidyCommand::class); $app->call([$tidy, 'handle']); $see('without its author it is over', false, Note::query()->findOrFail($to)->state() === 'live');
    DB::table('newsx_to')->where('note_id', $to)->delete(); $app->call([$tidy, 'handle']); $see('without anybody it is for it is gone', null, Note::query()->find($to));

    // For another website
    $put(['page' => true]); $badge = $ask(null, 'GET', '/status/badge.svg?lang=ar&theme=dark'); $see('badge', [200, 'image/svg+xml; charset=UTF-8', 'cross-origin'], [$badge[0], $badge[3]->headers->get('Content-Type'), $badge[3]->headers->get('Cross-Origin-Resource-Policy')]);
    foreach (Words::LANGUAGES as $lang) { foreach (['good', 'trouble', 'work', 'unknown'] as $state) { foreach (['light', 'dark', 'auto'] as $theme) { $svg = Badge::make('Tom & <Jerry> "x"', $state, $lang, $theme); $read = @simplexml_load_string($svg); $see("badge $lang $state $theme is whole", true, $read !== false && ! str_contains($svg, '<Jerry>')); } } }
    $box = fn (): array => (function (array $a): array { return [$a[0], $a[3]->headers->get('X-Frame-Options'), preg_replace('/.*frame-ancestors /', '', (string) $a[3]->headers->get('Content-Security-Policy'))]; })($ask(null, 'GET', '/status/box'));
    $see('box: every website', [200, null, '*'], $box()); $put(['page' => true, 'sites' => ['https://Example.com/', 'https://*.example.org', '']]); $see('box: only these', [200, null, "'self' https://example.com https://*.example.org"], $box());
    foreach (['/', '/status', '/status/badge.svg', '/status/status.json', '/auth/login'] as $path) { $a = $ask(null, 'GET', $path)[3]; $see("$path in no frame", 'DENY', $a->headers->get('X-Frame-Options')); }
    foreach (["https://a.com; script-src *", "https://a.com\r\nX: y", '*', 'https://*', 'javascript:x', 'https://a.com/path', 'https://a.com https://b.com', "'self'", 'https://ex.*.com'] as $bad) { $see("no website: $bad", ['sites.0'], $fields($ask($admin, 'PUT', "$s/options", ['sites' => [$bad]] + $before + ['intro' => []]))); }
    foreach (['https://a.com/?x', 'javascript:alert(1)', 'https://a.com"onload=', 'a.com'] as $bad) { $see("no own address: $bad", ['home'], $fields($ask($admin, 'PUT', "$s/options", ['home' => $bad] + $before))); }
    $put(['page' => true, 'home' => 'https://status.example.com']); $see('own address in the box and at sign-in', [true, 'https://status.example.com'], [str_contains($ask(null, 'GET', '/status/box')[2], 'href="https://status.example.com?lang=en"') || str_contains($ask(null, 'GET', '/status/box')[2], 'href="https://status.example.com'), $ask(null, 'GET', '/status/sign-in.json')[1]['page'] ?? null]);
    $put(['page' => false]); $see('page off: neither badge nor box', [404, 404], [$ask(null, 'GET', '/status/badge.svg')[0], $ask(null, 'GET', '/status/box')[0]]);
    // The first who asks decides nothing for all others
    $put(['page' => true]); foreach (['/status', '/status/status.json', '/status/feed.atom', '/status/sign-in.json', '/status/box', '/status/badge.svg'] as $path) { Desk::changed(); $ask(null, 'GET', $path, [], ['HTTP_HOST' => 'evil.example', 'HTTP_X_FORWARDED_HOST' => 'evil.example']); $see("$path: a false Host is not kept", false, str_contains($ask(null, 'GET', $path)[2], 'evil.example')); }
} finally {
    $free();
    DB::table('newsx_texts')->where('user_id', $admin->id)->delete();
    $end();
}
exit($wrong ? 1 : 0);
