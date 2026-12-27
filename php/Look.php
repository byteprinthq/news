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
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Node;

/** Once a minute: does everything answer that the status page watches besides nodes? What is kept is one small row for each thing and day. */
final class Look
{
    /** Days before its end that a certificate is told of. Most are renewed by themselves a month before. */
    public const int SOON = 14;

    public static function waits(): bool
    {
        return Options::get('page') && DB::table('newsx_checks')->where('shown', true)->exists();
    }

    public function run(?CarbonImmutable $now = null, float $until = INF): void
    {
        Cache::lock('newsx:look', 120)->get(fn () => $this->look($now ?? CarbonImmutable::now(), $until));
    }

    private function look(CarbonImmutable $now, float $until): void
    {
        if (! Options::get('page')) {
            return;
        }
        $minute = intdiv($now->getTimestamp(), 60);
        // What one run has no time for, the next begins with. Asked twice in one minute counts once.
        $rows = Checks::rows()->filter(fn (object $row): bool => $row->shown && $row->minute < $minute && ! self::rests($row))->sortBy('minute')->keyBy('id');
        if ($rows->isEmpty()) {
            return;
        }
        $answers = self::answers($rows, $until);
        $work = self::underWork($rows, $now);
        $day = $now->setTimezone(config()->string('app.timezone', 'UTC'))->toDateString();
        foreach ($answers as $id => $answer) {
            $before = $rows[$id];
            $same = $before->answers !== null && (bool) $before->answers === $answer->good;
            $state = ['answers' => $answer->good, 'minute' => $minute, 'row' => $same ? min(1000, $before->row + 1) : 1, 'since' => $same ? $before->since : $now->utc(), 'reason' => $answer->reason]
                + ($answer->until === null ? [] : ['cert_ends' => $answer->until]);
            // Removed, or given another address, while it was asked: then this answer is about nothing.
            if (! $this->still($id, $before, $minute, $state)) {
                continue;
            }
            DB::table('newsx_check_days')->insertOrIgnore(['check_id' => $id, 'day' => $day]);
            DB::table('newsx_check_days')->where('check_id', $id)->where('day', $day)->increment($answer->good ? 'good' : (in_array($id, $work, true) || $before->maintenance_mode ? 'work' : 'bad'));
            if ($answer->until !== null) {
                self::certificate($before, $answer->until, $now);
            }
        }
    }

    /** @param array<string, mixed> $state */
    private function still(int $id, object $before, int $minute, array $state): bool
    {
        return DB::transaction(function () use ($id, $before, $minute, $state): bool {
            $row = DB::table('newsx_checks')->where('id', $id)->lockForUpdate()->first(['target', 'minute', 'server_id']);

            return $row !== null && $row->minute < $minute && $row->server_id === $before->server_id && json_decode((string) $row->target, true) == $before->target
                && DB::table('newsx_checks')->where('id', $id)->update($state) === 1;
        });
    }

    /** A server that is being installed, moved or is suspended is not measured. */
    public static function rests(object $row): bool
    {
        return $row->kind === 'server' && $row->server_status !== null;
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array<int, Answer>
     */
    public static function answers(Collection $rows, float $until = INF): array
    {
        $questions = $rows->map(fn (object $row): ?array => Checks::question($row));
        $found = self::running($rows->filter(fn (object $row): bool => $questions[$row->id] === null), $until);

        return $found + Asker::ask($questions->filter()->all(), $until);
    }

    /**
     * The nodes know whether their servers run. All at the same time; the certificate is always checked, because the key of the node goes along.
     *
     * @param  Collection<int, object>  $rows
     * @return array<int, Answer>
     */
    private static function running(Collection $rows, float $until): array
    {
        $found = [];
        $nodes = Node::query()->whereKey($rows->pluck('node_id')->unique())->get()->keyBy('id');
        foreach ($rows->chunk(25) as $some) {
            if (microtime(true) + 5 > $until) {
                break;
            }
            $said = Http::pool(fn (Pool $pool): array => $some->map(fn (object $row) => $pool->as((string) $row->id)
                ->withToken($nodes[$row->node_id]->getDecryptedKey())->acceptJson()->timeout(5)->connectTimeout(3)
                ->withOptions(['verify' => true, 'allow_redirects' => false])->get($nodes[$row->node_id]->getConnectionAddress()."/api/servers/$row->uuid"))->all());
            foreach ($some as $row) {
                $one = $said[(string) $row->id] ?? null;
                $state = $one instanceof Response && $one->successful() ? $one->json('state') : null;
                $found[$row->id] = new Answer($state === 'running', $state === 'running' ? null : ($state === null ? 'node' : 'off'));
            }
        }

        return $found;
    }

    /**
     * What has planned work going on: named in a note, or a game server whose servers, node or egg the note is for.
     *
     * @param  Collection<int, object>  $rows
     * @return list<int>
     */
    public static function underWork(Collection $rows, CarbonImmutable $now): array
    {
        $notes = Note::query()->where('published', true)->where('kind', 'work')->where(fn ($query) => $query->whereIn('place', ['nodes', 'eggs', 'servers'])->orWhereNotNull('checks'))->get()
            ->filter(fn (Note $note): bool => $note->isRunning($now));

        return $rows->filter(fn (object $row): bool => $notes->contains(fn (Note $note): bool => in_array((int) $row->id, $note->checks ?? [], true)
            || ($row->kind === 'server' && in_array((int) match ($note->place) { 'nodes' => $row->node_id, 'eggs' => $row->egg_id, 'servers' => $row->server_id, default => 0 }, $note->targets, true))))
            ->pluck('id')->map(intval(...))->values()->all();
    }

    /** One note for administrators, once for each certificate that ends soon, and gone when there is a new one. */
    private static function certificate(object $row, CarbonImmutable $ends, CarbonImmutable $now): void
    {
        // What was told stays known: a website on two machines may answer with the old certificate again a minute later.
        $told = $row->cert_told === null ? null : CarbonImmutable::parse($row->cert_told, 'UTC');
        if ($row->cert_note !== null && $ends > $told) {
            Note::query()->whereKey($row->cert_note)->where('auto', true)->update(['ends_at' => $now->utc()]);
            DB::table('newsx_checks')->where('id', $row->id)->update(['cert_note' => null]);
            Desk::changed();
        }
        if (($told !== null && $ends <= $told) || $ends > $now->addDays(self::SOON) || Options::get('auto') === 'off') {
            return;
        }
        $texts = [];
        foreach (Words::LANGUAGES as $language) {
            $names = ['name' => $row->name, 'date' => StatusPage::time($ends->toAtomString(), $language)];
            $texts[$language] = ['title' => mb_substr(Words::say('auto', 'cert_title', $language, $names), 0, 120), 'text' => Words::say('auto', 'cert_text', $language, $names)];
        }
        $note = Note::query()->create(['published' => true, 'kind' => 'info', 'place' => 'admins', 'main' => Words::known(config()->string('app.locale', 'en')), 'texts' => $texts, 'auto' => true, 'changed_at' => $now, 'ends_at' => max($ends, $now)->addWeek()]);
        DB::table('newsx_checks')->where('id', $row->id)->update(['cert_told' => $ends, 'cert_note' => $note->id]);
        Desk::changed();
        Activity::event('admin:news.auto')->property('title', $note->words('en')['title'])->log();
    }

    public static function tidy(): void
    {
        DB::table('newsx_check_days')->where('day', '<', CarbonImmutable::now()->subDays(Measure::DAYS + 1)->toDateString())->delete();
        DB::table('newsx_checks')->where('kind', 'server')->whereNotIn('server_id', DB::table('servers')->select('id'))->delete();
    }
}
