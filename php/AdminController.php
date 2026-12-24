<?php

declare(strict_types=1);

namespace News;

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

        return new JsonResponse([
            'options' => ['intro' => (object) Options::get('intro')] + Options::all(),
            'address' => url('/status'),
            'nodes' => Node::query()->orderBy('name')->get()->map(fn (Node $node): array => [
                'id' => $node->id, 'node' => $node->name, 'name' => $known[$node->id]->name ?? '', 'shown' => (bool) ($known[$node->id]->shown ?? false), 'sort' => (int) ($known[$node->id]->sort ?? 0),
                'answers' => isset($known[$node->id]->answers) ? (bool) $known[$node->id]->answers : null,
            ])->sortBy([['shown', 'desc'], ['sort', 'asc'], ['node', 'asc']])->values()->all(),
        ]);
    }

    public function saveOptions(Request $request): JsonResponse
    {
        $before = Options::all();
        Options::save($request->all());
        $after = Options::all();
        Desk::changed();
        $changed = array_keys(array_filter($after, fn (mixed $value, string $key): bool => $value != $before[$key], ARRAY_FILTER_USE_BOTH));
        Activity::event('admin:news.options')->withRequestMetadata()->property('changed', implode(', ', $changed) ?: '-')->log();

        return $this->options();
    }

    /** The names people outside read. An address in one of them is refused: the page must never tell where a node is. */
    public function saveNodes(Request $request): JsonResponse
    {
        $clean = $request->validate([
            'nodes' => ['present', 'array', 'max:500'],
            'nodes.*.id' => ['required', 'integer', 'distinct', 'exists:nodes,id'],
            'nodes.*.name' => ['nullable', 'string', 'max:60'],
            'nodes.*.shown' => ['required', 'boolean'],
        ]);
        $hosts = Node::query()->pluck('fqdn', 'id');
        $rows = [];
        $wrong = [];
        foreach ($clean['nodes'] as $n => $one) {
            $name = trim((string) preg_replace('/[\s\p{Cc}]+/u', ' ', (string) ($one['name'] ?? '')));
            if ($one['shown'] && $name === '') {
                $wrong["nodes.$n.name"] = 'required';
            } elseif ($name !== '' && self::isAddress($name, (string) $hosts[$one['id']])) {
                $wrong["nodes.$n.name"] = 'address';
            }
            $rows[] = ['node_id' => $one['id'], 'name' => $name, 'shown' => $one['shown'], 'sort' => $n];
        }
        if ($wrong !== []) {
            throw ValidationException::withMessages($wrong);
        }
        DB::table('newsx_nodes')->upsert($rows, ['node_id'], ['name', 'shown', 'sort']);
        Desk::changed();
        Activity::event('admin:news.options')->withRequestMetadata()->property('changed', 'nodes')->log();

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
