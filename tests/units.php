<?php

// Without a server: the ini writer, the start flags, the sorting of saves and the reading of the console. php tests/units.php
declare(strict_types=1);

foreach (['Ini', 'Console', 'Saves', 'Place', 'Facts'] as $class) {
    class_exists("ToolsforARK\\$class") || require __DIR__."/../php/$class.php";
}

use ToolsforARK\Console;
use ToolsforARK\Ini;
use ToolsforARK\Place;
use ToolsforARK\Saves;

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};
$file = "; comment\r\n[ServerSettings]\r\nXPMultiplier=2.0\r\nUnknown = x ; y\r\n\r\n[Other]\r\nXPMultiplier=9\r\n";
$is('get', '2.0', Ini::get($file, 'serversettings', 'xpmultiplier'));
$is('set only that line', str_replace('XPMultiplier=2.0', 'XPMultiplier=3', $file), Ini::set($file, 'ServerSettings', 'XPMultiplier', '3'));
$is('add in section', "; comment\r\n[ServerSettings]\r\nXPMultiplier=2.0\r\nUnknown = x ; y\r\nTamingSpeedMultiplier=4\r\n\r\n[Other]\r\nXPMultiplier=9\r\n", Ini::set($file, 'ServerSettings', 'TamingSpeedMultiplier', '4'));
$is('add section', "[A]\nb=1\n\n[C]\nd=2\n", Ini::set("[A]\nb=1\n", 'C', 'd', '2'));
$is('into empty', "[C]\nd=2\n", Ini::set('', 'C', 'd', '2'));
$is('remove', "; comment\r\n[ServerSettings]\r\nUnknown = x ; y\r\n\r\n[Other]\r\nXPMultiplier=9\r\n", Ini::set($file, 'ServerSettings', 'XPMultiplier', null));
$is('no newline at the end', "[A]\nb=1\nc=2", Ini::set("[A]\nb=1", 'A', 'c', '2'));
$wide = "\xFF\xFE".mb_convert_encoding("[ServerSettings]\r\nName=ähnlich ياسمين\r\nXPMultiplier=1\r\n", 'UTF-16LE', 'UTF-8');
$out = Ini::set($wide, 'ServerSettings', 'XPMultiplier', '5');
$is('utf-16 stays', "\xFF\xFE", substr($out, 0, 2));
$is('utf-16 rest kept', str_replace("=\x001\x00", "=\x005\x00", $wide), $out);
$is('bom stays', "\xEF\xBB\xBF[A]\nb=2\n", Ini::set("\xEF\xBB\xBF[A]\nb=1\n", 'A', 'b', '2'));

$is('flag add', '-log -clusterid=abc', Place::flag('-log', 'clusterid', 'abc'));
$is('flag change in place', '-clusterid=new -log', Place::flag('-clusterid=old -log', 'clusterid', 'new'));
$is('flag remove all', '-log', Place::flag('-clusterid=a -log -ClusterId=b', 'clusterid', null));
$is('bare flag', '-log -exclusivejoin', Place::flag('-log', 'exclusivejoin', null, true));
$is('bare flag twice', '-exclusivejoin', Place::flag('-exclusivejoin', 'exclusivejoin', null, true));
$is('has flag', 'abc', Place::hasFlag('-x -clusterid=abc', 'clusterid'));
$is('has bare', '', Place::hasFlag('-exclusivejoin', 'exclusivejoin'));
$is('has not', null, Place::hasFlag('-exclusivejoinx', 'exclusivejoin'));
$is('not PixARK', false, Place::reads('./ShooterGameServer', 'PixARK'));
$is('ascended', true, Place::reads('proton run ./ArkAscendedServer.exe', 'x'));
$is('another egg', false, Place::reads('java -jar ark.jar', 'Arkanoid'));

$is('same number', [true, true, false, true, false], [Ini::same('20.000000', '20'), Ini::same('2', '2.0'), Ini::same('20', '21'), Ini::same('True', 'true'), Ini::same(null, '1')]);
$is('players', [['id' => '76561198000000001', 'name' => 'Alma, the 2nd']], Console::read(['noise', '0. Alma, the 2nd, 76561198000000001 ']));
$is('nobody', [], Console::read(['No Players Connected']));
$is('unknown answer', null, Console::read(['something else']));
$is('one line only', 'a b c', Console::line("a\nb\r\x00c"));
$is('fresh', ['c'], Console::fresh(['a', 'b'], ['a', 'b', 'c']));

$f = fn (string $folder, string $name) => Saves::one($folder, ['name' => $name, 'size' => 1, 'changed' => '', 'folder' => false]);
$is('dated copy', ['copy', 'TheIsland'], [$f('', 'TheIsland_12.01.2026_10.00.00.ark')['kind'], $f('', 'TheIsland_12.01.2026_10.00.00.ark')['map']]);
$is('bak', 'TheIsland', $f('', 'TheIsland.ark.bak')['map']);
$all = [$f('', 'TheIsland.ark'), $f('', 'Ragnarok.ark'), $f('', '765.arkprofile'), $f('', 'notes.txt')];
$is('one map in the root leaves the rest', ['TheIsland.ark'], Saves::plan($all, 'map', 'TheIsland', true)['move']);
$is('whole takes all', 4, count(Saves::plan($all, 'whole', null, false)['move']));
$sa = [$f('TheIsland_WP', 'TheIsland_WP.ark'), $f('TheIsland_WP', 'a.arkprofile'), $f('Other_WP', 'Other_WP.ark')];
$is('ascended world only', ['TheIsland_WP/TheIsland_WP.ark'], Saves::plan($sa, 'map', 'TheIsland_WP', false)['move']);
$is('ascended with people: the folder', ['TheIsland_WP'], Saves::plan($sa, 'map', 'TheIsland_WP', true)['move']);
$is('ascended whole: folders', ['TheIsland_WP', 'Other_WP'], Saves::plan($sa, 'whole', null, false)['move']);
$is('no such map', [], Saves::plan($sa, 'map', 'Nope', false)['move']);

echo $wrong === 0 ? "All $asked right.\n" : "$wrong of $asked wrong.\n";
exit($wrong === 0 ? 0 : 1);
