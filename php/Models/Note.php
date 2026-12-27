<?php

declare(strict_types=1);

namespace News\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use News\Times;
use News\Words;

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
 * @property string $loud
 * @property list<string> $tags
 * @property list<int> $checks
 * @property bool $mail_people
 * @property CarbonImmutable|null $people_rung_at
 * @property CarbonImmutable|null $people_rung_back_at
 * @property CarbonImmutable|null $guests_at
 * @property array<string, mixed>|null $own
 */
final class Note extends Model
{
    public const array KINDS = ['info', 'work', 'trouble', 'good'];

    public const array PLACES = ['everywhere', 'list', 'nodes', 'eggs', 'servers', 'signin', 'admins', 'people'];

    /** The louder kinds stand in the way once for each person, until that person closes them. */
    public const array LOUD = ['no', 'banner', 'dialog'];

    /** Tags with a translation. Any other word is shown as it was written. */
    public const array TAGS = ['important', 'action', 'security', 'update', 'rules', 'billing', 'event'];

    /** Where guests may read along: only what is meant for everybody. A note for some servers, nodes or administrators is not. */
    public const array PUBLIC = ['everywhere', 'list', 'signin'];

    private const array OWN = ['texts', 'link', 'targets', 'tags'];

    protected $table = 'newsx_notes';

    protected $guarded = [];

    protected $attributes = ['published' => false, 'targets' => '[]', 'signin' => false, 'status' => false, 'closable' => true, 'pinned' => false, 'ahead' => 0, 'repeat' => 'none', 'zone' => 'UTC', 'auto' => false, 'mail' => false, 'blind' => false,
        'loud' => 'no', 'tags' => '[]', 'checks' => '[]', 'mail_people' => false];

    protected $casts = [
        'published' => 'boolean', 'targets' => 'array', 'texts' => 'array', 'signin' => 'boolean', 'status' => 'boolean', 'closable' => 'boolean',
        'pinned' => 'boolean', 'starts_at' => Moment::class, 'ends_at' => Moment::class, 'ahead' => 'integer', 'repeat_until' => Moment::class,
        'solved_at' => Moment::class, 'changed_at' => Moment::class, 'auto' => 'boolean', 'blind' => 'boolean', 'mail' => 'boolean', 'mailed_at' => Moment::class, 'author_id' => 'integer',
        'tags' => 'array', 'checks' => 'array', 'mail_people' => 'boolean', 'people_rung_at' => Moment::class, 'people_rung_back_at' => Moment::class, 'guests_at' => Moment::class, 'own' => 'array', 'rung_at' => Moment::class, 'rung_back_at' => Moment::class,
    ];

    /**
     * What was written to chosen people lies in "own". News 1.0, which may be back after a way back, shows every administrator the other columns
     * and does not know this one. Whoever holds a note in the hand never sees the difference.
     */
    protected static function booted(): void
    {
        self::saving(function (Note $note): void {
            if (! $note->isForPeople() && $note->getOriginal('place') !== 'people') {
                return;
            }
            $note->own = $note->isForPeople() ? $note->only(self::OWN) : null;
            // Written again in any case: what stands in the table is not what the note says.
            $note->original = array_diff_key($note->original, array_flip(self::OWN));
            $note->isForPeople() && $note->fill(['texts' => [$note->main => ['title' => '…', 'text' => '']], 'link' => null, 'targets' => [], 'tags' => []]);
        });
        self::saved(fn (Note $note) => $note->unfold());
        self::retrieved(fn (Note $note) => $note->unfold());
        self::deleted(function (Note $note): void {
            foreach (['newsx_to', 'newsx_guest_letters'] as $table) {
                DB::table($table)->where('note_id', $note->id)->delete();
            }
        });
    }

    private function unfold(): void
    {
        if ($this->isForPeople() && is_array($this->own)) {
            $this->fill(array_intersect_key($this->own, array_flip(self::OWN)));
        }
    }

    public function isPublic(): bool
    {
        return in_array($this->place, self::PUBLIC, true);
    }

    public function isForPeople(): bool
    {
        return $this->place === 'people';
    }

    public function wantsMail(): bool
    {
        return $this->mail || $this->mail_people;
    }

    /** @param Builder<Note> $query everything except what was written to other people */
    public function scopeFor(Builder $query, int $user): void
    {
        $query->where(fn (Builder $some) => $some->where('place', '!=', 'people')->orWhereIn('id', DB::table('newsx_to')->select('note_id')->where('user_id', $user)));
    }

    /** @return list<string> */
    public function labels(string $language): array
    {
        return array_map(fn (string $tag): string => in_array($tag, self::TAGS, true) ? Words::say('ui', "tag.$tag", $language) : $tag, $this->tags ?? []);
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
