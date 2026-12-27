<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use News\Models\Note;
use Pterodactyl\Models\Node;

/** What guests may know, and nothing else: names and groups the owner chose, whether they answer, and the notes for everybody that are marked for the status page. */
final class StatusPage
{
    /** Nobody measured for so many minutes: then we do not know how it is now. */
    private const int STALE = 5;

    /** @return array<string, mixed> */
    public static function data(string $language): array
    {
        return Desk::remember("status:$language", 30, fn (): array => self::make($language));
    }

    /** @return array<string, mixed> */
    private static function make(string $language): array
    {
        $now = CarbonImmutable::now();
        $notes = Note::query()->with('updates')->where('published', true)->where('status', true)->whereIn('place', Note::PUBLIC)
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now->utc()->subDays(14))->orWhere('repeat', '!=', 'none'))
            ->orderByDesc('changed_at')->limit(100)->get();
        $live = $notes->filter(fn (Note $note): bool => $note->state($now) === 'live');
        $troubled = $live->filter(fn (Note $note): bool => $note->kind === 'trouble' && $note->solved_at === null);

        $nodes = DB::table('newsx_nodes')->join('nodes', 'nodes.id', '=', 'newsx_nodes.node_id')->where('shown', true)->where('newsx_nodes.name', '!=', '')
            ->orderBy('sort')->orderBy('node_id')->get(['newsx_nodes.*', 'nodes.maintenance_mode']);
        $checks = Checks::rows()->filter(fn (object $row): bool => (bool) $row->shown)->values();
        $things = [
            ...self::things('newsx_days', 'node_id', $nodes, Measure::underWork($now), $now),
            ...self::things('newsx_check_days', 'check_id', $checks, Look::underWork($checks, $now), $now),
        ];
        usort($things, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
        $names = $checks->pluck('name', 'id')->all();

        $states = array_column($things, 'state');
        $overall = match (true) {
            in_array('away', $states, true) || $troubled->isNotEmpty() => 'trouble',
            in_array('work', $states, true) || $live->contains(fn (Note $note): bool => $note->kind === 'work' && $note->isRunning($now)) => 'work',
            $things !== [] && ! in_array('good', $states, true) => 'unknown',
            default => 'good',
        };
        $card = fn (Note $note): array => array_diff_key(Feed::card($note, $language), ['closable' => 0, 'pinned' => 0, 'place' => 0, 'repeat' => 0]) + [
            'at' => ($note->changed_at ?? $note->created_at)->toAtomString(), 'began' => ($note->starts_at ?? $note->created_at)->toAtomString(),
            'about' => array_values(array_intersect_key($names, array_flip($note->checks ?? []))),
        ];
        $is = fn (string $kind) => fn (Note $note): bool => $note->kind === $kind;

        return [
            'state' => $overall, 'measured' => $now->toAtomString(), 'things' => $things,
            'troubles' => $notes->filter($is('trouble'))->filter(fn (Note $note): bool => $note->state($now) !== 'planned')->sortByDesc(fn (Note $note): array => [$note->solved_at === null && $note->state($now) === 'live', $note->changed_at])->map($card)->values()->all(),
            'work' => $live->filter($is('work'))->sortBy(fn (Note $note) => $note->turn($now)['start'] ?? null)->map($card)->values()->all(),
            'news' => $live->filter(fn (Note $note): bool => in_array($note->kind, ['info', 'good'], true))->sortByDesc('pinned')->map($card)->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  list<int>  $work
     * @return list<array<string, mixed>>
     */
    private static function things(string $table, string $key, Collection $rows, array $work, CarbonImmutable $now): array
    {
        $id = fn (object $row): int => (int) ($key === 'node_id' ? $row->node_id : $row->id);
        $today = $now->setTimezone(config()->string('app.timezone', 'UTC'))->startOfDay();
        $days = DB::table($table)->whereIn($key, $rows->map($id)->all())->where('day', '>', $today->subDays(Measure::DAYS)->toDateString())->get()->groupBy($key);

        return $rows->map(function (object $row) use ($id, $work, $days, $today, $now): array {
            $kept = ($days[$id($row)] ?? collect())->keyBy(fn (object $day): string => substr((string) $day->day, 0, 10));
            $bars = [];
            for ($n = Measure::DAYS - 1; $n >= 0; $n--) {
                $day = $today->subDays($n)->toDateString();
                $one = $kept[$day] ?? null;
                $bars[] = ['day' => $day, 'percent' => $one === null ? null : self::percent((int) $one->good, (int) $one->bad), 'missed' => (int) ($one->bad ?? 0), 'work' => (int) ($one->work ?? 0)];
            }
            $state = match (true) {
                in_array($id($row), $work, true) || (bool) $row->maintenance_mode => 'work',
                $row->answers === null || intdiv($now->getTimestamp(), 60) - $row->minute > self::STALE => 'unknown',
                ! $row->answers && $row->row > 1 => 'away',
                default => 'good',
            };

            return ['kind' => $row->kind ?? 'node', 'sort' => (int) $row->sort, 'group' => $row->part, 'name' => $row->name, 'state' => $state, 'percent' => self::percent((int) $kept->sum('good'), (int) $kept->sum('bad')), 'days' => $bars];
        })->values()->all();
    }

    /** What programs read: the nodes as they always were, and everything else beside them. @param array<string, mixed> $page @return array<string, mixed> */
    public static function plain(array $page): array
    {
        $is = fn (bool $node): array => array_values(array_filter($page['things'], fn (array $one): bool => ($one['kind'] === 'node') === $node));

        return ['state' => $page['state'], 'measured' => $page['measured'], 'nodes' => array_map(fn (array $one): array => array_diff_key($one, ['kind' => 0, 'sort' => 0]), $is(true)),
            'checks' => array_map(fn (array $one): array => array_diff_key($one, ['sort' => 0]), $is(false))] + array_diff_key($page, ['things' => 0]);
    }

    /** Rounded down: whoever missed a minute does not read 100 %. */
    public static function percent(int $good, int $bad): ?float
    {
        return $good + $bad === 0 ? null : floor($good / ($good + $bad) * 10000) / 100;
    }

    /** "10 Dec 2026, 22:00", the way each language writes it. */
    public static function time(string $at, string $language, bool $day = false): string
    {
        $moment = CarbonImmutable::parse($at)->setTimezone(config()->string('app.timezone', 'UTC'))->locale($language === 'zh-Hans' ? 'zh_CN' : $language);

        $date = ['zh-Hans' => 'YYYY年M月D日', 'de' => 'D. MMM YYYY'][$language] ?? 'D MMM YYYY';
        $between = ['zh-Hans' => ' ', 'ar' => '، '][$language] ?? ', ';

        return $moment->isoFormat($day ? $date : "$date$between".'HH:mm');
    }

    /** The end of something: only the hour when it is the same day. */
    public static function end(string $start, string $end, string $language): string
    {
        [$from, $to] = array_map(fn (string $at): CarbonImmutable => CarbonImmutable::parse($at)->setTimezone(config()->string('app.timezone', 'UTC')), [$start, $end]);

        return $from->isSameDay($to) ? $to->format('H:i') : self::time($end, $language);
    }

    public static function number(float $number, string $language): string
    {
        $text = rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');

        return in_array($language, ['de', 'fr', 'es', 'ru'], true) ? str_replace('.', ',', $text) : $text;
    }
}
