<?php

// An egg and two servers of our own on the real panel and a real node, for panel.php. The servers are ark.py, which only pretends to be the game.
// Whatever begins with arktl-, "ARK test" and the settings of this extension are ours and go away at the end.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class
{
    public function handle($request, $next)
    {
        return $next($request);
    }
});

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$last = null;
$ask = function (?User $user, string $method, string $path, array $body = [], ?Server $on = null) use ($app, $kernel, &$last, &$server): int {
    $app->forgetScopedInstances();
    $uuid = ($on ?? $server)->uuid;
    $request = Request::create("/api/client/servers/$uuid/extensions/arktools$path", $method, $method === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $method === 'GET' ? null : json_encode($body));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    if ($user) {
        $app['auth']->guard('web')->setUser($user->fresh());
    }
    $last = $kernel->handle($request);
    if ($last->getStatusCode() >= 500) {
        echo "$path: ", substr((string) $last->getContent(), 0, 900), "\n";
    }

    return $last->getStatusCode();
};
$json = function (?string $key = null) use (&$last): mixed {
    return data_get(json_decode((string) $last->getContent(), true), $key);
};
$until = function (callable $good, int $seconds = 60): bool {
    for ($end = time() + $seconds; time() < $end; usleep(500_000)) {
        if ($good()) {
            return true;
        }
    }

    return false;
};

// 'test' for panel.php; start.php sets 'demo', so the two never take each other's things away.
$tag ??= 'test';
$clean = function () use ($tag): void {
    $gone = [];
    foreach (Server::query()->where('name', 'like', "ARK $tag%")->get() as $old) {
        $gone[] = $old->id;
        app(DeletesServers::class)->withForce()->delete($old);
    }
    foreach (Egg::query()->where('name', "ARK $tag egg")->get() as $egg) {
        EggVariable::query()->where('egg_id', $egg->id)->delete();
        $egg->delete();
    }
    User::query()->where('username', 'like', "arktl-$tag-%")->delete();
    Allocation::query()->where('ip_alias', "arktl-$tag")->delete();
    foreach (DB::table('mounts')->where('name', "arktl-$tag")->pluck('id') as $mount) {
        DB::table('mount_server')->where('mount_id', $mount)->delete();
        DB::table('mounts')->where('id', $mount)->delete();
    }
    foreach (['arktl_jobs', 'arktl_state', 'arktl_members'] as $table) {
        DB::table($table)->whereIn('server_id', $gone)->delete();
    }
    DB::table('arktl_clusters')->whereNotIn('id', DB::table('arktl_members')->pluck('cluster'))->delete();
};
if (($argv[1] ?? '') === 'clean') {
    $clean();
    exit("Cleaned.\n");
}
$clean();

$admin = User::query()->where('username', 'admin')->firstOrFail();
$person = fn (string $name): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "arktl-$tag-$name", 'email' => "arktl-$tag-$name@example.test", 'name_first' => 'Ark', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
[$owner, $full, $viewer, $none, $stranger] = [$person('owner'), $person('full'), $person('viewer'), $person('none'), $person('stranger')];
$egg = Egg::query()->where('name', 'Test game')->firstOrFail()->replicate();
$egg->forceFill(['uuid' => (string) Str::uuid(), 'name' => "ARK $tag egg", 'description' => 'A pretended server of the game.', 'docker_images' => ['Test' => '~byteprint-ark-test:1'],
    'startup' => 'python ark.py ShooterGameServer {{SERVER_MAP}}?listen?MaxPlayers={{MAX_PLAYERS}}?ServerAdminPassword={{ARK_ADMIN_PASSWORD}}?GameModIds={{MOD_ID}} -server {{ARGS}}',
    'script_install' => "#!/bin/bash\n", 'config_startup' => '{"done": "Server ready"}', 'config_stop' => '^C'])->save();
foreach ([['SERVER_MAP', 'TheIsland', 'required|string|max:64', true], ['MOD_ID', '', 'nullable|string|max:512', true], ['ARGS', '-log', 'nullable|string|max:512', true], ['ARK_ADMIN_PASSWORD', 'PleaseChangeMe', 'required|alpha_dash|max:100', true], ['MAX_PLAYERS', '12', 'required|integer', false]] as [$name, $value, $rules, $free]) {
    EggVariable::query()->forceCreate(['egg_id' => $egg->id, 'name' => $name, 'description' => '', 'env_variable' => $name, 'default_value' => $value, 'user_viewable' => true, 'user_editable' => $free, 'rules' => $rules]);
}
$make = function (string $name, int $port) use ($egg, $owner, $tag): Server {
    $place = Allocation::query()->forceCreate(['node_id' => Node::query()->value('id'), 'ip' => '127.0.0.1', 'ip_alias' => "arktl-$tag", 'port' => $port]);

    return app(CreatesServers::class)->create(['name' => $name, 'description' => '', 'owner_id' => $owner->id, 'egg_id' => $egg->id, 'image' => '~byteprint-ark-test:1', 'startup' => $egg->startup,
        'environment' => ['SERVER_MAP' => 'TheIsland', 'MOD_ID' => '', 'ARGS' => '-log', 'ARK_ADMIN_PASSWORD' => 'PleaseChangeMe', 'MAX_PLAYERS' => '12'],
        'memory' => 256, 'swap' => 0, 'disk' => 500, 'io' => 500, 'cpu' => 100, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 0, 'allocation_id' => $place->id]);
};
// Ports of a test panel are ports of this computer: each panel (by its own port) gets ten of them.
$base = 20000 + (parse_url((string) config('app.url'), PHP_URL_PORT) % 1000) * 10 + ['test' => 0, 'demo' => 2, 'audit' => 4][$tag];
$server = $make("ARK $tag one", $base);
$other = $make("ARK $tag two", $base + 1);
$until(fn (): bool => $server->fresh()->status === null && $other->fresh()->status === null, 120);
$server = $server->fresh();
$other = $other->fresh();
foreach ([$server, $other] as $one) {
    Daemon::server($one)->files()->putContent('/ark.py', (string) file_get_contents(__DIR__.'/ark.py'));
}
$files = Daemon::server($server)->files();
$read = fn (string $path, ?Server $on = null): string => (string) rescue(fn () => Daemon::server($on ?? $server)->files()->getContent('/'.$path), '', false);
$names = function (string $folder, ?Server $on = null) use (&$server): array {
    $names = array_column(rescue(fn () => Daemon::server($on ?? $server)->files()->getDirectory('/'.$folder), [], false), 'name');
    sort($names);

    return $names;
};
$state = fn (?Server $on = null): string => (string) (json_decode((string) json_encode(Daemon::server($on ?? $server)->details()), true)['state'] ?? '');
$power = function (string $do, ?Server $on = null) use (&$server, $state, $until): void {
    // A job may have just started it: let it finish coming up (or going down) first, on a busy machine that takes long.
    sleep(3);
    $until(fn (): bool => in_array($state($on), ['running', 'offline'], true), 180);
    Daemon::server($on ?? $server)->power($do);
    $until(fn (): bool => $state($on) === ($do === 'start' ? 'running' : 'offline'), 180);
};
$variable = fn (string $name, ?Server $on = null): string => (string) ($on ?? $server)->fresh()->resolvedVariables()->firstWhere('env_variable', $name)->server_value;
$rights = ['view', 'settings', 'people', 'admins', 'wipe', 'cluster', 'restart'];
foreach ([$server, $other] as $one) {
    Subuser::query()->forceCreate(['user_id' => $full->id, 'server_id' => $one->id, 'permissions' => ['websocket.connect', 'control.console', 'control.start', 'control.stop', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.delete', 'startup.update', ...array_map(fn ($r) => "ext.arktools.$r", $rights)]]);
}
Subuser::query()->forceCreate(['user_id' => $viewer->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', 'file.read', 'ext.arktools.view']]);
Subuser::query()->forceCreate(['user_id' => $none->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', 'control.console', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.delete', 'startup.update']]);
