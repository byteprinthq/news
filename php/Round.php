<?php

declare(strict_types=1);

namespace News;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Asking the nodes, in the queue: the schedule of the panel only asks for it, so that a node that is slow holds up no schedule of any
 * server. One at a time.
 */
final class Round implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Seconds after which no further nodes are asked. They come first the next time. */
    private const int SECONDS = 40;

    public int $tries = 1;

    public int $timeout = 55;

    public int $uniqueFor = 120;

    public function __construct()
    {
        $this->onQueue('standard');
    }

    public function handle(): void
    {
        (new Measure)->run(until: microtime(true) + self::SECONDS);
    }
}
