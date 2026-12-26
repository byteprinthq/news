<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use News\Models\Note;
use Pterodactyl\Models\Node;

/** Once a minute: does each node answer? What is kept is one small row for each node and day. */
final class Measure
{
    public const int DAYS = 90;

    /** So many answers in a row and a node counts as back. */
    private const int BACK = 2;

    public function run(?CarbonImmutable $now = null, ?float $until = null): void
    {
        // The queue and a check by hand at the same time are one check.
        Cache::lock('newsx:measure', 300)->get(fn () => $this->measure($now, $until ?? INF));
    }

    private function measure(?CarbonImmutable $now, float $until): void
    {
        $options = Options::all();
        if (! $options['page'] && $options['auto'] === 'off') {
            return;
        }
        $now ??= CarbonImmutable::now();
        $minute = intdiv($now->getTimestamp(), 60);
        $nodes = Node::query()->orderBy('id')->get()->keyBy('id');
        $known = DB::table('newsx_nodes')->get()->keyBy('node_id');
        // Asked twice in one minute counts once.
        $nodes = $nodes->filter(fn (Node $node): bool => (int) ($known[$node->id]->minute ?? 0) < $minute);
        if ($nodes->isEmpty()) {
            return;
        }
        // Longest not asked first: what one run has no time for, the next begins with.
        $nodes = $nodes->sortBy(fn (Node $node): int => (int) ($known[$node->id]->minute ?? 0));
        $answers = $this->ask($nodes, $until);
        $nodes = $nodes->intersectByKeys($answers);
        $work = self::underWork($now);
        $day = $now->setTimezone(config()->string('app.timezone', 'UTC'))->toDateString();
        foreach ($nodes as $id => $node) {
            $before = $known[$id] ?? null;
            $answer = $answers[$id];
            // "row" counts the same answers in a row, up to where it no longer matters.
            $same = $before !== null && $before->answers !== null && (bool) $before->answers === $answer;
            $state = ['answers' => $answer, 'minute' => $minute, 'row' => $same ? min(1000, $before->row + 1) : 1, 'since' => $same ? $before->since : $now->utc()];
            // A node that was deleted while we asked gets no row again, and each minute is counted once whoever comes first.
            DB::table('newsx_nodes')->insertOrIgnoreUsing(['node_id'], DB::table('nodes')->select('id')->where('id', $id));
            if (DB::table('newsx_nodes')->where('node_id', $id)->where('minute', '<', $minute)->whereIn('node_id', DB::table('nodes')->select('id'))->update($state) !== 1) {
                $nodes->forget($id);

                continue;
            }
            $column = $answer ? 'good' : (in_array($id, $work, true) || $node->maintenance_mode ? 'work' : 'bad');
            DB::table('newsx_days')->insertOrIgnoreUsing(['node_id', 'day'], DB::table('nodes')->selectRaw('id, ?', [$day])->where('id', $id));
            DB::table('newsx_days')->where('node_id', $id)->where('day', $day)->increment($column);
        }
        if ($options['auto'] !== 'off') {
            (new Auto)->run($nodes, $work, $options, $now);
        }
    }

    /** Of every day before the 90 nothing is kept, and nothing of nodes that are gone. */
    public static function tidy(): void
    {
        DB::table('newsx_days')->where('day', '<', CarbonImmutable::now()->subDays(self::DAYS + 1)->toDateString())->delete();
        foreach (['newsx_days', 'newsx_nodes'] as $table) {
            DB::table($table)->whereNotIn('node_id', Node::query()->select('id'))->delete();
        }
    }

    /** @return list<int> nodes with planned work going on */
    public static function underWork(CarbonImmutable $now): array
    {
        return Note::query()->where('published', true)->where('kind', 'work')->where('place', 'nodes')->get()
            ->filter(fn (Note $note): bool => $note->isRunning($now))->flatMap(fn (Note $note): array => $note->targets)->unique()->values()->all();
    }

    public static function isBack(object $node): bool
    {
        return (bool) $node->answers && $node->row >= self::BACK;
    }

    /**
     * A node that refuses the key (401, 403) or does not know the address (404) is none the panel can work with, so only a real answer counts.
     * All at the same time, five seconds at most. The certificate is always checked, because the key of the node goes along.
     *
     * @param  Collection<int, Node>  $nodes
     * @return array<int, bool>
     */
    private function ask(Collection $nodes, float $until): array
    {
        $found = [];
        foreach ($nodes->chunk(25) as $some) {
            if (microtime(true) > $until) {
                break;
            }
            $said = Http::pool(fn (Pool $pool): array => $some->map(fn (Node $node) => $pool->as((string) $node->id)
                ->withToken($node->getDecryptedKey())->acceptJson()->timeout(5)->connectTimeout(3)
                ->withOptions(['verify' => true, 'allow_redirects' => false])->get($node->getConnectionAddress().'/api/system'))->all());
            foreach ($some as $node) {
                $one = $said[(string) $node->id] ?? null;
                $found[$node->id] = $one instanceof Response && $one->successful();
            }
        }

        return $found;
    }
}
