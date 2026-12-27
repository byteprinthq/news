<?php

declare(strict_types=1);

namespace News;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Models\Server;

/** What the status page watches besides nodes: websites, ports, Minecraft servers and game servers of this panel. Only administrators choose. */
final class Checks
{
    public const array KINDS = ['web', 'tcp', 'java', 'bedrock', 'server'];

    /** How a game server is asked: whether it runs, or whether it lets people join. */
    public const array HOW = ['runs', 'java', 'bedrock', 'tcp'];

    public const int MOST = 100;

    /** @return Collection<int, object> with what belongs to the game server, if it is one */
    public static function rows(): Collection
    {
        return DB::table('newsx_checks')->leftJoin('servers', 'servers.id', '=', 'newsx_checks.server_id')->leftJoin('nodes', 'nodes.id', '=', 'servers.node_id')
            ->leftJoin('allocations', 'allocations.id', '=', 'servers.allocation_id')
            // A game server that is gone is watched by nobody.
            ->where(fn ($query) => $query->where('newsx_checks.kind', '!=', 'server')->orWhereNotNull('servers.id'))
            ->orderBy('newsx_checks.sort')->orderBy('newsx_checks.id')
            ->get(['newsx_checks.*', 'servers.uuid', 'servers.name as server_name', 'servers.status as server_status', 'servers.node_id', 'servers.egg_id', 'nodes.fqdn', 'nodes.maintenance_mode', 'allocations.ip', 'allocations.ip_alias', 'allocations.port'])
            ->each(function (object $row): void {
                $row->target = json_decode((string) $row->target, true) ?: [];
            });
    }

    /** @param array<string, mixed> $input */
    public static function add(array $input): int
    {
        throw_if(DB::table('newsx_checks')->count() >= self::MOST, ValidationException::withMessages(['kind' => 'full']));
        [$target, $server] = self::target($input);
        [$name, $part] = self::named($input, $target, $server);
        $sort = max((int) DB::table('newsx_checks')->max('sort'), (int) DB::table('newsx_nodes')->max('sort')) + 1;

        return (int) DB::table('newsx_checks')->insertGetId(['kind' => $input['kind'], 'name' => $name, 'part' => $part, 'target' => json_encode($target, JSON_THROW_ON_ERROR), 'server_id' => $server?->id, 'sort' => min($sort, 65_535)]);
    }

    /** Another address is another thing: what was measured stays, the answer of the old one does not. @param array<string, mixed> $input */
    public static function change(int $id, array $input): void
    {
        $row = DB::table('newsx_checks')->where('id', $id)->first();
        abort_if($row === null, 404);
        [$target, $server] = self::target(['kind' => $row->kind] + $input);
        self::fits($row->name, $row->kind, $target, $server);
        DB::table('newsx_checks')->where('id', $id)->update([
            'target' => json_encode($target, JSON_THROW_ON_ERROR), 'server_id' => $server?->id, 'answers' => null, 'row' => 0, 'since' => null, 'reason' => null, 'cert_ends' => null, 'cert_told' => null, 'cert_note' => null,
        ]);
    }

    /**
     * What a kind needs, checked and in one spelling.
     *
     * @param  array<string, mixed>  $input
     * @return array{array<string, mixed>, Server|null}
     */
    public static function target(array $input): array
    {
        $kind = Validator::make($input, ['kind' => ['required', Rule::in(self::KINDS)]])->validate()['kind'];
        $port = ['integer', 'between:1,65535'];
        $clean = Validator::make($input, match ($kind) {
            'web' => ['url' => ['required', 'string', 'max:500'], 'expect' => ['nullable', 'integer', 'between:200,599'], 'word' => ['nullable', 'string', 'max:100'], 'inside' => ['nullable', 'boolean']],
            'server' => ['server' => ['required', 'integer'], 'how' => ['required', Rule::in(self::HOW)], 'port' => ['nullable', ...$port]],
            default => ['host' => ['required', 'string', 'max:190'], 'port' => [$kind === 'tcp' ? 'required' : 'nullable', ...$port], 'inside' => ['nullable', 'boolean']],
        })->validate();
        $inside = (bool) ($clean['inside'] ?? false);
        $key = $kind === 'web' ? 'url' : 'host';
        if ($kind === 'server') {
            $server = Server::query()->with(['node', 'allocation'])->find($clean['server']) ?? throw ValidationException::withMessages(['server' => 'required']);

            return [['how' => $clean['how']] + ($clean['how'] !== 'runs' && isset($clean['port']) ? ['port' => (int) $clean['port']] : []), $server];
        }
        try {
            if ($kind === 'web') {
                $clean['url'] = Outside::url($clean['url']);
                $host = Outside::host((string) parse_url($clean['url'], PHP_URL_HOST));
                // It would only ask itself, and when it is down nobody asks.
                throw_if(Address::origin($clean['url']) === Address::origin(strtolower(Address::to())), new Refused('itself'));
            } else {
                $host = $clean['host'] = Outside::host($clean['host']);
            }
            // An address that is one already is looked at now. A name is looked at each time it is asked.
            if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
                Outside::pick($host, null, $inside ? Outside::INSIDE : Outside::OPEN);
            }
        } catch (Refused $no) {
            throw ValidationException::withMessages([$key => $no->getMessage()]);
        }
        $word = trim((string) ($clean['word'] ?? ''));

        return [array_filter(['inside' => $inside, 'expect' => (int) ($clean['expect'] ?? 0), 'word' => $word, 'port' => (int) ($clean['port'] ?? 0)] + array_intersect_key($clean, ['url' => 0, 'host' => 0])), null];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $target
     * @return array{string, string}
     */
    private static function named(array $input, array $target, ?Server $server): array
    {
        $clean = Validator::make($input, ['name' => ['required', 'string', 'max:60'], 'part' => ['nullable', 'string', 'max:60']])->validate();
        $name = self::line($clean['name']);
        throw_if($name === '', ValidationException::withMessages(['name' => 'required']));
        self::fits($name, $input['kind'], $target, $server);

        return [$name, self::line($clean['part'] ?? '')];
    }

    /** What stands inside the owner's network is not told to guests by its name. A website or a server people join is known by its address. @param array<string, mixed> $target */
    private static function fits(string $name, string $kind, array $target, ?Server $server): void
    {
        $hidden = $kind === 'server' ? (string) $server?->node?->fqdn : ($target['inside'] ?? false ? (string) ($target['host'] ?? parse_url($target['url'] ?? '', PHP_URL_HOST)) : null);
        throw_if($hidden !== null && AdminController::isAddress($name, $hidden), ValidationException::withMessages(['name' => 'address']));
    }

    /** The same question for a row whose name was changed in the list. */
    public static function nameFits(object $row, string $name): bool
    {
        try {
            self::fits($name, $row->kind, $row->target, $row->kind === 'server' ? Server::query()->with('node')->find($row->server_id) : null);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    public static function line(string $text): string
    {
        return trim((string) preg_replace('/[\s\p{Cc}\x{2028}\x{2029}]+/u', ' ', $text));
    }

    /**
     * What Asker is to ask. Null: nothing to ask over the network, the node knows it, or nobody does.
     *
     * @return array<string, mixed>|null
     */
    public static function question(object $row): ?array
    {
        $target = $row->target;
        if ($row->kind !== 'server') {
            return ['kind' => $row->kind, 'trust' => ($target['inside'] ?? false) ? Outside::INSIDE : Outside::OPEN] + $target;
        }
        if ($target['how'] === 'runs') {
            return null;
        }
        // The way people take: the name shown to them, else the address if it is one of the open internet, else the machine it stands on.
        $alias = strtolower(trim((string) $row->ip_alias));
        $host = match (true) {
            str_contains($alias, '.') && rescue(fn (): bool => Outside::host($alias) !== '', false, false) => $alias,
            Outside::open((string) $row->ip) => $row->ip,
            default => $row->fqdn,
        };

        return ['kind' => $target['how'], 'trust' => Outside::NODE, 'host' => (string) $host, 'port' => (int) ($target['port'] ?? $row->port)];
    }
}
