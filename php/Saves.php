<?php

declare(strict_types=1);

namespace ToolsforARK;

use Closure;
use Pterodactyl\Models\Server;

/** What lies in SavedArks. Only the names say what a file is; whatever we do not know is called so and goes only with a whole wipe. */
final class Saves
{
    /** A dated copy the game makes beside the world: TheIsland_12.01.2026_10.00.00.ark */
    private const string DATED = '/_\d{2}\.\d{2}\.\d{4}_\d{2}\.\d{2}\.\d{2}$/';

    public function __construct(private readonly Server $server, private readonly ServerFiles $files) {}

    /** @return list<array{path: string, folder: string, name: string, size: int, changed: string, kind: string, map: string|null}> */
    public function all(): array
    {
        $found = [];
        foreach ($this->files->in(Place::SAVES) as $top) {
            if (! $top['folder']) {
                $found[] = self::one('', $top);

                continue;
            }
            foreach ($this->files->in(Place::SAVES.'/'.$top['name']) as $inner) {
                $found[] = self::one($top['name'], $inner);
            }
        }

        return $found;
    }

    /** @param array{name: string, size: int, changed: string, folder: bool} $file */
    public static function one(string $folder, array $file): array
    {
        $name = $file['name'];
        $kind = 'other';
        $map = null;
        if (! $file['folder']) {
            $base = pathinfo($name, PATHINFO_FILENAME);
            $end = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($end === 'ark') {
                $map = preg_replace(self::DATED, '', $base);
                $kind = $map === $base ? 'world' : 'copy';
            } elseif ($end === 'bak') {
                $map = preg_replace(['/\.ark$/i', self::DATED], '', $base);
                $kind = 'copy';
            } elseif ($end === 'arkprofile') {
                $kind = 'character';
            } elseif ($end === 'arktribe') {
                $kind = 'tribe';
            }
        }

        return ['path' => ltrim("$folder/$name", '/'), 'folder' => $folder, 'name' => $name, 'size' => $file['size'], 'changed' => $file['changed'], 'kind' => $kind, 'map' => $map];
    }

    /**
     * What a wipe takes. A whole wipe takes everything there; a wipe of one map takes its world and copies, and, only where the map has a folder
     * of its own and it is asked for, that whole folder.
     *
     * @param list<array{path: string, folder: string, name: string, size: int, changed: string, kind: string, map: string|null}> $all
     * @return array{goes: list<array<string, mixed>>, stays: list<array<string, mixed>>, move: list<string>} move: paths below SavedArks
     */
    public static function plan(array $all, string $kind, ?string $map, bool $people): array
    {
        $goes = $move = [];
        $folders = [];
        foreach ($all as $file) {
            if ($kind === 'whole') {
                $goes[] = $file;
                $move[$file['folder'] === '' ? $file['name'] : $file['folder']] = true;
            } elseif ($file['map'] !== null && strcasecmp($file['map'], (string) $map) === 0) {
                $goes[] = $file;
                if ($file['folder'] !== '') {
                    $folders[$file['folder']] = true;
                }
            }
        }
        if ($kind === 'map') {
            $takes = $people ? array_filter(array_keys($folders), fn (string $folder): bool => strcasecmp($folder, (string) $map) === 0) : [];
            $going = array_column($goes, null, 'path');
            foreach ($all as $file) {
                if (in_array($file['folder'], $takes, true) && ! isset($going[$file['path']])) {
                    $goes[] = $file;
                }
            }
            foreach ($goes as $file) {
                $move[in_array($file['folder'], $takes, true) ? $file['folder'] : $file['path']] = true;
            }
        }
        $gone = array_column($goes, 'path', 'path');

        return ['goes' => $goes, 'stays' => array_values(array_filter($all, fn (array $file): bool => ! isset($gone[$file['path']]))), 'move' => array_map(strval(...), array_keys($move))];
    }

    /**
     * Files by sort: how many, how big, and the names of the first two hundred. A server can hold tens of thousands.
     *
     * @param list<array<string, mixed>> $files
     * @return list<array{kind: string, count: int, size: int, files: list<array<string, mixed>>}>
     */
    public static function sorts(array $files): array
    {
        $all = [];
        foreach ($files as $file) {
            $sort = &$all[$file['kind']];
            $sort ??= ['kind' => $file['kind'], 'count' => 0, 'size' => 0, 'files' => []];
            $sort['count']++;
            $sort['size'] += $file['size'];
            count($sort['files']) < 200 && $sort['files'][] = $file;
            unset($sort);
        }

        return array_values($all);
    }

    /** Maps that have a world here. @param list<array<string, mixed>> $all @return list<string> */
    public static function maps(array $all): array
    {
        return array_values(array_unique(array_column(array_filter($all, fn (array $f): bool => $f['kind'] === 'world' || $f['kind'] === 'copy'), 'map')));
    }

    /**
     * Moves what is still there, from number $at on, fifty at a time. Safe to run again: what is gone or already there is left.
     *
     * @param list<array{0: string, 1: string}> $moves from, to; seen from the root
     * @param Closure(int): bool $more told after each fifty how far it is; false: enough for now
     * @return int how far it came
     */
    public function move(array $moves, int $at, Closure $more): int
    {
        $all = count($moves);
        while ($at < $all) {
            $some = $taken = [];
            while ($at < $all && count($some) < 50) {
                [$from, $to] = $moves[$at];
                // What leaves a place in this batch must be gone before something else comes there.
                if (isset($taken[$to])) {
                    break;
                }
                $at++;
                if ($this->files->has($from) && ! $this->files->has($to)) {
                    $this->files->folder(dirname($to));
                    $some[] = ['from' => $from, 'to' => $to];
                    $taken[$from] = true;
                }
            }
            $some === [] || $this->files->moveOn($some);
            if (! $more($at)) {
                break;
            }
        }

        return $at;
    }
}
