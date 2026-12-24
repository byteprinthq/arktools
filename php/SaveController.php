<?php

declare(strict_types=1);

namespace ToolsforARK;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Server;

/** Saving and wiping. */
final class SaveController
{
    use Act;

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'file.read');
        $all = (new Saves($server, new ServerFiles($server)))->all();
        // Asked for what still has files, so jobs that left nothing do not push older ways back off the list.
        $kept = Job::query()->where('server_id', $server->id)->whereIn('kind', ['wipe', 'back'])->whereIn('status', ['done', 'failed', 'cancelled'])->where('data', 'like', '%"kept":%')->latest('id')->limit(20)->cursor()
            // One at a time: each holds the names of all files it moved.
            ->filter(fn (Job $job): bool => isset($job->data['kept']))->map(fn (Job $job): array => $job->shown())->values()->all();

        return new JsonResponse([
            'files' => Saves::sorts($all), 'worlds' => array_values(array_filter($all, fn (array $f): bool => $f['kind'] === 'world' || $f['kind'] === 'copy')), 'maps' => Saves::maps($all), 'map' => Place::value($server, 'map'), 'wipes' => $kept, 'state' => (new Console($server))->state(),
            'cluster' => Cluster::of($server)?->cluster_id, 'may' => $request->user()->can('ext.arktools.wipe', $server),
            'copies' => (int) (\Pterodactyl\Facades\Extensions::settings('arktools')->get('copies') ?? 3),
            'days' => (int) (\Pterodactyl\Facades\Extensions::settings('arktools')->get('days') ?? 30),
        ]);
    }

    /** @return array{kind: string, map: string|null, people: bool} */
    private function wants(Request $request): array
    {
        $sent = $request->validate(['kind' => ['required', 'in:whole,map'], 'map' => ['nullable', 'required_if:kind,map', 'string', 'regex:/^[A-Za-z0-9_\- ]{1,64}$/D'], 'people' => ['nullable', 'boolean']]);

        return ['kind' => $sent['kind'], 'map' => $sent['map'] ?? null, 'people' => (bool) ($sent['people'] ?? false)];
    }

    public function look(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'wipe', 'file.read');
        $wants = $this->wants($request);
        $plan = Saves::plan((new Saves($server, new ServerFiles($server)))->all(), $wants['kind'], $wants['map'], $wants['people']);

        return new JsonResponse(['goes' => Saves::sorts($plan['goes']), 'stays' => Saves::sorts($plan['stays'])]);
    }

    public function wipe(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'wipe', 'file.delete', ...self::WRITES);
        $wants = $this->wants($request);
        $plan = Saves::plan((new Saves($server, new ServerFiles($server)))->all(), $wants['kind'], $wants['map'], $wants['people']);
        throw_if($plan['move'] === [], Refused::class, 'nothing');

        return $this->answer($server, $this->change($request, $server, 'wipe', 'wipe', [['type' => 'wipe'] + $wants], $this->restart($request), true,
            ['name' => $wants['kind'] === 'map' ? (string) $wants['map'] : '', 'whole' => $wants['kind'] === 'whole']));
    }

    public function back(Request $request, Server $server, int $job): JsonResponse
    {
        $this->may($request, $server, 'wipe', 'file.delete', ...self::WRITES);
        $old = Job::query()->where('server_id', $server->id)->findOrFail($job);
        throw_unless(isset($old->data['kept'], $old->data['moves']), Refused::class, 'kept_gone');

        return $this->answer($server, $this->change($request, $server, 'wipe', 'back', [['type' => 'back', 'job' => $old->id]], $this->restart($request), true));
    }

    public function forget(Request $request, Server $server, int $job): JsonResponse
    {
        $this->may($request, $server, 'wipe', 'file.delete');
        $old = Job::query()->where('server_id', $server->id)->whereIn('status', ['done', 'failed', 'cancelled'])->findOrFail($job);
        throw_if(Job::running($server) !== null, Refused::class, 'working');
        Tidy::forget($old);
        $this->log($server, 'forget');

        return new JsonResponse(['ok' => true]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', 'control.console');
        $console = new Console($server);
        throw_if($console->state() !== 'running', Refused::class, 'offline');
        $console->say('SaveWorld');
        $this->log($server, 'save');

        return new JsonResponse(['ok' => true]);
    }

    public function wild(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'wipe', 'control.console');
        $console = new Console($server);
        throw_if($console->state() !== 'running', Refused::class, 'offline');
        throw_if(Job::running($server) !== null, Refused::class, 'working');
        $console->say('DestroyWildDinos');
        usleep(500_000);
        $console->say('SaveWorld');
        $this->log($server, 'wild');

        return new JsonResponse(['ok' => true]);
    }
}
