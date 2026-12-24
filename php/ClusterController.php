<?php

declare(strict_types=1);

namespace ToolsforARK;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

final class ClusterController
{
    use Act;

    private function mine(User $user, Server $server): bool
    {
        return $user->can('ext.arktools.cluster', $server);
    }

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $user = $request->user();
        $cluster = Cluster::of($server);
        $members = [];
        foreach ($cluster?->members() ?? [] as $one) {
            $seen = $user->can('ext.arktools.view', $one);
            $members[] = [
                'uuid' => $seen ? $one->uuid : null, 'name' => $seen ? $one->name : null, 'self' => $one->id === $server->id,
                'checks' => Cluster::checks($cluster, $one, $reads = $seen && $user->can('file.read-content', $one)), 'checked' => $reads,
                'map' => $seen ? Place::value($one, 'map') : null, 'job' => $seen ? Job::running($one)?->shown() : null,
            ];
        }
        $others = [];
        if ($this->mine($user, $server)) {
            foreach (Server::query()->where('owner_id', $server->owner_id)->where('id', '!=', $server->id)->whereNotIn('id', DB::table('arktl_members')->pluck('server_id'))->orderBy('name')->limit(200)->get() as $one) {
                if ($this->mine($user, $one) && Place::fits($one) && Place::edition($one) === Place::edition($server) && Allowed::open($one)) {
                    $others[] = ['uuid' => $one->uuid, 'name' => $one->name];
                }
            }
        }

        return new JsonResponse([
            'cluster' => $cluster === null ? null : ['id' => $cluster->cluster_id, 'folder' => $cluster->folder, 'rules' => (object) $cluster->rules, 'members' => $members],
            'others' => $others, 'folders' => array_keys(Cluster::folders($server)), 'may' => $this->mine($user, $server),
            'limit' => (int) Allowed::limit($server, 'cluster', 0), 'args' => Place::may($server, 'args', $user), 'state' => (new Console($server))->state(),
        ]);
    }

    private function cluster(Server $server): Cluster
    {
        return Cluster::of($server) ?? throw new Refused('no_cluster');
    }

    /** One change at a time for all clusters of one owner. */
    private function locked(Server $server, callable $do): mixed
    {
        return Refused::locked('arktools:cluster:'.$server->owner_id, 30, 5, $do(...));
    }

    public function create(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'cluster');
        $id = $request->validate(['id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{4,40}$/D']])['id'] ?? 'ark-'.Str::lower(Str::random(12));
        $this->locked($server, function () use ($server, $id): void {
            throw_if(Cluster::of($server) !== null, Refused::class, 'in_cluster');
            $cluster = Cluster::query()->create(['owner_id' => $server->owner_id, 'cluster_id' => $id, 'rules' => array_fill_keys(array_keys(Facts::TRANSFER), true)]);
            DB::table('arktl_members')->insert(['server_id' => $server->id, 'cluster' => $cluster->id]);
        });
        $this->log($server, 'cluster_new', ['name' => $id]);

        return $this->index($request, $server);
    }

    public function add(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'cluster');
        $uuid = $request->validate(['server' => ['required', 'uuid']])['server'];
        $other = Server::query()->where('uuid', $uuid)->where('owner_id', $server->owner_id)->first();
        abort_if($other === null || ! $this->mine($request->user(), $other), 403);
        throw_unless(Place::fits($other) && Allowed::open($other), Refused::class, 'game');
        throw_if(Place::edition($other) !== Place::edition($server), Refused::class, 'edition');
        $this->locked($server, function () use ($server, $other): void {
            $cluster = $this->cluster($server);
            throw_if(Cluster::of($other) !== null, Refused::class, 'in_cluster');
            // The strictest of all of them counts, not only the one whose page is open: 0 is without a limit.
            $members = $cluster->members();
            $limit = collect([$server, $other, ...$members])->map(fn (Server $one): int => (int) Allowed::limit($one, 'cluster', 0))->filter(fn (int $one): bool => $one > 0)->min() ?? 0;
            throw_if($limit > 0 && count($members) >= $limit, new Refused('limit_cluster', 403, ['count' => $limit]));
            DB::table('arktl_members')->updateOrInsert(['server_id' => $other->id], ['cluster' => $cluster->id]);
        });
        $this->log($server, 'cluster_add', ['name' => $other->name]);

        return $this->index($request, $server);
    }

    /** Takes a server out, and its id and folder out of its start line. */
    public function remove(Request $request, Server $server, string $uuid): JsonResponse
    {
        $this->may($request, $server, 'cluster');
        $cluster = $this->cluster($server);
        $other = Server::query()->where('uuid', $uuid)->where('owner_id', $server->owner_id)->first();
        abort_if($other === null || ! $this->mine($request->user(), $other), 403);
        $cleaned = false;
        $this->locked($server, function () use ($cluster, $other): void {
            throw_if(Cluster::of($other)?->id !== $cluster->id, Refused::class, 'no_cluster');
            DB::table('arktl_members')->where('server_id', $other->id)->delete();
            DB::table('arktl_members')->where('cluster', $cluster->id)->exists() || $cluster->delete();
        });
        if (Place::may($other, 'args', $request->user())) {
            $line = Place::value($other, 'args');
            $new = Place::flag(Place::flag($line, 'clusterid', null), 'ClusterDirOverride', null);
            if ($new !== $line) {
                Place::write($other, 'args', $new, $request->user());
                State::changed($other);
            }
            $cleaned = true;
        }
        $this->log($server, 'cluster_remove', ['name' => $other->name]);
        $answer = $this->index($request, $server);

        return $answer->setData(['cleaned' => $cleaned] + (array) $answer->getData(true));
    }

    public function update(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'cluster');
        $sent = $request->validate(['rules' => ['required', 'array'], 'rules.*' => ['boolean'], 'folder' => ['nullable', 'string', 'max:190']]);
        $cluster = $this->cluster($server);
        $folder = $sent['folder'] ?? null;
        throw_if($folder !== null && $folder !== $cluster->folder && ! isset(Cluster::folders($server)[$folder]), new Refused('folder', 422));
        // Everybody in the cluster reads this, so it takes the right on all of them.
        foreach ($cluster->members() as $one) {
            abort_unless($this->mine($request->user(), $one), 403);
        }
        $cluster->rules = array_map(boolval(...), array_intersect_key($sent['rules'], Facts::TRANSFER)) + $cluster->rules;
        $cluster->folder = $folder;
        $cluster->save();
        $this->log($server, 'cluster_rules');

        return $this->index($request, $server);
    }

    /** Writes id, folder and transfer rules on every member. */
    public function apply(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'cluster');
        $cluster = $this->cluster($server);
        $restart = $this->restart($request);
        $done = [];
        foreach ($cluster->members() as $one) {
            $seen = $request->user()->can('ext.arktools.view', $one);
            $why = null;
            try {
                $may = $this->mine($request->user(), $one) && Allowed::open($one) && Place::fits($one);
                if (! $may || ! Place::may($one, 'args', $request->user())) {
                    throw new Refused('right');
                }
                Place::check($one, 'args', array_reduce($cluster->work(), fn (string $line, array $do): string => $do['type'] === 'flag' ? Place::flag($line, $do['name'], $do['value'], $do['bare'] ?? false) : $line, Place::value($one, 'args')), $request->user());
                $job = $this->change($request, $one, 'cluster', 'cluster', $cluster->work(), $restart, true, ['name' => $cluster->cluster_id]);
                $why = $job?->status === 'failed' ? $job->note : null;
            } catch (Refused $problem) {
                $why = $problem->getMessage();
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
                $why = 'right';
            }
            $done[] = ['name' => $seen ? $one->name : null, 'why' => $why];
        }

        return new JsonResponse(['done' => $done]);
    }
}
