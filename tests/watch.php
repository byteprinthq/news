<?php
// What the status page watches besides nodes: which addresses may be asked, what counts as an answer, how long it takes, who may set it up, what guests read.
//   php tests/watch.php                  without any other side
//   php tests/watch.php <name>           with tests/side.py under that name in the network of the panel
//   php tests/watch.php <name> open      and with a few places on the open internet
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use News\Address;
use News\Asker;
use News\Checks;
use News\Look;
use News\Models\Note;
use News\Outside;
use News\Refused;

require __DIR__.'/asks.php';
$try = fn (Closure $do): string => (function () use ($do): string { try { return 'yes '.$do(); } catch (Refused $no) { return $no->getMessage(); } })();
[$side, $open] = [$args[1] ?? null, ($args[2] ?? '') === 'open'];
// What curl itself said of each website, from the very same question: Asker finds this one before the function of PHP.
$curl = [];
eval('namespace News; function curl_multi_info_read($all) { $said = \\curl_multi_info_read($all); if ($said !== false) { $GLOBALS["curl"][\\curl_getinfo($said["handle"], CURLINFO_EFFECTIVE_URL)] = $said["result"]." ".\\curl_strerror($said["result"]).": ".\\curl_error($said["handle"]); } return $said; }');

try {
    // One spelling for everything, and nothing that two programs read differently
    foreach (['EXAMPLE.com.' => 'yes example.com', '[::1]' => 'yes ::1', '0:0::1' => 'yes ::1', '127.1' => 'host', '2130706433' => 'host', '0x7f.1' => 'host', '0177.0.0.1' => 'host', '127.0.0.1.' => 'host', 'a b.com' => 'host', "a\nb" => 'host', 'exa%6dple.com' => 'host', 'bücher.de' => 'host', '' => 'host', '-a.com' => 'host', 'a..b' => 'host', str_repeat('a', 64).'.com' => 'host', 'a.com/x' => 'host', 'a.com:80' => 'host', '１２７.0.0.1' => 'host'] as $in => $want) {
        $see("host $in", $want, $try(fn (): string => Outside::host((string) $in)));
    }
    foreach (['HTTPS://Example.com' => 'yes https://example.com/', 'http://a.com:81/x?y=1#z' => 'yes http://a.com:81/x?y=1', 'http://[::ffff:127.0.0.1]/' => 'yes http://[::ffff:127.0.0.1]/', 'ftp://a.com' => 'host', 'file:///etc/passwd' => 'host', 'gopher://a.com' => 'host', 'http://u:p@a.com' => 'host', 'http://a.com@127.0.0.1/' => 'host',
        'http://a.com\\@b.com/' => 'host', 'http://a.com:0/' => 'host', 'http://2130706433/' => 'host', '//a.com' => 'host', 'a.com' => 'host', "http://a.com/\r\nX: y" => 'host', 'http://a.com/ x' => 'host', 'http:///x' => 'host', 'https://a.com/'.str_repeat('x', 500) => 'host'] as $in => $want) {
        $see('url '.substr($in, 0, 50), $want, $try(fn (): string => Outside::url($in)));
    }
    // Which addresses may be asked: open internet, the owner's own network, nodes
    foreach (['1.1.1.1' => 'yyy', '2606:4700::1111' => 'yyy', '10.0.0.5' => 'nyy', '172.16.0.1' => 'nyy', '172.31.255.255' => 'nyy', '172.32.0.1' => 'yyy', '192.168.1.1' => 'nyy', '100.64.0.1' => 'nyy', 'fd12::1' => 'nyy', '127.0.0.1' => 'nny', '::1' => 'nny', '0.0.0.0' => 'nny', '169.254.169.254' => 'nnn', '::ffff:169.254.169.254' => 'nnn',
        'fd00:ec2::254' => 'nnn', '100.100.100.200' => 'nnn', 'fd20:ce::254' => 'nnn', 'fd00:c1::a9fe:a9fe' => 'nnn', 'fd00:42::42' => 'nnn', '168.63.129.16' => 'nnn', 'fe80::1' => 'nnn', '224.0.0.1' => 'nny', '255.255.255.255' => 'nny', '::ffff:10.0.0.1' => 'nyy', '::ffff:127.0.0.1' => 'nny', '64:ff9b::7f00:1' => 'nny', '2002:7f00:1::' => 'nny', '2001:db8::1' => 'nny', '2001::1' => 'nny', '192.0.2.1' => 'nny', '198.18.0.1' => 'nny', 'nonsense' => 'nnn'] as $ip => $want) {
        $see("fits $ip", $want, implode('', array_map(fn (string $trust): string => Outside::fits($ip, $trust) ? 'y' : 'n', [Outside::OPEN, Outside::INSIDE, Outside::NODE])));
    }
    $see('one closed address among open ones', 'inside', $try(fn (): string => Outside::pick('a.com', ['1.1.1.1', '127.0.0.1'], Outside::OPEN)));
    $see('IPv4 first', 'yes 1.1.1.1', $try(fn (): string => Outside::pick('a.com', ['2606:4700::1111', '1.1.1.1'], Outside::OPEN)));
    $see('no such name', 'name', $try(fn (): string => Outside::pick('a.com', [], Outside::OPEN)));
    $see('silent name service', 'silent', $try(fn (): string => Outside::pick('a.com', null, Outside::OPEN)));
    // Answers of games
    foreach (['nothing' => ['', null], 'half' => ["\x05\x00", null], 'letters' => ['HTTP/1.1 400 Bad', null], 'all ones' => ["\xff\xff\xff\xff\xff\xff", false], 'short' => ["\x01\x00", false], 'no json' => ["\x05\x00\x03abc", false], 'right' => ["\x12\x00\x10".'{"version":null} ', false], 'right one' => ["\x10\x00\x0e".'{"players":{}}', true]] as $name => [$in, $want]) { $see("java $name", $want, Asker::isJava($in)); }
    $see('bedrock', [false, false], [Asker::isBedrock(''), Asker::isBedrock("\x1c".str_repeat('x', 40))]);

    // Who may set it up
    $web = ['kind' => 'web', 'url' => 'https://example.com', 'name' => 'Shop', 'part' => 'Websites'];
    foreach ([[null, 401], [$person, 403]] as [$user, $code]) { foreach ([['POST', 'checks'], ['POST', 'checks/try'], ['PUT', 'checks/1'], ['DELETE', 'checks/1'], ['PUT', 'things'], ['DELETE', 'guests']] as [$method, $path]) { $see("$method $path", $code, $ask($user, $method, "$s/$path", $web)[0]); } }
    foreach (['no kind' => [['kind' => 'x'], 'kind', 'unfit'], 'no address' => [['url' => ''], 'url', 'required'], 'loopback' => [['url' => 'http://127.0.0.1/'], 'url', 'inside'], 'loopback although inside' => [['url' => 'http://127.0.0.1/', 'inside' => true], 'url', 'inside'], 'keys of a rented machine' => [['url' => 'http://169.254.169.254/', 'inside' => true], 'url', 'inside'],
        'private' => [['url' => 'http://10.0.0.5/'], 'url', 'inside'], 'the panel' => [['url' => Address::to('/api')], 'url', 'itself'], 'another protocol' => [['url' => 'file:///etc/passwd'], 'url', 'host'], 'expect' => [['expect' => 99], 'expect', null], 'no name' => [['name' => ' '], 'name', 'required'],
        'port' => [['kind' => 'tcp', 'host' => 'a.com'], 'port', 'required'], 'port too large' => [['kind' => 'tcp', 'host' => 'a.com', 'port' => 70000], 'port', null], 'own network told' => [['url' => 'http://10.0.0.5/', 'inside' => true, 'name' => 'at 10.0.0.5'], 'name', 'address'], 'no such server' => [['kind' => 'server', 'server' => 999999, 'how' => 'runs'], 'server', 'required'],
        'no how' => [['kind' => 'server', 'server' => $server->id, 'how' => 'x'], 'how', null]] as $name => [$more, $field, $say]) {
        $answer = $ask($admin, 'POST', "$s/checks", $more + $web);
        $see("wrong: $name", [422, [$field]], [$answer[0], $fields($answer)]);
        if ($say !== null && $say !== 'unfit') { $see("says why: $name", true, str_contains($answer[2], $say)); }
    }
    DB::table('newsx_checks')->delete(); $put(['page' => true]);
    $add = function (array $more) use ($ask, $admin, $s, $web): int { $answer = $ask($admin, 'POST', "$s/checks", $more + $web); if ($answer[0] !== 200) { throw new RuntimeException($answer[2]); } return (int) DB::table('newsx_checks')->max('id'); };
    $shop = $add([]); $inside = $add(['kind' => 'tcp', 'host' => '10.255.255.9', 'port' => 9, 'inside' => true, 'name' => 'Storage', 'part' => 'Inside']); $game = $add(['kind' => 'server', 'server' => $server->id, 'how' => 'runs', 'name' => 'Survival', 'part' => 'Games']);
    $rows = $ask($admin, 'GET', "$s/options")[1]['things'];
    $see('all are there', ['Shop', 'Storage', 'Survival'], array_values(array_intersect(array_column($rows, 'name'), ['Shop', 'Storage', 'Survival'])));
    // Order, names and groups together with the nodes
    $order = [['id' => $game, 'check' => true, 'name' => 'Survival', 'group' => 'Games', 'shown' => true], ['id' => $node->id, 'check' => false, 'name' => 'Vienna', 'group' => 'Machines', 'shown' => true], ['id' => $shop, 'check' => true, 'name' => "Shop\n<b>", 'group' => 'Websites', 'shown' => true], ['id' => $inside, 'check' => true, 'name' => 'Storage', 'group' => 'Inside', 'shown' => false], ['id' => 999999, 'check' => true, 'name' => 'Gone', 'shown' => true]];
    $see('order saved', 200, $ask($admin, 'PUT', "$s/things", ['things' => $order])[0]);
    $see('twice the same', 422, $ask($admin, 'PUT', "$s/things", ['things' => [$order[0], $order[0]]])[0]);
    $see('a check without a name', ['things.0.name'], $fields($ask($admin, 'PUT', "$s/things", ['things' => [['name' => ''] + $order[0]]])));
    $see('the address of the own network as a name', ['things.0.name'], $fields($ask($admin, 'PUT', "$s/things", ['things' => [['name' => '10.255.255.9'] + $order[3]]])));
    [, $json, $raw] = $ask(null, 'GET', '/status/status.json');
    $see('guests read order and groups, not what is hidden', [['Survival', 'Games', 'server'], ['Shop <b>', 'Websites', 'web']], array_map(fn (array $one): array => [$one['name'], $one['group'], $one['kind']], $json['checks']));
    $see('and no address or reason', [], array_values(array_filter(['example.com', '10.255.255.9', 'reason', 'Storage', $server->uuid, $server->name, 'target'], fn (string $one): bool => str_contains($raw, $one))));
    $page = $ask(null, 'GET', '/status')[2];
    $see('the page: groups in order', true, ($g = strpos($page, 'Games')) !== false && $g < strpos($page, 'Machines') && strpos($page, 'Machines') < strpos($page, 'Websites'));
    $see('the page: a name is no code', [true, false, false], [str_contains($page, 'Shop &lt;b&gt;'), str_contains($page, 'Shop <b>'), str_contains($page, 'example.com')]);

    // Counting: once a minute, not while there is planned work, and nothing about something that was changed meanwhile
    $now = Time::parse('2031-05-05 12:00:30'); $says = 'running'; $during = null;
    $days = fn (int $id): array => (array) (DB::table('newsx_check_days')->where('check_id', $id)->selectRaw('sum(good) good, sum(bad) bad, sum(work) work')->first());
    $count = fn (int $id): array => array_map(intval(...), array_values($days($id)));
    Event::fake([]);
    Http::fake(function () use (&$says, &$during) { $during && $during(); return $says === null ? Http::response('', 500) : Http::response(['state' => $says]); });
    DB::table('newsx_checks')->whereIn('id', [$shop, $inside])->delete();
    $row = fn (): object => DB::table('newsx_checks')->where('id', $game)->first();
    (new Look)->run($now); (new Look)->run($now); $see('once a minute', [1, 0, 0], $count($game));
    $says = 'offline'; (new Look)->run($now->addMinute()); $see('off', [[1, 1, 0], 'off', 1], [$count($game), $row()->reason, (int) $row()->row]);
    $says = null; (new Look)->run($now->addMinutes(2)); $see('its node is away', 'node', $row()->reason);
    Time::setTestNow($now->addMinutes(2)); News\Desk::changed(); $see('away for two minutes', 'away', $ask(null, 'GET', '/status/status.json')[1]['checks'][0]['state']); Time::setTestNow();
    foreach (['by its name' => ['checks' => [$game], 'status' => true], 'by its server' => ['place' => 'servers', 'targets' => [$server->id]], 'by its node' => ['place' => 'nodes', 'targets' => [$server->node_id]], 'by its egg' => ['place' => 'eggs', 'targets' => [$server->egg_id]]] as $name => $more) {
        $planned = $ask($admin, 'POST', $d, $body(['kind' => 'work', 'starts_at' => $now->subHour()->toAtomString(), 'ends_at' => $now->addHours(5)->toAtomString()] + $more));
        $was = $count($game)[2]; (new Look)->run($now = $now->addMinutes(5)); $see("planned work $name", $was + 1, $count($game)[2]); Note::query()->whereKey($planned[1]['id'])->delete();
    }
    $sum = array_sum($count($game)); $during = function () use ($game): void { DB::table('newsx_checks')->where('id', $game)->update(['target' => json_encode(['how' => 'tcp'])]); };
    (new Look)->run($now = $now->addMinutes(5)); $see('changed meanwhile: nothing is noted', $sum, array_sum($count($game))); $during = null;
    DB::table('newsx_checks')->where('id', $game)->update(['target' => json_encode(['how' => 'runs'])]);
    DB::table('servers')->where('id', $server->id)->update(['status' => 'suspended']); (new Look)->run($now = $now->addMinutes(5)); $see('suspended: not measured', $sum, array_sum($count($game)));
    $see('and the owner reads why', 'rests', collect($ask($admin, 'GET', "$s/options")[1]['things'])->firstWhere('id', $game)['reason'] ?? null);
    DB::table('servers')->where('id', $server->id)->update(['status' => null]);
    $put(['page' => false]); (new Look)->run($now = $now->addMinutes(5)); $see('page off: nothing is asked', [$sum, false], [array_sum($count($game)), Look::waits()]); $put(['page' => true]);
    DB::table('newsx_checks')->where('id', $game)->update(['server_id' => 999999]); $see('a deleted server is on no page', [], $ask(null, 'GET', '/status/status.json')[1]['checks']); Look::tidy(); $see('and tidied away', 0, DB::table('newsx_checks')->where('id', $game)->count());
    $see('nothing left: nothing waits', false, Look::waits());
    for ($n = DB::table('newsx_checks')->count(); $n < Checks::MOST; $n++) { DB::table('newsx_checks')->insert(['kind' => 'tcp', 'name' => "n$n", 'target' => '{"host":"a.com","port":1}']); }
    $see('one too many', ['kind'], $fields($ask($admin, 'POST', "$s/checks", $web)));
    DB::table('newsx_checks')->delete();

    // A website that stands on two machines, each with a certificate of its own, answers with one and then with the other
    $put(['page' => true, 'auto' => 'draft']); $id = $add([]); $now = Time::parse('2031-06-01 12:00:00'); $notes = fn (): int => Note::query()->where('id', '>', $last)->where('auto', true)->where('place', 'admins')->count();
    $sees = function (Time $ends) use ($id, &$now): void { (new ReflectionMethod(Look::class, 'certificate'))->invoke(null, DB::table('newsx_checks')->where('id', $id)->first(), $ends, $now = $now->addMinute()); };
    [$soon, $later, $far] = [$now->addDays(5), $now->addDays(10), $now->addDays(200)];
    for ($n = 0; $n < 6; $n++) { $sees($soon); $sees($far); } $see('one machine renewed, one not: told once', 1, $notes());
    for ($n = 0; $n < 6; $n++) { $sees($soon); $sees($later); } $see('two that end soon: told once for each at most', true, $notes() <= 2);
    $sees($far); $see('renewed: nothing stands there any more', 0, Note::query()->where('id', '>', $last)->where('auto', true)->where('place', 'admins')->where('ends_at', '>', $now)->count());
    $now = $far->subDays(5); $sees($far); $see('the next one that ends is told again', 1, Note::query()->where('id', '>', $last)->where('auto', true)->where('place', 'admins')->where('ends_at', '>', $now)->count());
    DB::table('newsx_checks')->delete(); Note::query()->where('id', '>', $last)->where('auto', true)->delete();

    if ($side !== null) {
        $at = fn (string $path, array $more = []): array => $more + ['kind' => 'web', 'trust' => Outside::INSIDE, 'url' => "http://$side:8080$path"];
        $line = fn (string $kind, int $port, array $more = []): array => $more + ['kind' => $kind, 'trust' => Outside::INSIDE, 'host' => $side, 'port' => $port];
        $asking = ['fine' => [$at('/'), null], 'code 404' => [$at('/code/404'), 'code:404'], 'expected 404' => [$at('/code/404', ['expect' => 404]), null], 'expected 200, got 201' => [$at('/code/201', ['expect' => 200]), 'code:201'], '204' => [$at('/code/204'), null], 'word' => [$at('/', ['word' => 'Größe 42']), null], 'no word' => [$at('/', ['word' => 'closed']), 'word'],
            'word in nothing' => [$at('/empty', ['word' => 'x']), 'word'], 'nothing is fine' => [$at('/empty'), null], 'three hops' => [$at('/hop/3'), null], 'four hops' => [$at('/hop/4'), 'hops'], 'expected 302' => [$at('/hop/1', ['expect' => 302]), null], 'slow' => [$at('/slow'), 'late'], 'drip without a word' => [$at('/drip'), null], 'drip with a word' => [$at('/drip', ['word' => 'x']), 'late'],
            'needle behind the end' => [$at('/huge', ['word' => 'needle']), 'word'], 'sent to the keys of the machine' => [$at('/to?http://169.254.169.254/latest'), 'inside'], 'sent home' => [$at('/to?http://127.0.0.1/'), 'inside'], 'sent home in disguise' => [$at('/to?http://2130706433/'), 'inside'], 'sent to a file' => [$at('/to?file:///etc/passwd'), 'host'], 'nobody there' => [['url' => "http://$side:9/"] + $at(''), 'refused'],
            'not said to be inside' => [$at('/', ['trust' => Outside::OPEN]), 'inside'], 'no such name' => [['url' => 'http://nobody.invalid/'] + $at(''), 'name'], 'java' => [$line('java', 25565), null], 'java in slices' => [$line('java', 25566), null], 'java is a website' => [$line('java', 25567), 'answer'], 'java is silent' => [$line('java', 25568), 'late'], 'java hangs up' => [$line('java', 25569), 'answer'], 'java nobody' => [$line('java', 9), 'refused'],
            'java by its usual port' => [$line('java', 0), null], 'bedrock' => [$line('bedrock', 19132), null], 'bedrock, first packet lost' => [$line('bedrock', 19133), null], 'bedrock nonsense' => [$line('bedrock', 19134), 'late'], 'bedrock nobody' => [$line('bedrock', 9), 'refused'], 'tcp' => [$line('tcp', 8080), null], 'tcp nobody' => [$line('tcp', 9), 'refused'], 'tcp into the void' => [['host' => '10.255.255.1'] + $line('tcp', 9), 'late'], 'tcp not inside' => [$line('tcp', 8080, ['trust' => Outside::OPEN]), 'inside']];
        $start = microtime(true); $found = Asker::ask(array_map(fn (array $one): array => $one[0], $asking)); $took = microtime(true) - $start;
        foreach ($asking as $name => [, $want]) { $see("side: $name", [$want === null, $want], [$found[$name]->good ?? null, $found[$name]->reason ?? null]); }
        $see('all together within the slowest, not one after the other', true, $took < 20); echo count($asking).' places in '.round($took, 1)." s\n";
        // As the server list of a game: from outside the time counts
        $start = microtime(true); $many = Asker::ask(array_fill(0, 100, $line('java', 25565))); $see('100 at once', 100, count(array_filter($many, fn ($one): bool => $one->good))); echo '100 game servers in '.round(microtime(true) - $start, 2)." s\n";
        $start = microtime(true); $many = Asker::ask(array_fill(0, 100, $at('/slow')), microtime(true) + 25); $took = microtime(true) - $start; $see('100 dead websites end in time', true, $took < 25); echo '100 websites that never answer: given up after '.round($took, 1).' s, '.count($many)." noted\n";
        $see('no time: nobody is asked', [], Asker::ask(['a' => $at('/')], microtime(true) + 1));
        $answer = $ask($admin, 'POST', "$s/checks/try", ['kind' => 'web', 'url' => "http://$side:8080/", 'inside' => true]); $see('try it', [200, true, null], [$answer[0], $answer[1]['good'], $answer[1]['reason']]);
        $see('try it: not inside', [false, 'inside'], array_values(array_intersect_key($ask($admin, 'POST', "$s/checks/try", ['kind' => 'web', 'url' => "http://$side:8080/"])[1], ['good' => 0, 'reason' => 0]))); $see('trying keeps nothing', 0, DB::table('newsx_checks')->count());
    }
    if ($open) {
        $asking = ['a website' => [['kind' => 'web', 'url' => 'https://example.com/', 'word' => 'Example Domain'], null], 'sent on to https' => [['kind' => 'web', 'url' => 'http://github.com/'], null], 'ended certificate' => [['kind' => 'web', 'url' => 'https://expired.badssl.com/'], 'certificate'], 'certificate of somebody else' => [['kind' => 'web', 'url' => 'https://wrong.host.badssl.com/'], 'certificate'],
            'own certificate' => [['kind' => 'web', 'url' => 'https://self-signed.badssl.com/'], 'certificate'], 'java by name' => [['kind' => 'java', 'host' => 'mc.hypixel.net'], null], 'java with a port of its own' => [['kind' => 'java', 'host' => 'play.cubecraft.net'], null], 'bedrock' => [['kind' => 'bedrock', 'host' => 'geo.hivebedrock.network'], null], 'tcp' => [['kind' => 'tcp', 'host' => 'one.one.one.one', 'port' => 443], null]];
        $found = Asker::ask(array_map(fn (array $one): array => $one[0] + ['trust' => Outside::OPEN], $asking));
        foreach ($asking as $name => [, $want]) { $see("open: $name", [$want === null, $want], [$found[$name]->good ?? null, $found[$name]->reason ?? null]); echo "$name: ".($found[$name]->milliseconds ?? '-').' ms '.($found[$name]->until ?? '').(isset($asking[$name][0]['url']) ? ' curl '.($curl[$asking[$name][0]['url']] ?? 'was not asked') : '')."\n"; }
        $see('the certificate has an end', true, $found['a website']->until > Time::now());
        // Fourteen days before its end administrators read about it, once
        $put(['page' => true, 'auto' => 'draft']); $id = $add([]); $ends = $found['a website']->until; $told = fn (): int => Note::query()->where('id', '>', $last)->where('auto', true)->where('place', 'admins')->count();
        (new Look)->run($ends->subDays(20)); $see('twenty days before: nothing', 0, $told());
        (new Look)->run($ends->subDays(10)); (new Look)->run($ends->subDays(9)); $see('ten days before: once', 1, $told());
    }
} finally {
    $end();
}
exit($wrong ? 1 : 0);
