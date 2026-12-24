<?php

declare(strict_types=1);

namespace News;

use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand('news:minute')]
final class MinuteCommand extends Command
{
    protected $signature = 'news:minute';

    protected $description = 'Asks the nodes whether they answer, and sends the letters that are due.';

    public function handle(): int
    {
        self::now();

        return self::SUCCESS;
    }

    /** One does not wait for the health of the other. */
    public static function now(): void
    {
        rescue(fn () => (new Measure)->run());
        rescue(fn () => (new Letters)->run());
        rescue(fn () => (new Ring)->run());
    }
}
