<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use News\Models\Note;
use News\Models\Update;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Writing notes: who may, what fits, and what follows from it. */
final class Desk
{
    public static function mayWrite(User $user): bool
    {
        return $user->root_admin || DB::table('newsx_people')->where('user_id', $user->id)->where('writer', true)->exists();
    }

    /**
     * Null: everything. Else what a writer who is no administrator may write to besides everybody: the servers this person can open,
     * and the nodes and eggs of those. The note for administrators is none of a writer's business.
     *
     * @return array{nodes: list<int>, eggs: list<int>, servers: list<int>}|null
     */
    public static function reach(User $user): ?array
    {
        if ($user->root_admin) {
            return null;
        }
        $servers = DB::table('servers')->where(fn ($query) => $query->where('owner_id', $user->id)->orWhereIn('id', DB::table('subusers')->select('server_id')->where('user_id', $user->id)))
            ->get(['id', 'node_id', 'egg_id']);
        $ids = fn (string $key): array => $servers->pluck($key)->map(intval(...))->unique()->values()->all();

        return ['nodes' => $ids('node_id'), 'eggs' => $ids('egg_id'), 'servers' => $ids('id')];
    }

    /**
     * @param  array{nodes: list<int>, eggs: list<int>, servers: list<int>}|null  $reach
     * @param  list<int>  $targets
     */
    public static function inReach(?array $reach, string $place, array $targets): bool
    {
        return $reach === null || in_array($place, Note::PUBLIC, true) || (isset($reach[$place]) && array_diff($targets, $reach[$place]) === []);
    }

    /** Everything that was put aside for reading is read anew. */
    public static function changed(): void
    {
        Cache::forever('newsx:version', bin2hex(random_bytes(6)));
    }

    /**
     * @template T of array
     *
     * @param  Closure(): T  $make
     * @return T
     */
    public static function remember(string $name, int $seconds, Closure $make): array
    {
        $version = Cache::get('newsx:version', '0');

        return Cache::remember("newsx:$version:$name", $seconds, $make);
    }

    /** @param array<string, mixed> $input */
    public static function save(Note $note, array $input, User $author): Note
    {
        $clean = self::check($input, $note, self::reach($author));
        $was = $note->published;
        $note->fill($clean);
        $note->author_id ??= $author->id;
        $note->blind = false;
        if ($note->published && ! $was) {
            $note->changed_at = CarbonImmutable::now();
        }
        $note->save();
        self::changed();

        return $note;
    }

    /** @param array<string, mixed> $input */
    public static function update(Note $note, array $input): Update
    {
        $clean = Validator::make($input, [
            'state' => ['required', Rule::in(Update::STATES)],
            'texts' => ['present', 'array:'.implode(',', Words::LANGUAGES)],
            'texts.*' => ['nullable', 'string', 'max:5000'],
        ])->validate();

        return self::add($note, $clean['state'], array_filter(array_map(fn (?string $text): string => trim((string) $text), $clean['texts'])));
    }

    /** @param array<string, string> $texts */
    public static function add(Note $note, string $state, array $texts): Update
    {
        $now = CarbonImmutable::now();
        $update = DB::transaction(function () use ($note, $state, $texts, $now): Update {
            $update = Update::query()->create(['note_id' => $note->id, 'state' => $state, 'texts' => $texts, 'created_at' => $now]);
            $note->changed_at = $now;
            $note->blind = false;
            if ($state === 'solved') {
                $note->solved_at = $now;
                // The good end stays in sight for an hour. A trouble that was over anyway does not come back for it.
                $note->ends_at = $note->ends_at === null || $note->ends_at > $now ? $now->addHour() : $note->ends_at;
            } elseif ($note->solved_at !== null) {
                $note->solved_at = null;
                $note->ends_at = null;
            }
            $note->save();

            return $update;
        });
        self::changed();

        return $update;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array{nodes: list<int>, eggs: list<int>, servers: list<int>}|null  $reach
     * @return array<string, mixed>
     */
    private static function check(array $input, Note $note, ?array $reach): array
    {
        $clean = Validator::make($input, [
            'published' => ['required', 'boolean'],
            'kind' => ['required', Rule::in(Note::KINDS)],
            'place' => ['required', Rule::in(Note::PLACES)],
            'targets' => ['present', 'array', 'max:500'],
            'targets.*' => ['integer', 'distinct'],
            'main' => ['required', Rule::in(Words::LANGUAGES)],
            'texts' => ['required', 'array:'.implode(',', Words::LANGUAGES)],
            'texts.*' => ['array:title,text,link_text'],
            'texts.*.title' => ['nullable', 'string', 'max:120'],
            'texts.*.text' => ['nullable', 'string', 'max:5000'],
            'texts.*.link_text' => ['nullable', 'string', 'max:60'],
            'link' => ['nullable', 'string', 'max:500', 'regex:/^https?:\/\/[^\s<>"]+$/i', 'url:http,https'],
            'signin' => ['required', 'boolean'],
            'status' => ['required', 'boolean'],
            'closable' => ['required', 'boolean'],
            'pinned' => ['required', 'boolean'],
            'mail' => ['required', 'boolean'],
            'starts_at' => ['nullable', 'date', 'after:2000-01-01', 'before:2100-01-01'],
            'ends_at' => ['nullable', 'date', 'after:2000-01-01', 'before:2100-01-01'],
            'ahead' => ['required', 'integer', 'between:0,720'],
            'repeat' => ['required', Rule::in(Times::REPEATS)],
            'repeat_until' => ['nullable', 'date', 'before:2100-01-01'],
            'zone' => ['required', 'string', Rule::in(timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC))],
        ])->validate();

        $wrong = [];
        $texts = [];
        foreach ($clean['texts'] as $language => $words) {
            $words = array_map(fn (?string $text): string => trim((string) $text), $words);
            foreach (['title', 'link_text'] as $key) {
                // One line: it becomes the subject of a letter and a title in the feed.
                $words[$key] = trim((string) preg_replace('/[\s\p{Cc}\x{2028}\x{2029}]+/u', ' ', $words[$key] ?? ''));
            }
            if (($words['title'] ?? '') !== '') {
                $texts[$language] = array_filter(['title' => $words['title'], 'text' => $words['text'] ?? '', 'link_text' => $words['link_text'] ?? ''], fn (string $text, string $key): bool => $key !== 'link_text' || $text !== '', ARRAY_FILTER_USE_BOTH);
            } elseif (($words['text'] ?? '') !== '') {
                $wrong["texts.$language.title"] = 'required';
            }
        }
        if (! isset($texts[$clean['main']])) {
            $wrong["texts.{$clean['main']}.title"] = 'required';
        }
        foreach (['starts_at', 'ends_at', 'repeat_until'] as $key) {
            $clean[$key] = isset($clean[$key]) ? CarbonImmutable::parse($clean[$key]) : null;
        }
        if ($clean['kind'] === 'work') {
            foreach (['starts_at', 'ends_at'] as $key) {
                if ($clean[$key] === null) {
                    $wrong[$key] = 'required';
                }
            }
        } else {
            [$clean['ahead'], $clean['repeat']] = [0, 'none'];
        }
        if ($clean['repeat'] === 'none') {
            $clean['repeat_until'] = null;
        }
        if ($clean['starts_at'] !== null && $clean['ends_at'] !== null) {
            $length = $clean['starts_at']->diffInMinutes($clean['ends_at']);
            $longest = ['none' => INF, 'daily' => 1440, 'weekly' => 10080, 'monthly' => 40320][$clean['repeat']];
            if ($length <= 0 || $length > $longest) {
                $wrong['ends_at'] = 'after';
            }
        }
        if (($clean['repeat_until'] ?? null) !== null && $clean['starts_at'] !== null && $clean['repeat_until'] < $clean['starts_at']) {
            $wrong['repeat_until'] = 'after';
        }

        $clean['targets'] = array_values(array_unique(array_map(intval(...), $clean['targets'])));
        $model = ['nodes' => Node::class, 'eggs' => Egg::class, 'servers' => Server::class][$clean['place']] ?? null;
        if ($model === null) {
            $clean['targets'] = [];
        } elseif ($clean['targets'] === [] || $model::query()->whereKey($clean['targets'])->count() !== count($clean['targets'])) {
            $wrong['targets'] = 'required';
        }
        if (! self::inReach($reach, $clean['place'], $clean['targets'])) {
            $wrong[$clean['place'] === 'admins' ? 'place' : 'targets'] = 'unfit';
        }
        if ($wrong !== []) {
            throw ValidationException::withMessages($wrong);
        }

        // What is not for everybody never reaches guests, whatever was sent. The public pages look at it again.
        if (! in_array($clean['place'], Note::PUBLIC, true)) {
            [$clean['signin'], $clean['status']] = [false, false];
        }
        if ($clean['place'] === 'signin') {
            [$clean['signin'], $clean['mail']] = [true, false];
        }
        if ($note->mailed_at !== null) {
            $clean['mail'] = $note->mail;
        }
        $clean['texts'] = $texts;

        return $clean;
    }
}
