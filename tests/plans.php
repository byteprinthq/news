<?php
// News together with the extension Plans, which has to be installed: closed for an egg, a note is gone beside that server and stays on the page News.
// docker cp tests <panel>:/tmp/news-tests && docker exec <panel> php /tmp/news-tests/plans.php
// Everything happens in one transaction that is taken back.
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use News\Feed;
use News\Models\Note;
use Pterodactyl\Models\Server;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array']);

$wrong = $asked = 0;
$is = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};
if (! class_exists(Plans\Plans::class)) { echo "NOT RUN: Plans is not installed\n"; exit(3); }

DB::beginTransaction();
try {
    $server = Server::query()->with('user', 'egg')->firstOrFail();
    $owner = $server->user;
    $other = $server->replicate(['uuid', 'uuidShort'])->forceFill(['uuid' => (string) Str::uuid(), 'uuidShort' => 'aaaa0001', 'external_id' => null, 'egg_id' => tap($server->egg->replicate(['uuid'])->forceFill(['uuid' => (string) Str::uuid()]))->saveQuietly()->id,
        'allocation_id' => DB::table('allocations')->insertGetId(['node_id' => $server->node_id, 'ip' => '192.0.2.9', 'port' => 41234])]);
    $other->unsetRelations()->saveQuietly();
    $note = Note::query()->forceCreate(['texts' => ['en' => ['title' => 'Test of Plans', 'text' => 'Only a test.']], 'main' => 'en', 'kind' => 'info', 'place' => 'nodes', 'targets' => [$server->node_id], 'published' => true, 'closable' => true, 'pinned' => false, 'starts_at' => now()->subHour()->utc(), 'changed_at' => now()->utc()]);
    $set = function (string $mode, int $egg, array $servers = [], string $rest = 'auto'): void {
        DB::table('plansx_books')->updateOrInsert(['name' => 'news'], ['version' => 1, 'saved_at' => now(), 'data' => json_encode(['plans' => [['id' => 'a', 'name' => 'A', 'mode' => $mode, 'eggs' => [$egg], 'limits' => []]], 'rest' => ['mode' => $rest, 'limits' => []], 'servers' => $servers])]);
        Cache::forever('plansx:gen', uniqid());
        Cache::put('newsx:version', uniqid());
    };
    $at = function (?string $on = null) use ($owner, $note): ?array {
        $one = collect((new Feed($owner->fresh(), 'en'))->now($on)['notes'])->firstWhere('id', $note->id);
        return $one === null ? null : $one['servers'];
    };
    $has = fn (?array $all, Server $one): bool => in_array($one->uuidShort, $all ?? [], true);

    $set('auto', $server->egg_id);
    $is('open: beside both servers', [true, true], [$has($at(), $server), $has($at(), $other)]);
    $set('closed', $server->egg_id);
    $is('closed for the egg: beside the other only', [false, true], [$has($at(), $server), $has($at(), $other)]);
    $is('also on its own pages', false, $has($at($server->uuidShort), $server));
    $is('the note is still there to be read', true, collect((new Feed($owner->fresh(), 'en'))->all(1, 200)['notes'])->contains('id', $note->id));
    $set('closed', $server->egg_id, [$server->id => ['mode' => 'open', 'limits' => []]]);
    $is('an exception for this server', true, $has($at(), $server));
    $set('closed', $other->egg_id, [$server->id => ['mode' => 'closed', 'limits' => []]], 'closed');
    $is('closed everywhere: beside no server, and not everywhere either', [], $at());
} finally {
    DB::rollBack();
}
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
