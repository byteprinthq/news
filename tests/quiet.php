<?php

// What runs on the schedule of the panel, and when: nothing while the extension is not set up, the right minute once it is.
// Everything happens inside one database transaction that is taken back at the end, on a test panel with the extension installed.
// Never point it at a panel people use: the queue and the mails are stand-ins, the rows are not touched for good.
declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as Job;
use Illuminate\Bus\UniqueLock;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use News\Models\Note;
use News\Measure;
use News\Options;
use News\Round;
use Pterodactyl\Services\Extensions\ExtensionSettings;

const PREFIX = 'news:';

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Starts the console of the panel, which is where extensions hand in their jobs.
$app->make(Kernel::class)->all();
Queue::fake();
Notification::fake();

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};
$job = fn (string $name): Job => collect($app->make(Schedule::class)->events())->first(fn (Job $one): bool => $one->description === $name)
    ?? throw new RuntimeException("no job $name");
$at = function (string $time): void {
    Carbon::setTestNow(Carbon::parse($time, 'UTC'));
    CarbonImmutable::setTestNow(CarbonImmutable::parse($time, 'UTC'));
};
// What the schedule would do at this time: the jobs whose minute it is and whose question is answered with yes.
$runs = function (string $time) use ($app, $at): array {
    $at($time);
    $names = collect($app->make(Schedule::class)->events())->filter(fn (Job $one): bool => str_starts_with((string) $one->description, PREFIX) && $one->isDue($app) && $one->filtersPass($app))
        ->map(fn (Job $one): string => substr((string) $one->description, strlen(PREFIX)))->sort()->values()->all();
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();

    return $names;
};
$times = ['2026-12-27 00:00:00', '2026-12-27 01:20:00', '2026-12-27 03:47:00', '2026-12-27 04:20:00', '2026-12-27 04:35:00', '2026-12-27 12:00:00', '2026-12-27 12:01:00', '2026-12-27 12:23:00', '2026-12-27 12:47:00'];
$word = strtolower(Str::random(8));

DB::beginTransaction();
try {
    $empty = function (): void {
        foreach (['newsx_letters', 'newsx_seen', 'newsx_updates', 'newsx_notes', 'newsx_people', 'newsx_nodes', 'newsx_days'] as $table) {
            DB::table($table)->delete();
        }
        (new ExtensionSettings('news'))->forget('options');
    };
    $empty();
    foreach ($times as $time) {
        $is("nothing set up, $time", [], $runs($time));
    }

    Options::save(['line' => 'top', 'page' => false, 'intro' => [], 'auto' => 'draft', 'after' => 5, 'pace' => 30]);
    $is('saved settings: the nodes are asked every minute', ['minute'], $runs('2026-12-27 12:01:00'));
    $is('no rows to tidy yet', ['minute'], $runs('2026-12-27 04:20:00'));
    Options::save(['line' => 'top', 'page' => false, 'intro' => [], 'auto' => 'off', 'after' => 5, 'pace' => 30]);
    $is('saved with everything off', [], $runs('2026-12-27 12:01:00'));
    Options::save(['line' => 'top', 'page' => true, 'intro' => [], 'auto' => 'off', 'after' => 5, 'pace' => 30]);
    $is('the status page alone', ['minute'], $runs('2026-12-27 12:01:00'));

    $empty();
    DB::table('newsx_people')->insert(['user_id' => User::query()->value('id'), 'writer' => true]);
    $is('a writer was added', ['minute'], $runs('2026-12-27 12:01:00'));
    $empty();
    DB::table('newsx_people')->insert(['user_id' => User::query()->value('id'), 'no_mail' => true]);
    $is('somebody who only said no mail sets nothing up', [], $runs('2026-12-27 12:01:00'));

    $empty();
    $note = Note::query()->create(['published' => true, 'kind' => 'info', 'place' => 'everywhere', 'targets' => [], 'main' => 'en', 'texts' => ['en' => ['title' => "quiet $word", 'text' => '']], 'mail' => true, 'changed_at' => now()]);
    Options::save(['line' => 'top', 'page' => false, 'intro' => [], 'auto' => 'off', 'after' => 5, 'pace' => 30]);
    $is('a note alone is enough, for its letters', ['minute'], $runs('2026-12-27 12:01:00'));
    Options::save(['line' => 'top', 'page' => true, 'intro' => [], 'auto' => 'off', 'after' => 5, 'pace' => 30]);
    $release = fn () => (new UniqueLock(app('cache')->store()))->release(new Round);
    $release();
    // A node that does not answer: an address nothing answers on.
    DB::table('nodes')->update(['fqdn' => '10.255.255.1']);
    $took = function (callable $work): float {
        $start = microtime(true);
        $work();

        return microtime(true) - $start;
    };
    $is('the schedule does not wait for the nodes', true, $took(function () use ($job, $app): void {
        $job('news:minute')->run($app);
        $job('news:minute')->run($app);
    }) < 2);
    $is('it asks for one look at them', 1, Queue::pushed(Round::class)->count());
    $silent = $took(fn () => (new Round)->handle());
    $is('which gives up on a silent node after seconds', true, $silent < 12);
    $is('and notes that it did not answer', 0, (int) DB::table('newsx_nodes')->value('answers'));
    echo 'round with a silent node: ', round($silent, 1), " s\n";
    $sum = (int) DB::table('newsx_days')->sum(DB::raw('bad + work + good'));
    (new Measure)->run(CarbonImmutable::now()->addMinutes(2), microtime(true) - 1);
    $is('no time left: no node is asked, none is noted', $sum, (int) DB::table('newsx_days')->sum(DB::raw('bad + work + good')));
    $release();
    $is('the letters of the note were listed', true, $note->fresh()->mailed_at !== null && DB::table('newsx_letters')->where('note_id', $note->id)->exists());

    DB::table('newsx_days')->insert(['node_id' => 1, 'day' => '2020-01-01', 'good' => 1]);
    $is('tidying at its minute only', [['minute', 'tidy'], ['minute']], [$runs('2026-12-27 04:20:00'), $runs('2026-12-27 04:21:00')]);
    $job('news:tidy')->run($app);
    $is('the old day is gone, without a second program', 0, DB::table('newsx_days')->where('day', '2020-01-01')->count());
} finally {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
}
echo "$asked checked, ", $wrong === 0 ? 'all right' : "$wrong wrong", "\n";
exit($wrong === 0 ? 0 : 1);
