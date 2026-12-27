<?php

declare(strict_types=1);

namespace News;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use News\Models\Note;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand('news:minute')]
final class MinuteCommand extends Command
{
    protected $signature = 'news:minute';

    protected $description = 'Asks the nodes and everything else on the status page whether they answer, and sends the letters that are due.';

    public function handle(): int
    {
        self::now();

        return self::SUCCESS;
    }

    /**
     * Is News set up: is there a note, or did somebody choose how the nodes are watched? Until then there is no mail to send, no
     * message to give and nobody who would read what a node does.
     */
    public static function waits(): bool
    {
        return (bool) rescue(function (): bool {
            if (Note::query()->exists()) {
                return true;
            }
            $options = Options::all();

            return ($options['page'] || $options['auto'] !== 'off')
                && (Options::saved() || DB::table('newsx_people')->where('writer', true)->exists() || DB::table('newsx_nodes')->where('shown', true)->exists() || DB::table('newsx_checks')->exists());
        }, false);
    }

    /** On the schedule: the nodes are asked in the queue, the rest is on our own tables. */
    public static function minute(): void
    {
        rescue(function (): void {
            $options = Options::all();
            if ($options['page'] || $options['auto'] !== 'off') {
                Round::dispatch();
            }
            if (Look::waits()) {
                Looks::dispatch();
            }
        });
        rescue(fn () => (new Letters)->run());
        rescue(fn () => (new Ring)->run());
    }

    /** By hand: everything here and now. One does not wait for the health of the other. */
    public static function now(): void
    {
        rescue(fn () => (new Measure)->run());
        rescue(fn () => (new Look)->run());
        rescue(fn () => (new Letters)->run());
        rescue(fn () => (new Ring)->run());
    }
}
