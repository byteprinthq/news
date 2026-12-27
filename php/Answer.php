<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;

/** What came back from one check. "reason" is a word of ours: why it does not count as an answer. */
final readonly class Answer
{
    public function __construct(public bool $good, public ?string $reason = null, public ?int $milliseconds = null, public ?CarbonImmutable $until = null) {}
}
