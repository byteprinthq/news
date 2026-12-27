<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use News\Models\Note;
use Pterodactyl\Models\User;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand('news:tidy')]
final class TidyCommand extends Command
{
    protected $signature = 'news:tidy';

    protected $description = 'Removes measurements older than 90 days and what belongs to accounts and nodes that are gone.';

    public static function waits(): bool
    {
        return (bool) rescue(fn (): bool => collect(['newsx_days', 'newsx_nodes', 'newsx_letters', 'newsx_seen', 'newsx_people', 'newsx_checks', 'newsx_guests', 'newsx_texts', 'newsx_to'])->contains(fn (string $table): bool => DB::table($table)->exists()), false);
    }

    public function handle(): int
    {
        self::now();

        return self::SUCCESS;
    }

    /** Inside the schedule: a command would start the whole panel. */
    public static function now(): void
    {
        Measure::tidy();
        Look::tidy();
        Guests::tidy();
        SavedTexts::tidy();
        foreach (['sent_at', 'failed_at'] as $key) {
            DB::table('newsx_letters')->where($key, '<', CarbonImmutable::now()->utc()->subDays(30))->delete();
        }
        foreach (['newsx_seen', 'newsx_people', 'newsx_letters', 'newsx_to'] as $table) {
            DB::table($table)->whereNotIn('user_id', User::query()->select('id'))->delete();
        }
        // These have no key on the notes, see the migration.
        foreach (['newsx_to', 'newsx_guest_letters'] as $table) {
            DB::table($table)->whereNotIn('note_id', Note::query()->select('id'))->delete();
        }
        // Written to chosen people: gone when all of them are, and over when whoever wrote it is gone or no administrator any more, because nobody else could end it.
        Note::query()->where('place', 'people')->whereNotIn('id', DB::table('newsx_to')->select('note_id'))->delete();
        Note::query()->where('place', 'people')->whereNotIn('author_id', User::query()->where('root_admin', true)->select('id'))->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', CarbonImmutable::now()->utc())->orWhere('repeat', '!=', 'none'))
            ->update(['ends_at' => CarbonImmutable::now()->utc(), 'repeat' => 'none']);
    }
}
