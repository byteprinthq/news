<?php
// What calculates and reads: repeated times, small Markdown, percentages, addresses in names. No database.
// docker cp tests <panel>:/tmp/news-tests && docker exec <panel> php /tmp/news-tests/units.php
use Carbon\CarbonImmutable as Time;
use News\AdminController;
use News\Markdown;
use News\StatusPage;
use News\Times;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$asked = $wrong = 0;
$see = function (string $name, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want, 320).', got '.json_encode($got, 320)."\n"; }
};
$turn = function (?string $start, ?string $end, string $repeat, string $now, string $zone = 'UTC', ?string $until = null): ?string {
    $at = fn (?string $text): ?Time => $text === null ? null : Time::parse($text, $zone)->utc();
    $found = Times::turn($at($start), $at($end), $repeat, $at($until), $zone, $at($now));
    return $found === null ? null : ($found['start']?->setTimezone($zone)->format('Y-m-d H:i') ?? '-').' '.($found['end']?->setTimezone($zone)->format('Y-m-d H:i') ?? '-');
};
$see('no times', '- -', $turn(null, null, 'none', '2026-12-23 10:00'));
$see('over', null, $turn('2026-12-01 10:00', '2026-12-01 11:00', 'none', '2026-12-23 10:00'));
$see('ends exactly now', null, $turn(null, '2026-12-23 10:00', 'none', '2026-12-23 10:00'));
$see('before the first', '2027-01-04 22:00 2027-01-04 23:00', $turn('2027-01-04 22:00', '2027-01-04 23:00', 'weekly', '2026-12-23 10:00'));
$see('daily, running', '2026-12-23 09:30 2026-12-23 10:30', $turn('2026-12-01 09:30', '2026-12-01 10:30', 'daily', '2026-12-23 10:00'));
$see('daily, next', '2026-12-24 09:30 2026-12-24 10:30', $turn('2026-12-01 09:30', '2026-12-01 10:30', 'daily', '2026-12-23 10:30'));
$see('daily over midnight', '2026-12-22 23:00 2026-12-23 02:00', $turn('2026-12-01 23:00', '2026-12-02 02:00', 'daily', '2026-12-23 01:00'));
$see('weekly', '2026-12-29 03:00 2026-12-29 04:00', $turn('2026-12-01 03:00', '2026-12-01 04:00', 'weekly', '2026-12-23 01:00'));
$see('monthly on the 31st, short month', '2027-02-28 05:00 2027-02-28 06:00', $turn('2026-12-31 05:00', '2026-12-31 06:00', 'monthly', '2027-02-10 00:00'));
$see('monthly comes back to the 31st', '2027-03-31 05:00 2027-03-31 06:00', $turn('2026-12-31 05:00', '2026-12-31 06:00', 'monthly', '2027-03-01 00:00'));
$see('22:00 stays 22:00 after summer time', '2026-10-26 22:00 2026-10-26 23:00', $turn('2026-10-20 22:00', '2026-10-20 23:00', 'daily', '2026-10-26 12:00', 'Europe/Vienna'));
$see('22:00 stays 22:00 in summer', '2027-03-29 22:00 2027-03-29 23:00', $turn('2027-03-20 22:00', '2027-03-20 23:00', 'daily', '2027-03-29 12:00', 'Europe/Vienna'));
$see('last time', '2026-12-08 03:00 2026-12-08 04:00', $turn('2026-12-01 03:00', '2026-12-01 04:00', 'weekly', '2026-12-02 00:00', 'UTC', '2026-12-10 00:00'));
$see('after the last time', null, $turn('2026-12-01 03:00', '2026-12-01 04:00', 'weekly', '2026-12-09 00:00', 'UTC', '2026-12-10 00:00'));
$see('ten years later', '2036-12-23 09:30 2036-12-23 10:30', $turn('2026-12-01 09:30', '2026-12-01 10:30', 'daily', '2036-12-23 10:00', 'Europe/Vienna'));

foreach (json_decode((string) file_get_contents(__DIR__.'/markdown.json'), true) as [$text, $html]) { $see("markdown $text", $html, Markdown::html($text)); }
$see('plain', "Bold and Help (https://a.example)\n\n- one", Markdown::plain("**Bold** and [Help](https://a.example)\n\n- one"));
$see('odd bytes do not break it', true, is_string(Markdown::html("a\0b ** * ` [ ]( ".str_repeat('*', 5000))));

$see('nothing measured', null, StatusPage::percent(0, 0));
$see('all', 100.0, StatusPage::percent(1440, 0));
$see('one missed minute is not 100', 99.99, StatusPage::percent(129599, 1));
$see('none', 0.0, StatusPage::percent(0, 5));
$see('comma', '99,9', StatusPage::number(99.9, 'de'));
$see('no zeros', '100', StatusPage::number(100.0, 'en'));

foreach (['Frankfurt 1', 'Node A', 'EU West (fast)', 'فرانكفورت', 'Paris 2.0', '欧洲 1', 'Zeit 12:30'] as $name) { $see("a name: $name", false, AdminController::isAddress($name, 'n1.host.example')); }
foreach (['n1.host.example', 'Frankfurt N1.Host.Example', '10.0.0.4', 'a 203.0.113.9 b', 'fra.other.net', '2001:db8::1'] as $name) { $see("an address: $name", true, AdminController::isAddress($name, 'n1.host.example')); }
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
