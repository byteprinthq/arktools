<?php

// What went wrong once and must not again. php /tmp/arktl/tests/audit.php [part ...] (parts: names items lists locks cluster float event started wipe)
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Daemon;
use ToolsforARK\Job;
use ToolsforARK\Jobs;
use ToolsforARK\Tidy;

$tag = 'audit';
require __DIR__.'/setup.php';
// A test that dies says where: the request it was on.
register_shutdown_function(function () use ($app): void {
    if ((error_get_last()['type'] ?? 0) === E_ERROR) {
        ini_set('memory_limit', '400M');
        echo 'died at ', $app['request']->method(), ' ', $app['request']->path(), ' peak ', memory_get_peak_usage(true) >> 20, " MB\n";
    }
});

$parts = array_slice($argv, 1);
$part = function (string $name, callable $do) use ($parts, &$wrong, &$asked): void {
    if ($parts !== [] && ! in_array($name, $parts, true)) {
        return;
    }
    $before = [$wrong, $asked];
    $start = time();
    try {
        $do();
    } catch (Throwable $problem) {
        echo $problem::class, ': ', $problem->getMessage(), ' at ', $problem->getFile(), ':', $problem->getLine(), "\n";
        $wrong++;
        $asked++;
    }
    echo sprintf("-- %s: %d asked, %d wrong, %ds\n", $name, $asked - $before[1], $wrong - $before[0], time() - $start);
};
$id = '76561198000000001';
$gus = 'ShooterGame/Saved/Config/LinuxServer/GameUserSettings.ini';
$saves = 'ShooterGame/Saved/SavedArks';
$jobs = fn (string $kind) => Job::query()->where('server_id', $server->id)->where('kind', $kind)->latest('id')->first();
$idle = function () use (&$server, $until, $state): void {
    $until(fn (): bool => Job::query()->where('server_id', $server->id)->where('status', 'running')->doesntExist(), 900);
    sleep(3);
    $until(fn (): bool => in_array($state(), ['running', 'offline'], true), 180);
};
$forget = function () use (&$server): void {
    DB::table('arktl_jobs')->where('server_id', $server->id)->delete();
    DB::table('arktl_state')->where('server_id', $server->id)->delete();
};
// Not through the panel's listing: it runs out of memory with this many files.
$count = fn (string $folder): int => count((new ToolsforARK\ServerFiles($server))->in($folder));
// The commands of the game as they reached it, and a fresh start of that record.
$said = fn (): string => $read('commands.txt');
$due = function (Job $job): void {
    $job->due_at = now()->subSecond();
    $job->save();
    Jobs::tick();
};

$part('names', function () use ($ask, $json, $is, $full, $id, $forget): void {
    $forget();
    $is('admin with a note', 200, $ask($full, 'POST', '/list', ['list' => 'admins', 'do' => 'add', 'id' => $id, 'name' => 'Samir']));
    $is('mods saved', 200, $ask($full, 'PUT', '/mods', ['mods' => [['id' => '111111', 'name' => 'S+']]]));
    $ask($full, 'GET', '/people');
    $is('the note is still there', 'Samir', $json('admins.0.name'));
    $ask($full, 'GET', '/mods');
    $is('the mod has its name', 'S+', $json('mods.0.name'));
    $ask($full, 'PUT', '/mods', ['mods' => []]);
    $ask($full, 'POST', '/list', ['list' => 'admins', 'do' => 'remove', 'id' => $id]);
});

$part('lists', function () use ($ask, $json, $is, $full, $files, $server, $forget): void {
    $forget();
    $files->putContent('/ShooterGame/Binaries/Linux/PlayersExclusiveJoinList.txt', str_repeat("76561198000000001\n", 70_000));
    $is('a list over 1 MB', 200, $ask($full, 'GET', '/people'));
    $files->putContent('/ShooterGame/Binaries/Linux/PlayersExclusiveJoinList.txt', str_repeat("76561198000000001\n", 320_000));
    $is('a list too big to read says so', 200, $ask($full, 'GET', '/people'));
    $is('said', true, $json('too_big'));
    $files->putContent('/ShooterGame/Binaries/Linux/PlayersExclusiveJoinList.txt', '');

    // Ways back are not hidden behind jobs that left nothing.
    $row = fn (string $status, array $data) => Job::query()->create(['server_id' => $server->id, 'kind' => 'wipe', 'status' => $status, 'step' => 'act', 'data' => $data]);
    $old = $row('done', ['kept' => '.arktools/1', 'moves' => [], 'about' => ['name' => 'old']]);
    foreach (range(1, 25) as $n) {
        $row('failed', ['about' => []]);
    }
    $ask($full, 'GET', '/saves');
    $is('the older way back is listed', true, in_array($old->id, array_column($json('wipes'), 'id'), true));

    // What a failed wipe moved does not stay for ever.
    $bad = $row('failed', ['kept' => '.arktools/999', 'moves' => []]);
    DB::table('arktl_jobs')->where('id', $bad->id)->update(['updated_at' => now()->subDays(400)]);
    $files->createDirectory('.arktools', '/');
    $files->createDirectory('999', '/.arktools');
    Tidy::all();
    $is('old files of a failed wipe are deleted', false, in_array('999', array_column($files->getDirectory('/.arktools'), 'name'), true));
});

$part('locks', function () use ($ask, $json, $is, $full, $viewer, $server, $power, $forget, $id, $until, $idle): void {
    $forget();
    foreach ([['job', 'POST', '/restart', ['restart' => []]], ['event', 'POST', '/rates', ['values' => ['xp' => 2], 'hours' => 1]], ['list', 'POST', '/list', ['list' => 'admins', 'do' => 'add', 'id' => $id]], ['cluster', 'POST', '/cluster', []]] as [$name, $method, $path, $body]) {
        $lock = Cache::lock("arktools:$name:".($name === 'cluster' ? $server->owner_id : $server->id), 60);
        $lock->get();
        if ($name === 'job') {
            $power('start');
        }
        $is("$path while another one is at work", 409, $ask($full, $method, $path, $body));
        $is('says why', 'working', $json('stop'));
        $lock->release();
    }
    // Calling off takes the rights of what is called off.
    Pterodactyl\Models\Subuser::query()->where('user_id', $viewer->id)->where('server_id', $server->id)->update(['permissions' => json_encode(['websocket.connect', 'file.read', 'ext.arktools.view', 'ext.arktools.restart'])]);
    $ask($full, 'POST', '/restart', ['restart' => ['minutes' => [30], 'message' => 'x']]);
    $job = $json('job.id');
    $is('call off without the right to restart', 403, $ask($viewer, 'POST', "/job/$job/cancel"));
    $is('call off', 200, $ask($full, 'POST', "/job/$job/cancel"));
    $idle();
});

$part('cluster', function () use ($ask, $json, $is, $full, $viewer, $server, $other, $power, $forget, $files, $idle): void {
    $forget();
    DB::table('arktl_members')->whereIn('server_id', [$server->id, $other->id])->delete();
    $ask($full, 'POST', '/cluster', []);
    $is('second', 200, $ask($full, 'POST', '/cluster/members', ['server' => $other->uuid]));
    $ask($viewer, 'GET', '/cluster');
    $is('a member I may not read is not checked', false, $json('cluster.members.1.checked'));
    $is('the one I may', false, $json('cluster.members.0.checked'));
    $ask($full, 'GET', '/cluster');
    $is('all checked', [true, true], array_column($json('cluster.members'), 'checked'));
    $power('start');
    DB::table('arktl_state')->updateOrInsert(['server_id' => $server->id], ['changed_at' => now()->addMinute(), 'data' => '{}']);
    $ask($full, 'GET', '/cluster');
    $mine = collect($json('cluster.members'))->firstWhere('self', true);
    $is('not restarted since a change', true, in_array('restart', $mine['checks'], true));
    $ask($full, 'DELETE', "/cluster/members/{$other->uuid}");
    $ask($full, 'DELETE', "/cluster/members/{$server->uuid}");
});

$part('float', function () use ($ask, $is, $full, $server, $power, $forget, $files, $read, $gus, $jobs, $idle, $due): void {
    $forget();
    $power('stop');
    $files->putContent('/'.$gus, "[ServerSettings]\r\nXPMultiplier=2.0\r\n");
    $is('event', 200, $ask($full, 'POST', '/rates', ['values' => ['xp' => 20], 'hours' => 2]));
    $idle();
    $power('start');
    $power('stop');
    $is('the game wrote six places', true, str_contains($read($gus), 'XPMultiplier=20.000000'));
    $due($jobs('event_end'));
    $idle();
    $is('the old value is back', true, preg_match('/^XPMultiplier=2\.0\r?$/m', $read($gus)) === 1);
});

$part('event', function () use ($ask, $json, $is, $full, $server, $power, $forget, $files, $read, $gus, $jobs, $idle, $due, $state, $until, $said, $variable): void {
    $forget();
    $power('stop');
    $files->putContent('/'.$gus, "[ServerSettings]\r\nXPMultiplier=2.0\r\n");
    $value = fn (): string => preg_match('/^XPMultiplier=([\d.]+)/m', $read($gus), $part) === 1 ? $part[1] : '';

    // Made while the server is off; its end still warns with words.
    $ask($full, 'POST', '/rates', ['values' => ['xp' => 7], 'hours' => 2]);
    $idle();
    $power('start');
    $files->putContent('/commands.txt', '');
    $end = $jobs('event_end');
    $end->data = ['minutes' => [1]] + $end->data;
    $due($end);
    $until(fn (): bool => str_contains($said(), 'ServerChat '), 60);
    $is('warned with words', 1, preg_match('/ServerChat \S.*1/', $said()));

    // Calling that off puts the end off; it does not make the event for good, and the players hear of it.
    $files->putContent('/commands.txt', '');
    $is('call off', 200, $ask($full, 'POST', "/job/{$end->id}/cancel"));
    $end->refresh();
    $is('the event is still there', 'waiting', $end->status);
    $is('later', true, $end->due_at->gt(now()->addMinutes(50)));
    sleep(1);
    $is('players told', 1, preg_match('/ServerChat \S/', $said()));

    // Suspended: the end waits and tries again.
    $server->forceFill(['status' => 'suspended'])->save();
    $due($end);
    sleep(8);
    $end->refresh();
    $is('suspended: still waiting', 'waiting', $end->status);
    $is('and due again soon', true, $end->due_at->gt(now()));
    $ask($full, 'GET', '/overview');
    $server->forceFill(['status' => null])->save();
    $ask($full, 'GET', '/overview');
    $is('the page says it', true, in_array('event_stuck', array_column($json('warnings'), 'code'), true));

    // While the server is coming up nothing is sent to it, and the end stays.
    $power('stop');
    $files->putContent('/slow', '20');
    Daemon::server($server)->power('start');
    $until(fn (): bool => $state() === 'starting', 30);
    $is('starting', 'starting', $state());
    $due($end);
    sleep(4);
    $is('booting: still waiting', 'waiting', $end->refresh()->status);
    $is('End now is still possible', 200, $ask($full, 'POST', '/event/end', []));
    $is('a restart now is refused', 409, $ask($full, 'POST', '/restart', ['restart' => []]));
    $until(fn (): bool => $state() === 'running', 60);
    $files->deleteFiles('/', ['slow']);

    // A change written in the seconds where the node still says offline is not reported as done when the game overwrites it.
    Jobs::cancel($server, $end->refresh());
    $power('stop');
    $files->putContent('/'.$gus, "[ServerSettings]\r\nXPMultiplier=2.0\r\n");
    Daemon::server($server)->power('start');
    $code = $ask($full, 'POST', '/rates', ['values' => ['xp' => 9]]);
    $idle();
    $until(fn (): bool => $state() === 'running', 60);
    $power('stop');
    $last = $jobs('rates');
    $is('kept or said', true, (float) $value() === 9.0 || $code === 409 || $last?->status === 'failed' || $last?->note === 'unsure');
});

$part('started', function () use ($ask, $json, $is, $full, $power, $forget, $files, $jobs, $idle, $gus, $until, $state, &$server, $read): void {
    $forget();
    $power('stop');
    $files->putContent('/'.$gus, "[ServerSettings]\r\nXPMultiplier=2.0\r\n");
    $value = fn (): float => preg_match('/^XPMultiplier=([\d.]+)/m', $read($gus), $found) === 1 ? (float) $found[1] : 0.0;
    $over = fn (string $kind): bool => $until(fn (): bool => $jobs($kind)?->status !== 'running', 90);
    $end = fn () => $jobs('event_end')?->status;

    // Set on a stopped server, started by somebody before the second look: the event is there to stay until its time.
    $is('event while off', 200, $ask($full, 'POST', '/rates', ['values' => ['xp' => 7], 'hours' => 1]));
    Daemon::server($server)->power('start');
    $is('looked at in time', true, $over('event'));
    $is('its end is still planned', 'waiting', $end());
    $is('and it says why one should look', ['done', 'unsure'], [$jobs('event')?->status, $jobs('event')?->note]);
    $is('written', 7.0, $value());
    $is('keep', 200, $ask($full, 'DELETE', '/event'));

    // Stopped by somebody while the event is being set on a running server.
    $until(fn (): bool => $state() === 'running', 120);
    $is('event while on', 200, $ask($full, 'POST', '/rates', ['values' => ['xp' => 8], 'hours' => 1, 'restart' => ['minutes' => []]]));
    Daemon::server($server)->power('stop');
    $is('done in time', true, $over('event'));
    $is('it began', 'done', $jobs('event')?->status);
    $is('and will end', 'waiting', $end());
    $is('written', 8.0, $value());
    $idle();
    $is('keep', 200, $ask($full, 'DELETE', '/event'));
});

$part('wipe', function () use ($ask, $json, $is, $full, $server, $power, $forget, $files, $jobs, $idle, $count, $saves, $until, $state): void {
    $forget();
    $files->putContent('/slow', '0');
    $power('start');
    Daemon::server($server)->commands('many '.($many = (int) (getenv('ARKTL_MANY') ?: 20000)));
    $until(fn (): bool => $count($saves) > $many, 300);
    sleep(2);
    $power('stop');
    $had = $count($saves);
    $is('there are many', true, $had > $many);
    $is('the saves page with that many', 200, $ask($full, 'GET', '/saves'));
    $is('the preview too', 200, $ask($full, 'GET', '/saves/look', ['kind' => 'whole']));
    $start = microtime(true);
    $is('wipe', 200, $ask($full, 'POST', '/wipe', ['kind' => 'whole']));
    $is('answers at once', true, microtime(true) - $start < 30);
    $job = $jobs('wipe');
    $is('a second change meanwhile', 409, $ask($full, 'PUT', '/mods', ['mods' => []]));
    $until(fn (): bool => Job::running($server) === null, 900);
    $is('done', 'done', $job->refresh()->status);
    $is('all moved', 0, $count($saves));
    $is('all kept', $had, $count(".arktools/$job->id"));
    $is('the pages still answer', [200, 200], [$ask($full, 'GET', '/saves'), $ask($full, 'GET', '/overview')]);
    $is('progress', $had, $job->data['about']['files'] ?? 0);

    // A way out: stop in the middle, and what moved can come back.
    $is('back', 200, $ask($full, 'POST', "/saves/$job->id/back"));
    $back = $jobs('back');
    $until(fn (): bool => ($back->refresh()->data['at'] ?? 0) > 500, 300);
    $is('stop it', 200, $ask($full, 'POST', "/job/$back->id/cancel"));
    $idle();
    $is('stopped', 'cancelled', $back->refresh()->status);
    $is('some are back', true, $count($saves) > 0 && $count($saves) < $had);
    $is('and again', 200, $ask($full, 'POST', "/saves/$job->id/back"));
    $idle();
    $is('all back', $had, $count($saves));

    // Work that took a worker down three times is not given out again.
    $dead = $jobs('back');
    $dead->forceFill(['status' => 'running', 'data' => ['tried' => 3] + $dead->data])->save();
    ToolsforARK\Work::next($dead, 0);
    $until(fn (): bool => $dead->refresh()->status !== 'running', 90);
    $is('given up', 'failed', $dead->status);
    $files->deleteFiles('/', ['ShooterGame/Saved/SavedArks', '.arktools']);
});

$clean();
echo $wrong === 0 ? "All $asked right.\n" : "$wrong of $asked wrong.\n";
exit($wrong === 0 ? 0 : 1);
