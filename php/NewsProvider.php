<?php

declare(strict_types=1);

namespace News;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Extensions\ExtensionProvider;

final class NewsProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        $this->loadExtensionViews();
        // What the activity log says about notes. The panel reads its own words from files, so ours are files beside them.
        $this->app->make('translation.loader')->addPath($this->extensionPath('resources', 'activity'));

        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        $this->registerRootRoutes($this->extensionPath('routes', 'root.php'));
        $this->registerCommands([MinuteCommand::class, TidyCommand::class]);
        $this->registerSchedule(function (Schedule $schedule): void {
            // Inside the schedule: a command would start the whole panel every minute.
            // Each job asks one small question first: a panel that does not use News runs nothing.
            $schedule->call(MinuteCommand::minute(...))->everyMinute()->name('news:minute')->withoutOverlapping(5)->when(MinuteCommand::waits(...));
            $schedule->call(TidyCommand::now(...))->dailyAt('04:20')->name('news:tidy')->when(TidyCommand::waits(...));
        });

        Event::listen(function (ExtensionRemoved $removed): void {
            if ($removed->identifier === 'news') {
                foreach (['guest_letters', 'guests', 'texts', 'to', 'check_days', 'checks', 'days', 'nodes', 'people', 'letters', 'seen', 'updates', 'notes'] as $table) {
                    Schema::dropIfExists("newsx_$table");
                }
                DB::table('migrations')->whereIn('migration', ['2026_12_23_000000_create_newsx_tables', '2026_12_23_100000_add_newsx_letter_state', '2026_12_23_200000_add_newsx_rung', '2026_12_27_000000_add_newsx_watching'])->delete();
                Cache::forget('newsx:version');
            }
        });
    }
}
