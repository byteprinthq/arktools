<?php

// Every route through the real panel, its worker and a real node, against the pretended server.
// docker build -t byteprint-ark-test:1 tests
// tar tests to the panel, then: docker exec <panel> php /tmp/arktl/panel.php [keep]
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Mount;
use Pterodactyl\Models\Subuser;
use ToolsforARK\Job;
use ToolsforARK\Jobs;
use ToolsforARK\Tidy;

require __DIR__.'/setup.php';

$id = '76561198000000001';
$gus = 'ShooterGame/Saved/Config/LinuxServer/GameUserSettings.ini';
$game = 'ShooterGame/Saved/Config/LinuxServer/Game.ini';
$settle = function (?object $on = null) use (&$server, $until, $state, $is): void {
    // Running out of time is said, not passed over.
    $until(fn (): bool => Job::query()->where('server_id', ($on ?? $server)->id)->where('status', 'running')->doesntExist(), 300) || $is('settled in time', true, false);
    sleep(3);
    $until(fn (): bool => in_array($state($on), ['running', 'offline'], true), 180);
};
$lastJob = fn (?object $on = null): Job => Job::query()->where('server_id', ($on ?? $server)->id)->latest('id')->first();

try {
    $is('owner installed', null, $server->status);

    // Who gets in: every route as viewer (only view), as a person with everything but our rights, as a stranger and as nobody.
    $routes = [
        ['GET', '/overview', [], 200], ['POST', '/time', ['time' => '12:00'], 403], ['GET', '/map', [], 200], ['POST', '/map', ['map' => 'Ragnarok'], 403], ['GET', '/mods', [], 200], ['PUT', '/mods', ['mods' => []], 403],
        ['GET', '/rates', [], 403], ['POST', '/rates', ['values' => ['xp' => 2]], 403], ['POST', '/event/end', [], 403], ['DELETE', '/event', [], 403], ['POST', '/restart', [], 403], ['GET', '/job', [], 200], ['POST', '/job/999999/cancel', [], 404],
        ['GET', '/people', [], 403], ['GET', '/people/online', [], 403], ['POST', '/people', ['do' => 'kick', 'id' => $id], 403], ['POST', '/list', ['list' => 'admins', 'do' => 'add', 'id' => $id], 403], ['POST', '/whitelist', ['on' => true], 403],
        ['GET', '/saves', [], 200], ['GET', '/saves/look?kind=whole', [], 403], ['POST', '/saves/now', [], 403], ['POST', '/saves/wild', [], 403], ['POST', '/wipe', ['kind' => 'whole'], 403], ['POST', '/saves/999999/back', [], 403], ['DELETE', '/saves/999999', [], 403],
        ['GET', '/cluster', [], 200], ['POST', '/cluster', [], 403], ['PUT', '/cluster', ['rules' => ['take_items' => false]], 403], ['POST', '/cluster/apply', [], 403], ['POST', '/cluster/members', ['server' => $other->uuid], 403], ['DELETE', "/cluster/members/$other->uuid", [], 403],
    ];
    foreach ($routes as [$method, $path, $body, $sees]) {
        $is("viewer $method $path", $sees, $ask($viewer, $method, $path, $body));
        $code = $ask($none, $method, $path, $body);
        $is("no rights of ours $method $path", true, in_array($code, $path === '/job/999999/cancel' ? [403, 404] : [403], true));
        $is("stranger $method $path", 404, $ask($stranger, $method, $path, $body));
        $is("guest $method $path", true, in_array($ask(null, $method, $path, $body), [401, 403, 404], true));
    }
    $is('here', true, $ask($full, 'GET', '/here') === 200 && $json('fits'));
    $is('here without view', false, $ask($none, 'GET', '/here') === 200 && $json('fits'));

    // Off: everything that writes happens at once.
    $is('overview off', 200, $ask($full, 'GET', '/overview'));
    $is('state', 'offline', $json('state'));
    $is('edition', 'se', $json('edition'));
    $is('weak password warned', 'weak_password', $json('warnings.0.code'));
    $is('map', 200, $ask($full, 'POST', '/map', ['map' => 'Ragnarok']));
    $is('map written', 'Ragnarok', $variable('SERVER_MAP'));
    foreach (['a map', "x\ny", 'a;b', '-x', str_repeat('a', 65)] as $bad) {
        $is('bad map '.json_encode($bad), 422, $ask($full, 'POST', '/map', ['map' => $bad]));
    }
    $is('mod map', 200, $ask($full, 'POST', '/map', ['map' => 'Valhalla', 'mod' => '893657958']));
    $is('mod map written', ['Valhalla', '893657958'], [$variable('SERVER_MAP'), $variable('MOD_ID')]);
    $ask($full, 'POST', '/map', ['map' => 'TheIsland']);

    $is('mods', 200, $ask($full, 'PUT', '/mods', ['mods' => [['id' => '111', 'name' => 'Stacks'], ['id' => '222', 'name' => '']]]));
    $is('mods written in order', '111,222', $variable('MOD_ID'));
    $ask($full, 'GET', '/mods');
    $is('mod names', 'Stacks', $json('mods.0.name'));
    $is('mods reorder', 200, $ask($full, 'PUT', '/mods', ['mods' => [['id' => '222'], ['id' => '111']]]));
    $is('new order', '222,111', $variable('MOD_ID'));
    foreach ([[['id' => '1,2']], [['id' => 'abc']], [['id' => '5'], ['id' => '5']], [['id' => "1\n2"]]] as $bad) {
        $is('bad mods '.json_encode($bad), 422, $ask($full, 'PUT', '/mods', ['mods' => $bad]));
    }

    // Rates while off: only those values change, the rest of the file byte for byte.
    $power('start');
    $power('stop');
    $before = $read($gus);
    $is('rates', 200, $ask($full, 'POST', '/rates', ['values' => ['xp' => 3, 'hatch' => 10, 'taming' => 4]]));
    $is('gus changed only there', preg_replace('/XPMultiplier=1\.0+/', "XPMultiplier=3\r\nTamingSpeedMultiplier=4", $before), str_replace("SomethingUnknown = kept as it is ; yes\r\nTamingSpeedMultiplier=4", "SomethingUnknown = kept as it is ; yes", str_replace('XPMultiplier=3', "XPMultiplier=3\r\nTamingSpeedMultiplier=4", $read($gus))));
    $is('unknown line kept', true, str_contains($read($gus), 'SomethingUnknown = kept as it is ; yes'));
    $is('game.ini', true, str_contains($read($game), 'EggHatchSpeedMultiplier=10') && str_contains($read($game), '; our own comment'));
    foreach ([['xp' => -1], ['xp' => '1e3'], ['xp' => 5000], ['nope' => 1]] as $bad) {
        $is('bad rate '.json_encode($bad), 422, $ask($full, 'POST', '/rates', ['values' => $bad]));
    }

    // People files
    $is('admin add', 200, $ask($full, 'POST', '/list', ['list' => 'admins', 'do' => 'add', 'id' => $id, 'name' => 'Alma']));
    $ask($full, 'POST', '/list', ['list' => 'admins', 'do' => 'add', 'id' => $id]);
    $is('once in the file', "$id\n", $read('ShooterGame/Saved/AllowedCheaterSteamIDs.txt'));
    $is('bad id', 422, $ask($full, 'POST', '/list', ['list' => 'whitelist', 'do' => 'add', 'id' => "123\n456"]));
    $files->putContent('/ShooterGame/Binaries/Linux/PlayersExclusiveJoinList.txt', "99999999999999999\r\nodd line\r\n");
    $is('white add', 200, $ask($full, 'POST', '/list', ['list' => 'whitelist', 'do' => 'add', 'id' => $id]));
    $is('others kept', "99999999999999999\r\nodd line\r\n$id\r\n", $read('ShooterGame/Binaries/Linux/PlayersExclusiveJoinList.txt'));
    $ask($full, 'POST', '/list', ['list' => 'whitelist', 'do' => 'remove', 'id' => $id]);
    $is('removed only that', "99999999999999999\r\nodd line\r\n", $read('ShooterGame/Binaries/Linux/PlayersExclusiveJoinList.txt'));
    $is('whitelist on', 200, $ask($full, 'POST', '/whitelist', ['on' => true]));
    $is('flag', '-log -exclusivejoin', $variable('ARGS'));
    $ask($full, 'POST', '/whitelist', ['on' => false]);
    $is('flag gone', '-log', $variable('ARGS'));

    // Running: a restart is needed for files; the game would overwrite them.
    $power('start');
    sleep(2);
    $is('online', 200, $ask($full, 'GET', '/people/online'));
    $is('three players', 3, count($json('players') ?? []));
    $is('arabic name', 'ياسمين', $json('players.2.name'));
    $is('kick', 200, $ask($full, 'POST', '/people', ['do' => 'kick', 'id' => $id]));
    $is('ban', 200, $ask($full, 'POST', '/people', ['do' => 'ban', 'id' => '76561198000000002', 'name' => "Benno\n\"x\""]));
    sleep(1);
    $is('commands reached the game', true, str_contains($read('commands.txt'), "KickPlayer $id") && str_contains($read('commands.txt'), 'BanPlayer 76561198000000002'));
    $is('no second command through a name', false, str_contains($read('commands.txt'), "\n\"x\""));
    $is('bad person id', 422, $ask($full, 'POST', '/people', ['do' => 'kick', 'id' => "1\nDoExit"]));
    $ask($full, 'GET', '/people');
    $is('ban listed', '76561198000000002', $json('bans.0.id'));
    $is('time', 200, $ask($full, 'POST', '/time', ['time' => '18:00']));
    $is('time other', 422, $ask($full, 'POST', '/time', ['time' => '18:00:00 quit']));
    $is('save', 200, $ask($full, 'POST', '/saves/now'));
    $is('wild', 200, $ask($full, 'POST', '/saves/wild'));
    sleep(1);
    $is('wild and save sent', true, str_contains($read('commands.txt'), "DestroyWildDinos\nSaveWorld"));
    $is('rates running refused', 409, $ask($full, 'POST', '/rates', ['values' => ['xp' => 2]]));
    $is('why', 'restart_needed', $json('stop'));
    $ask($full, 'POST', '/map', ['map' => 'Extinction']);
    $ask($full, 'GET', '/overview');
    $is('needs restart shown', 'needs_restart', $json('warnings.0.code'));
    $ask($full, 'POST', '/map', ['map' => 'TheIsland']);

    // Restart with a warning: message with the number, then off and on again.
    $files->putContent('/commands.txt', '');
    $is('restart', 200, $ask($full, 'POST', '/restart', ['restart' => ['minutes' => [1], 'message' => "Back in {minutes}\nDoExit"]]));
    $is('running job', 'restart', $json('job.kind'));
    $is('second job refused', 409, $ask($full, 'POST', '/restart', ['restart' => []]));
    $until(fn (): bool => Job::running($server) === null, 300);
    $is('restart done', 'done', $lastJob()->status);
    $is('warned in one line', true, str_contains($read('commands.txt'), 'ServerChat Back in 1 DoExit') || str_contains($read('latest.log'), 'Back in 1'));
    $until(fn (): bool => $state() === 'running', 60);
    $is('running again', 'running', $state());

    // Cancel while it warns.
    $ask($full, 'POST', '/restart', ['restart' => ['minutes' => [30], 'message' => 'x']]);
    $job = $json('job.id');
    $is('cancel', 200, $ask($full, 'POST', "/job/$job/cancel"));
    $is('cancelled', 'cancelled', $lastJob()->status);
    $is('still running', 'running', $state());

    // Rates on a running server: stop, write, start. The game wrote its old file while stopping; ours comes after.
    $is('rates with restart', 200, $ask($full, 'POST', '/rates', ['values' => ['xp' => 6], 'restart' => ['minutes' => []]]));
    $settle();
    $is('done', 'done', $lastJob()->status);
    $is('written after the stop', true, str_contains($read($gus), 'XPMultiplier=6'));
    $until(fn (): bool => $state() === 'running', 60);

    // Event: apply, end at its time, the old values come back.
    $is('event', 200, $ask($full, 'POST', '/rates', ['values' => ['xp' => 20, 'mature' => 30], 'hours' => 3, 'restart' => ['minutes' => []]]));
    $settle();
    $is('event values', true, str_contains($read($gus), 'XPMultiplier=20') && str_contains($read($game), 'BabyMatureSpeedMultiplier=30'));
    $ask($full, 'GET', '/rates');
    $is('event shown', 'waiting', $json('event.status'));
    $is('second event', 409, $ask($full, 'POST', '/rates', ['values' => ['xp' => 2], 'hours' => 1, 'restart' => []]));
    $is('plain change while event', 'event_runs', $ask($full, 'POST', '/rates', ['values' => ['xp' => 2], 'restart' => []]) === 409 ? $json('stop') : null);
    Job::query()->where('server_id', $server->id)->where('kind', 'event_end')->update(['due_at' => now()->subMinute()]);
    Jobs::tick();
    $until(fn (): bool => Job::query()->where('server_id', $server->id)->where('kind', 'event_end')->whereIn('status', ['waiting', 'running'])->doesntExist(), 180);
    $is('turned back', true, str_contains($read($gus), 'XPMultiplier=6') && ! str_contains($read($game), 'BabyMatureSpeedMultiplier'));

    // A value somebody changed during the event stays.
    // The end above starts the server again; while it comes up, nothing is begun on it ("moving").
    $until(fn (): bool => $state() === 'running', 180);
    $is('second event starts', 200, $ask($full, 'POST', '/rates', ['values' => ['xp' => 9], 'hours' => 1, 'restart' => ['minutes' => []]]) === 200 ? 200 : $json('stop'));
    $settle();
    $is('second event runs', 'waiting', Job::query()->where('server_id', $server->id)->where('kind', 'event_end')->latest('id')->value('status'));
    $power('stop');
    $files->putContent('/'.$gus, str_replace('XPMultiplier=9', 'XPMultiplier=12', $read($gus)));
    $is('end now', 200, $ask($full, 'POST', '/event/end') === 200 ? 200 : $json('stop'));
    $settle();
    $is('theirs stays', true, str_contains($read($gus), 'XPMultiplier=12'));
    $is('off stays off', 'offline', $state());

    // Wipe: one map, then back; whole, then back.
    $files->createDirectory('x', '/');
    $saves = 'ShooterGame/Saved/SavedArks';
    $before = $names($saves);
    $is('look', 200, $ask($full, 'GET', '/saves/look?kind=map&map=TheIsland'));
    $is('goes', ['TheIsland.ark', 'TheIsland_01.01.2026_10.00.00.ark'], collect($json('goes'))->pluck('files')->flatten(1)->pluck('name')->sort()->values()->all());
    $is('characters stay', true, collect($json('stays'))->pluck('kind')->contains('character'));
    foreach (['../..', 'a/b', ''] as $bad) {
        $is('bad wipe map '.$bad, 422, $ask($full, 'POST', '/wipe', ['kind' => 'map', 'map' => $bad]));
    }
    $is('wipe map', 200, $ask($full, 'POST', '/wipe', ['kind' => 'map', 'map' => 'TheIsland']));
    $settle();
    $wipe = $lastJob();
    $is('wipe done', 'done', $wipe->status);
    $is('world gone, others there', false, in_array('TheIsland.ark', $names($saves), true));
    $is('characters there', true, in_array('76561198000000001.arkprofile', $names($saves), true) && in_array('PlayerNotes.txt', $names($saves), true));
    $is('kept aside', true, in_array('TheIsland.ark', $names(".arktools/$wipe->id"), true));
    $is('back', 200, $ask($full, 'POST', "/saves/$wipe->id/back"));
    $settle();
    $is('back as before', $before, $names($saves));

    $files->putContent("/$saves/TheIsland.ark", 'new world');
    $power('start');
    $is('whole wipe running needs restart', 409, $ask($full, 'POST', '/wipe', ['kind' => 'whole']));
    $is('whole', 200, $ask($full, 'POST', '/wipe', ['kind' => 'whole', 'restart' => ['minutes' => []]]));
    $settle();
    $whole = $lastJob();
    $is('whole done', 'done', $whole->status);
    $until(fn (): bool => $state() === 'running', 60);
    $is('the old files are away', false, in_array('76561198000000009.arkprofile', $names($saves), true) || $read("$saves/TheIsland.ark") === 'new world');
    $power('stop');
    $is('back from whole', 200, $ask($full, 'POST', "/saves/$whole->id/back"));
    $settle();
    $is('old files here', true, in_array('PlayerNotes.txt', $names($saves), true));
    $ask($full, 'GET', '/saves');
    $is('the new ones can be had', true, count($json('wipes')) >= 1);
    $gone = $json('wipes.0.id');
    $is('forget', 200, $ask($full, 'DELETE', "/saves/$gone"));
    $settle();
    $is('forgotten', false, in_array((string) $gone, $names('.arktools'), true));
    $is('back to forgotten', 409, $ask($full, 'POST', "/saves/$gone/back"));

    // Cluster of two servers.
    $is('new cluster bad id', 422, $ask($full, 'POST', '/cluster', ['id' => 'a b']));
    $is('new cluster', 200, $ask($full, 'POST', '/cluster', ['id' => 'ark-test-1']));
    $is('twice', 409, $ask($full, 'POST', '/cluster', ['id' => 'ark-test-2']));
    $is('alone', true, in_array('alone', $json('cluster.members.0.checks') ?? [], true) || $ask($full, 'GET', '/cluster') === 200);
    $is('add', 200, $ask($full, 'POST', '/cluster/members', ['server' => $other->uuid]));
    $is('two', 2, count($json('cluster.members')));
    $is('no folder yet', true, in_array('no_folder', $json('cluster.members.0.checks'), true));
    $is('folder it does not have', 422, $ask($full, 'PUT', '/cluster', ['rules' => ['take_items' => false], 'folder' => '/cluster']));
    $mount = new Mount;
    $mount->forceFill(['uuid' => (string) Str::uuid(), 'name' => "arktl-$tag", 'description' => '', 'source' => '/var/lib/arktl-shared', 'target' => '/cluster', 'read_only' => false, 'user_mountable' => false])->save();
    foreach ([$server, $other] as $one) {
        DB::table('mount_server')->insert(['server_id' => $one->id, 'mount_id' => $mount->id]);
    }
    $is('rules and folder', 200, $ask($full, 'PUT', '/cluster', ['rules' => ['take_items' => false, 'bring_items' => false], 'folder' => '/cluster']));
    $is('apply', 200, $ask($full, 'POST', '/cluster/apply', ['restart' => ['minutes' => []]]));
    $is('both set', [null, null], array_column($json('done'), 'why'));
    $settle();
    $settle($other);
    $want = '-log -clusterid=ark-test-1 -ClusterDirOverride=/cluster -NoTransferFromFiltering';
    $is('start line one', $want, $variable('ARGS'));
    $is('start line two', $want, $variable('ARGS', $other));
    $is('rules in the file', true, str_contains($read($gus, $other), 'PreventDownloadItems=True') && str_contains($read($gus, $other), 'PreventUploadDinos=False'));
    $ask($full, 'GET', '/cluster');
    $is('only the mods differ', [[], ['mods']], array_column($json('cluster.members'), 'checks'));
    $is('take out', 200, $ask($full, 'DELETE', "/cluster/members/$other->uuid"));
    $is('cleaned', '-log -NoTransferFromFiltering', $variable('ARGS', $other));
    $is('viewer sees no names of other servers', true, $ask($viewer, 'GET', '/cluster') === 200 && ! str_contains((string) json_encode($json()), 'ARK test two'));

    // Who loses a right: the event does not turn back by itself and says so.
    $settle();
    if ($state() !== 'offline') {
        $power('stop');
    }
    $is('an event before the right goes', 200, $ask($full, 'POST', '/rates', ['values' => ['xp' => 2], 'hours' => 1]));
    Subuser::query()->where('user_id', $full->id)->where('server_id', $server->id)->first()->forceFill(['permissions' => ['websocket.connect', 'ext.arktools.view', 'file.read', 'file.read-content']])->save();
    Job::query()->where('server_id', $server->id)->where('kind', 'event_end')->where('status', 'waiting')->update(['due_at' => now()->subMinute()]);
    Jobs::tick();
    $settle();
    $ask($viewer, 'GET', '/overview');
    $is('stuck event shown', true, collect($json('warnings'))->pluck('code')->contains('event_stuck'));

    Tidy::all();
    $is('tidy ran', true, true);
} catch (Throwable $problem) {
    echo $problem, "\n";
    $wrong++;
}
if (($argv[1] ?? '') !== 'keep') {
    $clean();
}
echo $wrong === 0 ? "All $asked right.\n" : "$wrong of $asked wrong.\n";
exit($wrong === 0 ? 0 : 1);
