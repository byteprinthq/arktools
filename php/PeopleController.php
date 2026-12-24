<?php

declare(strict_types=1);

namespace ToolsforARK;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Exceptions\Http\Server\FileSizeTooLargeException;
use Pterodactyl\Models\Server;

/** Who is on, the whitelist, the bans and the admins. */
final class PeopleController
{
    use Act;

    private bool $tooBig = false;

    /** @return list<array{id: string, name: string}> */
    private function ids(Server $server, string $path): array
    {
        $names = State::of($server)['names'] ?? [];
        $all = [];
        try {
            $text = (string) $this->text($server, $path);
        } catch (FileSizeTooLargeException) {
            // Said on the page; the rest of it goes on working.
            $this->tooBig = true;

            return [];
        }
        foreach (preg_split('/\r\n|\n|\r/', $text) ?: [] as $line) {
            $id = trim(explode(',', trim($line, " \t\xEF\xBB\xBF"))[0]);
            if ($id !== '' && preg_match('/^[0-9A-Za-z_-]{1,64}$/', $id) === 1) {
                $all[$id] = ['id' => $id, 'name' => $names[$id] ?? ''];
            }
        }

        return array_values($all);
    }

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'people', 'file.read', 'file.read-content');
        $line = Place::value($server, 'args');
        $admins = $request->user()->can('ext.arktools.admins', $server);
        $this->tooBig = false;
        $admin = $admins ? $this->ids($server, Place::admins($server)) : null;
        $white = $this->ids($server, Place::whitelist($server));

        return new JsonResponse([
            'edition' => Place::edition($server),
            'admins' => $admin,
            'whitelist' => $white,
            'too_big' => $this->tooBig,
            'whitelist_on' => Place::hasFlag($line, 'exclusivejoin') !== null,
            'whitelist_may' => Place::may($server, 'args', $request->user()),
            'bans' => array_reverse(array_map(fn (string $id, array $ban): array => ['id' => $id] + $ban, array_map(strval(...), array_keys($bans = State::of($server)['bans'] ?? [])), array_values($bans))),
            'state' => (new Console($server))->state(),
        ]);
    }

    public function online(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'people', 'control.console');
        $console = new Console($server);
        throw_if($console->state() !== 'running', Refused::class, 'offline');

        return new JsonResponse($console->players() + ['at' => now()->toAtomString()]);
    }

    public function person(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'people', 'control.console');
        $sent = $request->validate(['do' => ['required', 'in:kick,ban,unban'], 'id' => ['required', 'string', 'regex:'.Place::id($server)], 'name' => ['nullable', 'string', 'max:64']]);
        $console = new Console($server);
        throw_if($console->state() !== 'running', Refused::class, 'offline');
        ['do' => $do, 'id' => $id] = $sent;
        $console->say(['kick' => 'KickPlayer', 'ban' => 'BanPlayer', 'unban' => 'UnbanPlayer'][$do]." $id");
        $name = Console::line((string) ($sent['name'] ?? ''), 64);
        if ($do !== 'kick') {
            State::change($server, function (array $state) use ($do, $id, $name): array {
                if ($do === 'ban') {
                    $state['bans'][$id] = ['name' => $name, 'at' => now()->toAtomString()];
                } else {
                    unset($state['bans'][$id]);
                }

                return $state;
            });
        }
        $this->log($server, "person_$do", ['name' => $name ?: $id]);

        return new JsonResponse(['ok' => true]);
    }

    public function edit(Request $request, Server $server): JsonResponse
    {
        $list = $request->validate(['list' => ['required', 'in:admins,whitelist']])['list'];
        $this->may($request, $server, $list === 'admins' ? 'admins' : 'people', ...self::WRITES);
        $sent = $request->validate(['do' => ['required', 'in:add,remove'], 'id' => ['required', 'string', 'max:64'], 'name' => ['nullable', 'string', 'max:60']]);
        ['do' => $do, 'id' => $id] = $sent;
        // Adding takes only what the game can know; taking out takes whatever stands there.
        throw_unless(preg_match($do === 'add' ? Place::id($server) : '/^[0-9A-Za-z_-]{1,64}$/D', $id) === 1, new Refused('bad_id', 422));
        $path = $list === 'admins' ? Place::admins($server) : Place::whitelist($server);
        Refused::locked('arktools:list:'.$server->id, 30, 10, function () use ($server, $path, $do, $id): void {
            $files = new ServerFiles($server);
            try {
                $text = (string) $files->text($path, 5_000_000);
            } catch (FileSizeTooLargeException) {
                throw new Refused('too_big');
            }
            $end = str_contains($text, "\r\n") ? "\r\n" : "\n";
            $lines = preg_split('/(?<=\n)/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $is = fn (string $line): bool => strcasecmp(trim(explode(',', trim($line, " \t\r\n\xEF\xBB\xBF"))[0]), $id) === 0;
            if ($do === 'remove') {
                $lines = array_values(array_filter($lines, fn (string $line): bool => ! $is($line)));
                $new = implode('', $lines);
            } elseif (array_filter($lines, $is) !== []) {
                return;
            } else {
                $new = ($text === '' || str_ends_with($text, "\n") ? $text : $text.$end).$id.$end;
            }
            if ($new !== $text) {
                $files->folder(dirname($path));
                $files->write($path, $new);
            }
        });
        State::change($server, function (array $state) use ($do, $id, $sent): array {
            $name = Console::line((string) ($sent['name'] ?? ''), 60);
            if ($do === 'add' && $name !== '') {
                $state['names'][$id] = $name;
            }

            return $state;
        });
        State::changed($server);
        $this->log($server, "{$list}_$do", ['name' => $id]);

        return $this->index($request, $server);
    }

    public function whitelist(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'people', 'startup.update');
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        $new = Place::flag(Place::value($server, 'args'), 'exclusivejoin', null, (bool) $on);
        Place::check($server, 'args', $new, $request->user());

        return $this->answer($server, $this->change($request, $server, 'people', $on ? 'whitelist_on' : 'whitelist_off', [['type' => 'flag', 'name' => 'exclusivejoin', 'value' => null, 'bare' => (bool) $on]], $this->restart($request), false));
    }
}
