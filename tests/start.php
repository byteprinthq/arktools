<?php

// A pretended server to look at and click through, with a little history. tests/run.sh is not needed for it.
// bash tests/start.sh <panel>; take it away again with: bash tests/start.sh <panel> clean
declare(strict_types=1);

use Illuminate\Support\Str;

$tag = 'demo';
require __DIR__.'/setup.php';

$server->forceFill(['owner_id' => $admin->id])->save();
$other->forceFill(['owner_id' => $admin->id])->save();
$ask($admin, 'PUT', '/mods', ['mods' => [['id' => '731604991', 'name' => 'Building parts'], ['id' => '1404697612', 'name' => 'Stacks and crafting'], ['id' => '893657958', 'name' => '']]]);
$power('start');
$ask($admin, 'POST', '/list', ['list' => 'admins', 'do' => 'add', 'id' => '76561198000000001', 'name' => 'Alma']);
$ask($admin, 'POST', '/cluster', ['id' => 'ark-friends']);
$ask($admin, 'POST', '/cluster/members', ['server' => $other->uuid]);
echo "Ready: /server/", Str::substr($server->uuid, 0, 8), "/arktools\n";
