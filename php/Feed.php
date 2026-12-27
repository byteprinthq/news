<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use News\Models\Note;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Who sees what. One person at a time; the notes themselves are asked for once for everybody. */
final class Feed
{
    /** @var Collection<int, object{id: int, uuidShort: string, node_id: int, egg_id: int}>|null */
    private ?Collection $servers = null;

    /** @var Collection<string, object{id: int, uuidShort: string, node_id: int, egg_id: int}>|null */
    private ?Collection $named = null;

    /** @var array<string, bool> */
    private array $open = [];

    public function __construct(private readonly User $user, private readonly string $language) {}

    /** @return Collection<int, Note> published notes that are not over, with their updates */
    public static function live(): Collection
    {
        $rows = Desk::remember('live', 30, function (): array {
            $notes = Note::query()->where('published', true)->where('place', '!=', 'people')
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', CarbonImmutable::now()->utc())->orWhere('repeat', '!=', 'none'))
                ->orderByDesc('changed_at')->limit(200)->get();
            $notes->load('updates');

            return $notes->map(fn (Note $note): array => ['note' => $note->getAttributes(), 'updates' => $note->updates->map(fn ($one): array => $one->getAttributes())->all()])->all();
        });

        return collect($rows)->map(function (array $row): Note {
            $note = (new Note)->newFromBuilder($row['note']);

            return $note->setRelation('updates', Models\Update::hydrate($row['updates']));
        })->values();
    }

    /** @return array{notes: list<array<string, mixed>>, unread: int} what is there now, the most important first */
    public function now(?string $server = null): array
    {
        // What is written to single people is asked for by the person, and never put aside with what is for everybody.
        $mine = Note::query()->with('updates')->where('published', true)->whereIn('id', DB::table('newsx_to')->select('note_id')->where('user_id', $this->user->id))->where('place', 'people')
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', CarbonImmutable::now()->utc())->orWhere('repeat', '!=', 'none'))->orderByDesc('changed_at')->limit(50)->get();
        $notes = self::live()->concat($mine)->filter(fn (Note $note): bool => $note->state() === 'live');
        $extra = $server === null ? null : $this->server($server);
        $seen = $this->seen($notes->pluck('id')->all());
        $shown = [];
        foreach ($notes as $note) {
            $servers = $this->reach($note);
            // An administrator who only looks at the server of somebody else is not stopped by what is written to its owner.
            $own = $servers !== null;
            if ($extra !== null && ! in_array($extra->uuidShort, $servers ?? [], true) && self::targets($note, $extra)) {
                $servers = [...($servers ?? []), $extra->uuidShort];
            }
            if ($servers === null) {
                continue;
            }
            // The note stays, and can be read on the page News: only its place at a server goes.
            $servers = array_values(array_filter($servers, fn (string $short): bool => $this->open($short, $extra)));
            $one = $this->show($note, $seen[$note->id] ?? null) + ['servers' => $servers, 'loud' => $own && ($seen[$note->id]->heard_at ?? null) === null ? $note->loud : 'no'];
            if ($one['closed'] === false) {
                $shown[] = $one;
            }
        }
        $order = ['trouble' => 0, 'work' => 1, 'info' => 2, 'good' => 2];
        usort($shown, fn (array $a, array $b): int => [! $a['pinned'], $a['solved'], $order[$a['kind']]] <=> [! $b['pinned'], $b['solved'], $order[$b['kind']]] ?: strcmp($b['at'], $a['at']));

        return ['notes' => $shown, 'unread' => $this->unread()];
    }

    /** @return array{notes: list<array<string, mixed>>, more: bool} everything that was, the newest first */
    public function all(int $page, int $size = 20): array
    {
        $found = [];
        $skip = ($page - 1) * $size;
        foreach (Note::query()->with('updates')->where('published', true)->for($this->user->id)->orderByDesc('changed_at')->orderByDesc('id')->lazy(100) as $note) {
            if ($note->state() === 'planned' || $this->reach($note) === null) {
                continue;
            }
            if ($skip-- > 0) {
                continue;
            }
            $found[] = $note;
            if (count($found) > $size) {
                break;
            }
        }
        $seen = $this->seen(array_column($found, 'id'));

        return ['notes' => array_map(fn (Note $note): array => $this->show($note, $seen[$note->id] ?? null), array_slice($found, 0, $size)), 'more' => count($found) > $size];
    }

    /** @param list<int> $ids everything that is there, when none are named */
    public function markSeen(array $ids = [], bool $close = false, bool $heard = false): void
    {
        $now = CarbonImmutable::now()->utc();
        $rows = [];
        foreach (Note::query()->where('published', true)->for($this->user->id)->when($ids !== [], fn ($query) => $query->whereKey($ids), fn ($query) => $query->where('changed_at', '>', $now->subDays(60)))->limit(500)->get() as $note) {
            if ($ids === [] ? $note->state() === 'planned' || $this->reach($note) === null : ! $this->canSee($note)) {
                continue;
            }
            $rows[] = ['user_id' => $this->user->id, 'note_id' => $note->id, 'turn' => $this->key($note), 'seen_at' => $now, 'closed_at' => $close && $note->closable ? $now : null, 'heard_at' => $heard ? $now : null];
        }
        DB::table('newsx_seen')->upsert($rows, ['user_id', 'note_id'], [...($close ? ['turn', 'seen_at', 'closed_at'] : ['seen_at']), ...($heard ? ['heard_at'] : [])]);
    }

    public function canSee(Note $note): bool
    {
        return $note->published && $note->state() !== 'planned' && ($this->reach($note) !== null || ($this->user->root_admin && in_array($note->place, ['nodes', 'eggs', 'servers'], true)));
    }

    private function unread(): int
    {
        $since = max(CarbonImmutable::now()->subDays(60), CarbonImmutable::parse($this->user->created_at));
        $notes = Note::query()->where('published', true)->for($this->user->id)
            ->where(fn ($query) => $query->where('changed_at', '>', $since->utc())->orWhere('repeat', '!=', 'none'))->limit(200)->get();
        $seen = $this->seen($notes->pluck('id')->all());

        return $notes->filter(fn (Note $note): bool => $note->state() !== 'planned' && $this->reach($note) !== null && $this->isUnread($note, $seen[$note->id] ?? null))->count();
    }

    private function isUnread(Note $note, ?object $seen): bool
    {
        $at = $this->at($note);

        return $at > CarbonImmutable::parse($this->user->created_at) && ($seen === null || $at > CarbonImmutable::parse($seen->seen_at, 'UTC'));
    }

    /** When there was something new to read: a note, an update, or the next round of repeated work. */
    private function at(Note $note): CarbonImmutable
    {
        $changed = $note->changed_at ?? $note->created_at;
        $from = $note->visibleFrom($note->turn());

        return CarbonImmutable::parse($from !== null && $from > $changed && $from <= CarbonImmutable::now() ? $from : $changed);
    }

    private function key(Note $note): int
    {
        return $note->repeat === 'none' ? 0 : ($note->turn()['start'] ?? null)?->getTimestamp() ?? 0;
    }

    /**
     * Null: this note is not for this person. Else the servers it is about; an empty list means it is not about servers.
     *
     * @return list<string>|null
     */
    private function reach(Note $note): ?array
    {
        return match ($note->place) {
            'everywhere', 'list' => [],
            'admins' => $this->user->root_admin ? [] : null,
            'people' => in_array((int) $this->user->id, $note->targets, true) ? [] : null,
            'nodes', 'eggs', 'servers' => $this->reached($note),
            // A place this version does not know is for nobody.
            default => null,
        };
    }

    /** @return list<string>|null */
    private function reached(Note $note): ?array
    {
        return $this->servers()->filter(fn (object $server): bool => self::targets($note, $server))->pluck('uuidShort')->values()->all() ?: null;
    }

    private static function targets(Note $note, object $server): bool
    {
        return match ($note->place) {
            'nodes' => in_array((int) $server->node_id, $note->targets, true),
            'eggs' => in_array((int) $server->egg_id, $note->targets, true),
            'servers' => in_array((int) $server->id, $note->targets, true),
            default => false,
        };
    }

    /** @return Collection<int, object{id: int, uuidShort: string, node_id: int, egg_id: int}> */
    private function servers(): Collection
    {
        return $this->servers ??= DB::table('servers')->select(['id', 'uuidShort', 'node_id', 'egg_id'])
            ->where(fn ($query) => $query->where('owner_id', $this->user->id)->orWhereIn('id', DB::table('subusers')->select('server_id')->where('user_id', $this->user->id)))
            ->limit(5000)->get();
    }

    /** Whether the extension Plans leaves News open on this server. */
    private function open(string $short, ?object $extra): bool
    {
        $this->named ??= $this->servers()->keyBy('uuidShort');

        return $this->open[$short] ??= ($row = $extra?->uuidShort === $short ? $extra : $this->named->get($short)) === null
            || Allowed::open((new Server)->forceFill(['id' => $row->id, 'egg_id' => $row->egg_id]));
    }

    /** The server on the screen, which an administrator may look at without owning it. */
    private function server(string $short): ?object
    {
        return $this->user->root_admin
            ? Server::query()->toBase()->select(['id', 'uuidShort', 'node_id', 'egg_id'])->where('uuidShort', $short)->first()
            : $this->servers()->firstWhere('uuidShort', $short);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, object{turn: int, seen_at: string, closed_at: string|null}>
     */
    private function seen(array $ids): array
    {
        return $ids === [] ? [] : DB::table('newsx_seen')->where('user_id', $this->user->id)->whereIn('note_id', $ids)->get()->keyBy('note_id')->all();
    }

    /** @return array<string, mixed> */
    private function show(Note $note, ?object $seen): array
    {
        $closed = $note->closable && $seen !== null && $seen->closed_at !== null && (int) $seen->turn === $this->key($note);

        return self::card($note, $this->language) + ['unread' => $this->isUnread($note, $seen), 'closed' => $closed, 'at' => $this->at($note)->toAtomString()];
    }

    /** @return array<string, mixed> what everybody who sees the note may know */
    public static function card(Note $note, string $language): array
    {
        $turn = $note->turn();

        return $note->words($language) + [
            'id' => $note->id, 'kind' => $note->kind, 'link' => $note->link, 'closable' => $note->closable, 'pinned' => $note->pinned, 'place' => $note->place, 'tags' => $note->labels($language),
            // Only work has a time people should know. For the others it says when the note is shown.
            'start' => $note->kind === 'work' ? ($turn['start'] ?? $note->starts_at)?->toAtomString() : null,
            'end' => $note->kind === 'work' ? ($turn['end'] ?? $note->ends_at)?->toAtomString() : null,
            'repeat' => $note->repeat, 'running' => $note->kind === 'work' && $note->isRunning(), 'over' => $turn === null, 'solved' => $note->solved_at !== null,
            'updates' => $note->updates->map(fn (Models\Update $one): array => $one->show($language, $note->main))->values()->all(),
        ];
    }
}
