<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand('news:tidy')]
final class TidyCommand extends Command
{
    protected $signature = 'news:tidy';

    protected $description = 'Removes measurements older than 90 days and what belongs to accounts and nodes that are gone.';

    public function handle(): int
    {
        Measure::tidy();
        foreach (['sent_at', 'failed_at'] as $key) {
            DB::table('newsx_letters')->where($key, '<', CarbonImmutable::now()->utc()->subDays(30))->delete();
        }
        foreach (['newsx_seen', 'newsx_people', 'newsx_letters'] as $table) {
            DB::table($table)->whereNotIn('user_id', User::query()->select('id'))->delete();
        }

        return self::SUCCESS;
    }
}
