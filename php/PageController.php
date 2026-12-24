<?php

declare(strict_types=1);

namespace ToolsforARK;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Server;

/** Overview, map, mods, rates and events, restart. */
final class PageController
{
    use Act;

    public function here(Request $request, Server $server): JsonResponse
    {
        return new JsonResponse(['fits' => $request->user()->can('ext.arktools.view', $server) && Place::fits($server)]);
    }

    public function overview(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $status = (new Console($server))->status();
        $edition = Place::edition($server);
        $map = Place::value($server, 'map');
        $mods = self::ids(Place::value($server, 'mods'));
        $reads = $request->user()->can('file.read', $server) && $request->user()->can('file.read-content', $server);
        $warnings = [];
        $admin = Place::variable($server, 'admin');
        if ($admin !== null) {
            $word = (string) $admin->server_value;
            if ($word === '' || strcasecmp($word, 'PleaseChangeMe') === 0 || strlen($word) < 8) {
                $warnings[] = ['code' => $word === '' ? 'no_password' : 'weak_password'];
            }
        }
        $args = Place::value($server, 'args');
        if (preg_match_all('/\?('.implode('|', array_column(Facts::RATES, 2)).')=/i', $server->startupCommand(), $found) > 0) {
            $warnings[] = ['code' => 'rate_in_start', 'name' => implode(', ', array_unique($found[1]))];
        }
        if ($reads) {
            if (Place::hasFlag($args, 'exclusivejoin') !== null && trim((string) $this->text($server, Place::whitelist($server))) === '') {
                $warnings[] = ['code' => 'whitelist_empty'];
            }
            if ($edition === 'se' && ($ini = Ini::get((string) $this->text($server, Place::ini($server, 'user')), 'ServerSettings', 'ActiveMods')) !== null && self::ids($ini) !== $mods) {
                $warnings[] = ['code' => 'mods_differ'];
            }
        }
        $cluster = Cluster::of($server);
        if ($cluster !== null && Cluster::checks($cluster, $server, $reads) !== []) {
            $warnings[] = ['code' => 'cluster'];
        }
        $end = self::event($server);
        if ($end !== null && $end->status === 'waiting' && $end->note !== null) {
            $warnings[] = ['code' => 'event_stuck', 'name' => $end->note];
        }
        if (State::needsRestart($server, $status['uptime']) && $status['state'] !== 'offline') {
            array_unshift($warnings, ['code' => 'needs_restart']);
        }

        return new JsonResponse([
            'edition' => $edition, 'state' => $status['state'], 'uptime' => $status['uptime'],
            'map' => ['name' => $map, 'title' => Facts::MAPS[$edition][$map] ?? null, 'known' => Place::variable($server, 'map') !== null],
            'mods' => count($mods), 'slots' => Place::value($server, 'players'), 'cluster' => $cluster?->cluster_id, 'warnings' => $warnings,
            'job' => Job::running($server)?->shown(), 'event' => self::event($server)?->shown(),
            'history' => Job::query()->where('server_id', $server->id)->where('status', '!=', 'running')->where('status', '!=', 'waiting')->latest('id')->limit(5)->cursor()->map(fn (Job $job): array => $job->shown())->values()->all(),
        ]);
    }

    /** Morning, noon, evening or night, while the server runs. */
    public function time(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', 'control.console');
        $time = $request->validate(['time' => ['required', 'in:06:00,12:00,18:00,00:00']])['time'];
        $console = new Console($server);
        throw_if($console->state() !== 'running', Refused::class, 'offline');
        $console->say("SetTimeOfDay $time:00");
        $this->log($server, 'time', ['name' => $time]);

        return new JsonResponse(['ok' => true]);
    }

    public function map(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $edition = Place::edition($server);
        $worlds = $request->user()->can('file.read', $server) ? Saves::maps((new Saves($server, new ServerFiles($server)))->all()) : [];

        return new JsonResponse([
            'edition' => $edition, 'current' => Place::value($server, 'map'), 'maps' => Facts::MAPS[$edition], 'worlds' => $worlds,
            'may' => $request->user()->can('ext.arktools.settings', $server) && Place::may($server, 'map', $request->user()),
            'has' => Place::variable($server, 'map') !== null, 'mods' => Place::variable($server, 'mods') !== null, 'state' => (new Console($server))->state(),
        ]);
    }

    public function chooseMap(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'settings', 'startup.update');
        $sent = $request->validate(['map' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{1,64}$/D'], 'mod' => ['nullable', 'string', 'regex:/^\d{4,12}$/D']]);
        Place::check($server, 'map', $sent['map'], $request->user());
        $do = [['type' => 'var', 'what' => 'map', 'value' => $sent['map']]];
        $files = false;
        if (($sent['mod'] ?? null) !== null) {
            $mods = self::ids(Place::value($server, 'mods'));
            if (! in_array($sent['mod'], $mods, true)) {
                $this->limit($server, count($mods) + 1, count($mods));
                [$more, $files] = $this->writeMods($request, $server, [...$mods, $sent['mod']]);
                array_push($do, ...$more);
            }
        }

        return $this->answer($server, $this->change($request, $server, 'settings', 'map', $do, $this->restart($request), $files, ['name' => $sent['map']]));
    }

    /** @return list<string> */
    public static function ids(string $list): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), explode(',', $list)), fn (string $id): bool => preg_match('/^\d{1,12}$/', $id) === 1)));
    }

    public function mods(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $edition = Place::edition($server);
        $ids = self::ids(Place::value($server, 'mods'));
        $state = State::of($server);
        $names = ($state['mod_names'] ?? []) + ($state['names'] ?? []);
        $ini = null;
        if ($edition === 'se' && $request->user()->can('file.read-content', $server)) {
            $said = Ini::get((string) $this->text($server, Place::ini($server, 'user')), 'ServerSettings', 'ActiveMods');
            $ini = $said === null ? null : self::ids($said);
        }

        return new JsonResponse([
            'edition' => $edition, 'has' => Place::variable($server, 'mods') !== null,
            'mods' => array_map(fn (string $id): array => ['id' => $id, 'name' => $names[$id] ?? ''], $ids),
            'ini' => $ini !== null && $ini !== $ids ? $ini : null,
            'may' => $request->user()->can('ext.arktools.settings', $server) && Place::may($server, 'mods', $request->user()),
            'limit' => (int) Allowed::limit($server, 'mods', 0), 'state' => (new Console($server))->state(),
        ]);
    }

    public function saveMods(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'settings', 'startup.update');
        $sent = $request->validate([
            'mods' => ['present', 'array', 'list', 'max:100'], 'mods.*.id' => ['required', 'string', 'regex:/^\d{1,12}$/D', 'distinct'],
            'mods.*.name' => ['nullable', 'string', 'max:60'],
        ]);
        $ids = array_column($sent['mods'], 'id');
        $had = self::ids(Place::value($server, 'mods'));
        $this->limit($server, count($ids), count($had));
        [$do, $files] = $this->writeMods($request, $server, $ids);
        $job = $this->change($request, $server, 'settings', 'mods', $do, $this->restart($request), $files, ['name' => (string) count($ids)]);
        State::change($server, function (array $state) use ($sent): array {
            // Its own place: "names" are the notes about admins and the whitelist.
            $state['mod_names'] = [];
            $state['names'] = array_diff_key($state['names'] ?? [], array_column($sent['mods'], 'id', 'id'));
            foreach ($sent['mods'] as $mod) {
                if (($name = Console::line((string) ($mod['name'] ?? ''), 60)) !== '') {
                    $state['mod_names'][$mod['id']] = $name;
                }
            }

            return $state;
        });

        return $this->answer($server, $job);
    }

    private function limit(Server $server, int $want, int $had): void
    {
        $limit = (int) Allowed::limit($server, 'mods', 0);
        throw_if($limit > 0 && $want > $limit && $want > $had, new Refused('limit_mods', 403, ['count' => $limit]));
    }

    /** The egg's variable, and on Evolved also ActiveMods in the file when the file already names mods. @return array{0: list<array<string, mixed>>, 1: bool} */
    private function writeMods(Request $request, Server $server, array $ids): array
    {
        $value = implode(',', $ids);
        Place::check($server, 'mods', $value, $request->user());
        $do = [['type' => 'var', 'what' => 'mods', 'value' => $value]];
        $files = false;
        if (Place::edition($server) === 'se' && Ini::get((string) $this->text($server, Place::ini($server, 'user')), 'ServerSettings', 'ActiveMods') !== null) {
            $do[] = ['type' => 'ini', 'which' => 'user', 'section' => 'ServerSettings', 'key' => 'ActiveMods', 'value' => $value === '' ? null : $value];
            $files = true;
        }

        return [$do, $files];
    }

    public static function event(Server $server): ?Job
    {
        return Job::query()->where('server_id', $server->id)->where('kind', 'event_end')->whereIn('status', ['waiting', 'running'])->first();
    }

    public function rates(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'file.read', 'file.read-content');
        $texts = ['user' => (string) $this->text($server, Place::ini($server, 'user')), 'game' => (string) $this->text($server, Place::ini($server, 'game'))];
        $line = $server->startupCommand();
        $rates = [];
        foreach (Facts::RATES as $name => [$which, $section, $key]) {
            $rates[] = ['name' => $name, 'now' => Ini::get($texts[$which], $section, $key), 'start' => preg_match('/\?'.$key.'=([\d.]+)/i', $line, $part) === 1 ? $part[1] : null, 'key' => $key];
        }
        $event = self::event($server);

        return new JsonResponse([
            'rates' => $rates, 'presets' => Facts::PRESETS, 'event' => $event?->shown(), 'events' => (bool) Allowed::limit($server, 'events', true),
            'may' => $request->user()->can('ext.arktools.settings', $server), 'state' => (new Console($server))->state(),
        ]);
    }

    public function saveRates(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'settings');
        $sent = $request->validate(['values' => ['required', 'array', 'min:1'], 'values.*' => ['required', 'numeric', 'regex:/^\d{1,4}(\.\d{1,3})?$/D', 'between:0.01,1000'], 'hours' => ['nullable', 'integer', 'between:1,336']]);
        $restart = $this->restart($request);
        $do = [];
        foreach ($sent['values'] as $name => $value) {
            [$which, $section, $key] = Facts::RATES[$name] ?? throw new Refused('unknown', 422, ['name' => (string) $name]);
            $do[] = ['type' => 'ini', 'which' => $which, 'section' => $section, 'key' => $key, 'value' => (string) $value];
        }
        if (empty($sent['hours'])) {
            // A value set for good while an event runs would be turned back with it.
            throw_if(self::event($server) !== null, Refused::class, 'event_runs');

            return $this->answer($server, $this->change($request, $server, 'settings', 'rates', $do, $restart, true));
        }
        throw_unless((bool) Allowed::limit($server, 'events', true), new Refused('no_events', 403));
        foreach ([...self::WRITES, ...self::RUNNING] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }

        return Refused::locked('arktools:event:'.$server->id, 60, 5, function () use ($request, $server, $sent, $do, $restart): JsonResponse {
            throw_if(self::event($server) !== null, Refused::class, 'event_runs');
            throw_if(Job::running($server) !== null, Refused::class, 'working');
            // Everything is looked at before the first job is made.
            $state = (new Console($server))->state();
            throw_if($state !== 'offline' && $restart === null, Refused::class, 'restart_needed');
            throw_if(in_array($state, ['starting', 'stopping'], true), Refused::class, 'moving');
            $hours = (int) $sent['hours'];
            $end = Jobs::later($server, $request->user(), 'event_end', now()->addHours($hours), [
                'do' => [], 'rights' => ['ext.arktools.settings', ...self::WRITES, ...self::RUNNING], 'about' => ['hours' => $hours],
            ] + ($restart ?? ['minutes' => [5, 1], 'message' => '']));
            try {
                $job = $this->change($request, $server, 'settings', 'event', $do, $restart, true, ['name' => (string) $hours], ['end' => $end->id]);
            } catch (\Throwable $problem) {
                $end->delete();
                throw $problem;
            }

            return $this->answer($server, $job);
        });
    }

    public function endEvent(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'settings', 'control.console');
        $end = self::event($server) ?? throw new Refused('no_event');
        throw_if($end->status !== 'waiting', Refused::class, 'working');
        $restart = $this->restart($request);
        $end->due_at = now();
        // Who ends it now is who it is done for from here on.
        $end->user_id = $request->user()->id;
        $end->data = ($restart ?? []) + $end->data;
        $end->save();
        Jobs::tick();
        $end->refresh();

        // Still waiting: the server is coming up or busy, and it is done as soon as it can be.
        return $end->status === 'waiting' ? $this->answer($server, null, ['later' => true]) : $this->answer($server, $end);
    }

    /** The values of the event stay for good. */
    public function keepEvent(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'settings');
        $end = self::event($server) ?? throw new Refused('no_event');
        Jobs::cancel($server, $end);
        $this->log($server, 'event_kept');

        return new JsonResponse(['ok' => true]);
    }

    public function restartNow(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', ...self::RUNNING);
        throw_if((new Console($server))->state() === 'offline', Refused::class, 'offline');

        return $this->answer($server, Jobs::begin($server, $request->user(), 'restart', [
            'do' => [], 'rights' => ['ext.arktools.restart', ...self::RUNNING],
        ] + ($this->restart($request) ?? [])));
    }

    public function job(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');

        return new JsonResponse(['job' => Job::running($server)?->shown(), 'last' => Job::query()->where('server_id', $server->id)->whereIn('status', ['done', 'failed', 'cancelled'])->latest('updated_at')->latest('id')->first()?->shown()]);
    }

    public function cancel(Request $request, Server $server, int $job): JsonResponse
    {
        $found = Job::query()->where('server_id', $server->id)->findOrFail($job);
        $this->may($request, $server, match ($found->kind) {
            'wipe', 'back' => 'wipe',
            'restart' => 'restart',
            'cluster' => 'cluster',
            default => 'settings',
        });
        // The end of an event is let go with "keep", which says what that means.
        throw_if($found->kind === 'event_end' && $found->status === 'waiting', Refused::class, 'late');
        // The extension's right alone does not call off what somebody else was allowed to start.
        foreach ($found->data['rights'] ?? [] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
        Jobs::cancel($server, $found);
        $this->log($server, 'cancel');

        return new JsonResponse(['ok' => true]);
    }
}
