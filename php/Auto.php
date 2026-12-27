<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use News\Models\Note;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Node;

/** A node that does not answer for some minutes gets its note by itself, and the note ends when the node is back. */
final class Auto
{
    /**
     * @param  Collection<int, Node>  $nodes
     * @param  list<int>  $work
     * @param  array<string, mixed>  $options
     */
    public function run(Collection $nodes, array $work, array $options, CarbonImmutable $now): void
    {
        $states = DB::table('newsx_nodes')->get()->keyBy('node_id');
        $open = Note::query()->where('auto', true)->where('kind', 'trouble')
            ->where(fn ($query) => $query->whereNull('solved_at')->orWhere(fn ($draft) => $draft->where('published', false)->whereNull('author_id')))->get();
        foreach ($open as $note) {
            // The panel sees again: what was only a guess goes, and what is still away gets a note of its own below. A guess somebody wrote on is a note like others.
            $away = array_filter($note->targets, fn (int $id): bool => isset($states[$id]) && $nodes->has($id) && ! $states[$id]->answers);
            if ($note->blind && ! $note->published && ! self::isBlind(count($away), count($note->targets))) {
                $note->delete();
                Desk::changed();

                continue;
            }
            // A node that was deleted does not keep the note open.
            $gone = array_filter($note->targets, fn (int $id): bool => isset($states[$id]) && $nodes->has($id) && ! Measure::isBack($states[$id]));
            if ($gone === [] && ! $note->published && $note->author_id === null) {
                // Nobody used this draft, and there is nothing left to say.
                Activity::event('admin:news.auto-end')->property('title', $note->words('en')['title'])->log();
                $note->delete();
                Desk::changed();
            } elseif ($gone === []) {
                Desk::add($note, 'solved', self::texts('back', $note->targets, $nodes, $states));
                Activity::event('admin:news.auto-end')->property('title', $note->words('en')['title'])->log();
            }
        }
        // Whoever has an open note, from us or from a writer, needs no second one.
        $told = Note::query()->where('kind', 'trouble')->where('place', 'nodes')->whereNull('solved_at')
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now->utc()))->get()->flatMap(fn (Note $note): array => $note->targets)->all();
        $new = $nodes->filter(fn (Node $node): bool => isset($states[$node->id]) && ! $states[$node->id]->answers && ! $node->maintenance_mode
            && CarbonImmutable::parse($states[$node->id]->since, 'UTC')->addMinutes($options['after']) <= $now->addSeconds(30)
            && ! in_array($node->id, $told, true) && ! in_array($node->id, $work, true))->keys()->all();
        if ($new === []) {
            return;
        }
        $blind = self::allAtOnce($nodes, $states, $work, $new);
        if ($blind && ($guess = Note::query()->where('blind', true)->whereNull('solved_at')->first()) !== null) {
            $guess->update(['targets' => [...$guess->targets, ...$new]]);
            Desk::changed();

            return;
        }
        $texts = $blind ? self::blind('text_blind') : self::texts('text', $new, $nodes, $states);
        $words = [];
        foreach ($blind ? self::blind('title_blind') : self::texts('title', $new, $nodes, $states) as $language => $title) {
            $words[$language] = ['title' => mb_substr($title, 0, 120), 'text' => $texts[$language]];
        }
        $note = Note::query()->create([
            // Nobody is told that everything is down when it may be our own network.
            'published' => $options['auto'] === 'publish' && ! $blind, 'blind' => $blind, 'kind' => 'trouble', 'place' => 'nodes', 'targets' => $new, 'main' => Words::known(config()->string('app.locale', 'en')),
            'texts' => $words,
            'auto' => true, 'changed_at' => $now,
        ]);
        Desk::changed();
        Activity::event('admin:news.auto')->property('title', $note->words('en')['title'])->log();
    }

    /**
     * Did nearly every node that answered until then stop at about the same time? One that was away long before says nothing about it.
     *
     * @param  Collection<int, Node>  $nodes
     * @param  Collection<int, object>  $states
     * @param  list<int>  $work
     * @param  list<int>  $new
     */
    private static function allAtOnce(Collection $nodes, Collection $states, array $work, array $new): bool
    {
        $start = CarbonImmutable::parse(min(array_map(fn (int $id): string => (string) $states[$id]->since, $new)), 'UTC')->subMinutes(2);
        $asked = $nodes->filter(fn (Node $node): bool => isset($states[$node->id]) && ! $node->maintenance_mode && ! in_array($node->id, $work, true)
            && ($states[$node->id]->answers || CarbonImmutable::parse($states[$node->id]->since, 'UTC') >= $start));

        return self::isBlind($asked->filter(fn (Node $node): bool => ! $states[$node->id]->answers)->count(), $asked->count());
    }

    /** Then it is more likely the panel that has no network. One node alone cannot tell. */
    public static function isBlind(int $away, int $asked): bool
    {
        return $away >= 2 && $away >= 0.8 * $asked;
    }

    /** @return array<string, string> */
    private static function blind(string $key): array
    {
        return array_combine(Words::LANGUAGES, array_map(fn (string $language): string => Words::say('auto', $key, $language), Words::LANGUAGES));
    }

    /**
     * In every language, with the names the owner chose. A node without such a name is "a node": never its own name, never its address.
     *
     * @param  list<int>  $ids
     * @param  Collection<int, Node>  $nodes
     * @param  Collection<int, object>  $states
     * @return array<string, string>
     */
    private static function texts(string $key, array $ids, Collection $nodes, Collection $states): array
    {
        $names = array_values(array_filter(array_map(fn (int $id): string => trim((string) ($states[$id]->name ?? '')), $ids)));
        $all = count($names) === count($ids) && $names !== [];
        $texts = [];
        foreach (Words::LANGUAGES as $language) {
            $texts[$language] = $all
                ? Words::say('auto', $key, $language, ['names' => implode($language === 'ar' ? '، ' : ($language === 'zh-Hans' ? '、' : ', '), $names)])
                : Words::say('auto', "{$key}_unnamed", $language);
        }

        return $texts;
    }
}
