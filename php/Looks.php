<?php

declare(strict_types=1);

namespace News;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Asking what the status page watches besides nodes, in the queue. One at a time and in short pieces, so that others get their turn. */
final class Looks implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Seconds after which nothing further is asked. It comes first the next time. */
    private const int SECONDS = 25;

    public int $tries = 1;

    public int $timeout = 50;

    public int $uniqueFor = 120;

    public function __construct()
    {
        $this->onQueue('standard');
    }

    public function handle(): void
    {
        (new Look)->run(until: microtime(true) + self::SECONDS);
    }
}
