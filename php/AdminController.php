<?php

declare(strict_types=1);

namespace News;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;

/** What only administrators choose: the status page, the nodes on it, notes by themselves, mail, and who may write. */
final class AdminController
{
    public function options(): JsonResponse
    {
        $known = DB::table('newsx_nodes')->get()->keyBy('node_id');
        $nodes = Node::query()->orderBy('name')->get()->map(fn (Node $node): array => [
            'id' => $node->id, 'check' => false, 'kind' => 'node', 'thing' => $node->name, 'name' => $known[$node->id]->name ?? '', 'group' => $known[$node->id]->part ?? '', 'shown' => (bool) ($known[$node->id]->shown ?? false), 'sort' => (int) ($known[$node->id]->sort ?? 0),
            'answers' => isset($known[$node->id]->answers) ? (bool) $known[$node->id]->answers : null, 'reason' => null, 'ends' => null, 'target' => null,
        ]);
        $checks = Checks::rows()->map(fn (object $row): array => [
            'id' => $row->id, 'check' => true, 'kind' => $row->kind, 'thing' => $row->server_name ?? $row->target['url'] ?? $row->target['host'].(isset($row->target['port']) ? ":{$row->target['port']}" : ''),
            'name' => $row->name, 'group' => $row->part, 'shown' => (bool) $row->shown, 'sort' => (int) $row->sort,
            'answers' => $row->answers === null ? null : (bool) $row->answers, 'reason' => Look::rests($row) ? 'rests' : $row->reason, 'ends' => $row->cert_ends === null ? null : CarbonImmutable::parse($row->cert_ends, 'UTC')->toAtomString(),
            'target' => (object) ($row->target + ($row->kind === 'server' ? ['server' => $row->server_id] : [])),
        ]);

        return new JsonResponse([
            'options' => ['intro' => (object) Options::get('intro')] + Options::all(),
            'address' => Address::to('/status'),
            'things' => $nodes->concat($checks)->sortBy([['shown', 'desc'], ['sort', 'asc'], ['check', 'asc'], ['thing', 'asc']])->values()->all(),
            'guests' => Guests::count(),
        ]);
    }

    public function saveOptions(Request $request): JsonResponse
    {
        $before = Options::all();
        Options::save($request->all());
        $after = Options::all();
        $changed = array_keys(array_filter($after, fn (mixed $value, string $key): bool => $value != $before[$key], ARRAY_FILTER_USE_BOTH));

        return $this->changed(implode(', ', $changed) ?: '-');
    }

    /** Order, names and groups the way people outside read them. An address in the name of a node is refused: the page must never tell where a node is. */
    public function saveThings(Request $request): JsonResponse
    {
        $clean = $request->validate([
            'things' => ['present', 'array', 'max:'.(500 + Checks::MOST)],
            'things.*.id' => ['required', 'integer'],
            'things.*.check' => ['required', 'boolean'],
            'things.*.name' => ['nullable', 'string', 'max:60'],
            'things.*.group' => ['nullable', 'string', 'max:60'],
            'things.*.shown' => ['required', 'boolean'],
        ]);
        $hosts = Node::query()->pluck('fqdn', 'id');
        $checks = Checks::rows()->keyBy('id');
        $rows = $seen = $wrong = [];
        foreach ($clean['things'] as $n => $one) {
            $check = (bool) $one['check'];
            if (! ($check ? $checks : $hosts)->has($one['id'])) {
                // Removed by somebody else in the meantime.
                continue;
            }
            throw_if(isset($seen[$key = (int) $check.":{$one['id']}"]), ValidationException::withMessages(["things.$n.id" => 'unfit']));
            $seen[$key] = true;
            $name = Checks::line($one['name'] ?? '');
            if ($name === '' && ($check || $one['shown'])) {
                $wrong["things.$n.name"] = 'required';
            } elseif ($name !== '' && ! ($check ? Checks::nameFits($checks[$one['id']], $name) : ! self::isAddress($name, (string) $hosts[$one['id']]))) {
                $wrong["things.$n.name"] = 'address';
            }
            $rows[] = [$check, (int) $one['id'], ['name' => $name, 'part' => Checks::line($one['group'] ?? ''), 'shown' => (bool) $one['shown'], 'sort' => $n]];
        }
        if ($wrong !== []) {
            throw ValidationException::withMessages($wrong);
        }
        DB::transaction(function () use ($rows): void {
            foreach ($rows as [$check, $id, $row]) {
                $check ? DB::table('newsx_checks')->where('id', $id)->update($row) : DB::table('newsx_nodes')->upsert([['node_id' => $id] + $row], ['node_id'], array_keys($row));
            }
        });

        return $this->changed('things');
    }

    public function addCheck(Request $request): JsonResponse
    {
        Checks::add($request->all());

        return $this->changed('things');
    }

    public function changeCheck(Request $request, int $check): JsonResponse
    {
        Checks::change($check, $request->all());

        return $this->changed('things');
    }

    public function removeCheck(int $check): JsonResponse
    {
        DB::table('newsx_checks')->where('id', $check)->delete();

        return $this->changed('things');
    }

    /** Asks once, now, before anything is kept. */
    public function tryCheck(Request $request): JsonResponse
    {
        [$target, $server] = Checks::target($request->all());
        $row = (object) (['id' => 0, 'kind' => $request->input('kind'), 'target' => $target, 'server_id' => $server?->id, 'server_status' => $server?->status, 'uuid' => $server?->uuid, 'node_id' => $server?->node_id,
            'fqdn' => $server?->node->fqdn, 'ip' => $server?->allocation?->ip, 'ip_alias' => $server?->allocation?->ip_alias, 'port' => $server?->allocation?->port]);
        $answer = Look::rests($row) ? new Answer(false, 'rests') : (Look::answers(collect([0 => $row]), microtime(true) + 25)[0] ?? new Answer(false, 'late'));

        return new JsonResponse(['good' => $answer->good, 'reason' => $answer->reason, 'milliseconds' => $answer->milliseconds, 'ends' => $answer->until?->toAtomString()]);
    }

    /** Somebody asks to be taken out, or the owner wants no list any more. */
    public function forgetGuests(Request $request): JsonResponse
    {
        $clean = $request->validate(['email' => ['nullable', 'string', 'max:191'], 'all' => ['nullable', 'boolean']]);
        if ($clean['all'] ?? false) {
            DB::table('newsx_guests')->delete();
        } elseif (! Guests::forget((string) ($clean['email'] ?? ''))) {
            throw ValidationException::withMessages(['email' => 'no_guest']);
        }

        return $this->changed('guests');
    }

    private function changed(string $what): JsonResponse
    {
        Desk::changed();
        Activity::event('admin:news.options')->withRequestMetadata()->property('changed', $what)->log();

        return $this->options();
    }

    public function writers(): JsonResponse
    {
        $writers = User::query()->whereIn('id', DB::table('newsx_people')->select('user_id')->where('writer', true))->orderBy('username')->get();

        return new JsonResponse(['writers' => $writers->map(fn (User $user): array => ['id' => $user->id, 'username' => $user->username, 'email' => $user->email])->all()]);
    }

    public function addWriter(Request $request): JsonResponse
    {
        $clean = $request->validate(['who' => ['required', 'string', 'max:191']]);
        $user = User::query()->where('username', mb_strtolower($clean['who']))->orWhere('email', $clean['who'])->first();
        if ($user === null) {
            throw ValidationException::withMessages(['who' => 'missing']);
        }
        if ($user->root_admin) {
            throw ValidationException::withMessages(['who' => 'admin']);
        }
        DB::table('newsx_people')->upsert([['user_id' => $user->id, 'writer' => true]], ['user_id'], ['writer']);
        Activity::event('admin:news.writer')->withRequestMetadata()->property('username', $user->username)->log();

        return $this->writers();
    }

    public function removeWriter(int $writer): Response
    {
        $user = User::query()->findOrFail($writer);
        DB::table('newsx_people')->where('user_id', $user->id)->update(['writer' => false]);
        Activity::event('admin:news.writer-remove')->withRequestMetadata()->property('username', $user->username)->log();

        return response()->noContent();
    }

    public static function isAddress(string $name, string $host): bool
    {
        return ($host !== '' && stripos($name, $host) !== false)
            || preg_match('/\b\d{1,3}(\.\d{1,3}){3}\b|(^|[^\w])([0-9a-f]{1,4}:){2,}|\b[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}\b/i', $name) === 1;
    }
}
