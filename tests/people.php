<?php
// people.php add | remove [tag]: an administrator, a person with a server and a stranger of our own, for the tests and for looking at the pages.
// The server is only a row in the database: no node hears about it.
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\{Allocation, Location, Node, Server, User};

require_once '/app/vendor/autoload.php';
if (! isset($app)) {
    $app = require '/app/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}
// Names of our own for each run, so that two at once never remove each other's things.
$tag = $argv[2] ?? 'look';
if (($argv[1] ?? 'add') === 'remove') {
    Server::query()->where('name', "News server $tag")->get()->each(fn (Server $one) => DB::table('servers')->where('id', $one->id)->delete());
    DB::table('newsx_nodes')->whereIn('node_id', Node::query()->where('name', "News node $tag")->select('id'))->delete();
    DB::table('newsx_days')->whereIn('node_id', Node::query()->where('name', "News node $tag")->select('id'))->delete();
    DB::table('allocations')->whereIn('node_id', Node::query()->where('name', "News node $tag")->select('id'))->delete();
    Node::query()->where('name', "News node $tag")->delete();
    foreach (User::query()->where('username', 'like', "news-%-$tag")->pluck('id') as $id) {
        foreach (['newsx_seen', 'newsx_people', 'newsx_letters'] as $table) { DB::table($table)->where('user_id', $id)->delete(); }
        DB::table('users')->where('id', $id)->delete();
    }
    echo "removed\n";
    return;
}
$password = User::query()->where('username', 'admin')->value('password');
// A new account starts with nothing unread, so these are a day old.
foreach (['admin' => true, 'person' => false, 'stranger' => false] as $name => $admin) {
    $name = "news-$name-$tag";
    User::query()->where('username', $name)->exists() || User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => $name, 'email' => "$name@example.test", 'name_first' => 'News', 'name_last' => 'Test', 'password' => $password, 'language' => 'en', 'root_admin' => $admin, 'created_at' => now()->subDay()]);
}
// Nothing listens there: this node never answers.
if (! Node::query()->where('name', "News node $tag")->exists()) {
    Node::query()->forceCreate(['uuid' => (string) Str::uuid(), 'public' => false, 'name' => "News node $tag", 'location_id' => Location::query()->value('id'), 'fqdn' => '127.0.0.1', 'scheme' => 'http', 'memory' => 1, 'memory_overallocate' => 0, 'disk' => 1,
        'disk_overallocate' => 0, 'upload_size' => 100, 'daemon_token_id' => Str::random(16), 'daemon_token' => encrypt(Str::random(64)), 'daemonListen' => 9, 'daemonSFTP' => 10, 'daemonBase' => '/tmp/none']);
}
if (! Server::query()->where('name', "News server $tag")->exists()) {
    $row = (array) DB::table('servers')->first();
    $uuid = (string) Str::uuid();
    unset($row['id']);
    $home = Node::query()->where('name', "News node $tag")->value('id');
    $row['allocation_id'] = Allocation::query()->forceCreate(['node_id' => $home, 'ip' => '127.0.0.1', 'port' => 9999])->id;
    DB::table('servers')->insert(['uuid' => $uuid, 'uuidShort' => substr($uuid, 0, 8), 'name' => "News server $tag", 'description' => '', 'external_id' => null, 'owner_id' => User::query()->where('username', "news-person-$tag")->value('id'),
        'node_id' => $home, 'created_at' => now(), 'updated_at' => now()] + $row);
}
echo "ready\n";
