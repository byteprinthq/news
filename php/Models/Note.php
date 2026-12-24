<?php

declare(strict_types=1);

namespace News\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use News\Times;

/**
 * @property int $id
 * @property bool $published
 * @property string $kind
 * @property string $place
 * @property list<int> $targets
 * @property array<string, array{title: string, text: string, link_text?: string}> $texts
 * @property string $main
 * @property string|null $link
 * @property bool $signin
 * @property bool $status
 * @property bool $closable
 * @property bool $pinned
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property int $ahead
 * @property string $repeat
 * @property CarbonImmutable|null $repeat_until
 * @property string $zone
 * @property CarbonImmutable|null $solved_at
 * @property CarbonImmutable|null $changed_at
 * @property bool $auto
 * @property bool $blind
 * @property bool $mail
 * @property CarbonImmutable|null $mailed_at
 * @property int|null $author_id
 */
final class Note extends Model
{
    public const array KINDS = ['info', 'work', 'trouble', 'good'];

    public const array PLACES = ['everywhere', 'list', 'nodes', 'eggs', 'servers', 'signin', 'admins'];

    /** Where guests may read along: only what is meant for everybody. A note for some servers, nodes or administrators is not. */
    public const array PUBLIC = ['everywhere', 'list', 'signin'];

    protected $table = 'newsx_notes';

    protected $guarded = [];

    protected $attributes = ['published' => false, 'targets' => '[]', 'signin' => false, 'status' => false, 'closable' => true, 'pinned' => false, 'ahead' => 0, 'repeat' => 'none', 'zone' => 'UTC', 'auto' => false, 'mail' => false, 'blind' => false];

    protected $casts = [
        'published' => 'boolean', 'targets' => 'array', 'texts' => 'array', 'signin' => 'boolean', 'status' => 'boolean', 'closable' => 'boolean',
        'pinned' => 'boolean', 'starts_at' => Moment::class, 'ends_at' => Moment::class, 'ahead' => 'integer', 'repeat_until' => Moment::class,
        'solved_at' => Moment::class, 'changed_at' => Moment::class, 'auto' => 'boolean', 'blind' => 'boolean', 'mail' => 'boolean', 'mailed_at' => Moment::class, 'author_id' => 'integer',
    ];

    public function isPublic(): bool
    {
        return in_array($this->place, self::PUBLIC, true);
    }

    /** @return HasMany<Update, $this> */
    public function updates(): HasMany
    {
        return $this->hasMany(Update::class)->orderByDesc('id');
    }

    /** @return array{start: CarbonImmutable|null, end: CarbonImmutable|null}|null the time that runs or comes next */
    public function turn(?CarbonImmutable $now = null): ?array
    {
        return Times::turn($this->starts_at, $this->ends_at, $this->repeat, $this->repeat_until, $this->zone, $now ?? CarbonImmutable::now());
    }

    /** From when people see it: work is told some hours ahead. */
    public function visibleFrom(?array $turn): ?CarbonImmutable
    {
        return ($turn['start'] ?? null)?->subHours($this->ahead);
    }

    /** draft, planned (nobody sees it yet), live or over */
    public function state(?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();
        $turn = $this->turn($now);

        return match (true) {
            ! $this->published => 'draft',
            $turn === null => 'over',
            ($from = $this->visibleFrom($turn)) !== null && $from > $now => 'planned',
            default => 'live',
        };
    }

    /** The work itself is going on, not only told about. */
    public function isRunning(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        $turn = $this->turn($now);

        return $this->published && $turn !== null && ($turn['start'] === null || $turn['start'] <= $now);
    }

    /** @return array{title: string, text: string, link_text: string, language: string} in this language, or the one it was written in */
    public function words(string $language): array
    {
        $has = trim($this->texts[$language]['title'] ?? '') !== '' ? $language : $this->main;
        $words = $this->texts[$has] ?? reset($this->texts) ?: [];

        return ['title' => $words['title'] ?? '', 'text' => $words['text'] ?? '', 'link_text' => $words['link_text'] ?? '', 'language' => $has];
    }
}
