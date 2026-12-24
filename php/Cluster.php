<?php

declare(strict_types=1);

namespace ToolsforARK;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/**
 * Several servers of one owner that players can travel between. The game does the travelling; it needs the same id and one folder all of them
 * read and write, which only an administrator can give them (a mount of the panel).
 *
 * @property int $id
 * @property int $owner_id
 * @property string $cluster_id
 * @property string|null $folder
 * @property array<string, bool> $rules
 */
final class Cluster extends Model
{
    protected $table = 'arktl_clusters';

    protected $guarded = [];

    protected $casts = ['rules' => 'array'];

    public static function of(Server $server): ?self
    {
        $id = DB::table('arktl_members')->where('server_id', $server->id)->value('cluster');
        $found = $id === null ? null : self::query()->find($id);
        if ($found !== null && $found->owner_id !== $server->owner_id) {
            // The server changed hands: it is not part of the old owner's cluster any more.
            DB::table('arktl_members')->where('server_id', $server->id)->delete();

            return null;
        }

        return $found;
    }

    /** @return list<Server> */
    public function members(): array
    {
        return Server::query()->whereIn('id', DB::table('arktl_members')->where('cluster', $this->id)->pluck('server_id'))
            ->where('owner_id', $this->owner_id)->orderBy('name')->get()->all();
    }

    /** What the panel allows this server to have, as folders it can write. @return array<string, int> target => mount */
    public static function folders(Server $server): array
    {
        $all = [];
        foreach ($server->mounts()->get() as $mount) {
            if (! $mount->read_only && preg_match('~^/[\w./-]+$~', $mount->target) === 1) {
                $all[$mount->target] = $mount->id;
            }
        }

        return $all;
    }

    /** What is in the way for one server. @return list<string> */
    public static function checks(self $cluster, Server $server, bool $reads): array
    {
        $wrong = [];
        $members = $cluster->members();
        $first = $members[0] ?? $server;
        if (Place::edition($server) !== Place::edition($first)) {
            $wrong[] = 'edition';
        }
        if (count($members) < 2) {
            $wrong[] = 'alone';
        }
        $line = Place::value($server, 'args');
        if (Place::hasFlag($line, 'clusterid') !== $cluster->cluster_id) {
            $wrong[] = 'id';
        }
        if ($cluster->folder === null) {
            $wrong[] = 'no_folder';
        } else {
            $mine = self::folders($server)[$cluster->folder] ?? null;
            $shared = $mine !== null;
            foreach ($members as $other) {
                $shared = $shared && $other->node_id === $server->node_id && (self::folders($other)[$cluster->folder] ?? null) === $mine;
            }
            if (! $shared) {
                $wrong[] = 'not_shared';
            } elseif (Place::hasFlag($line, 'ClusterDirOverride') !== $cluster->folder) {
                $wrong[] = 'folder';
            }
        }
        if (PageController::ids(Place::value($server, 'mods')) !== PageController::ids(Place::value($first, 'mods'))) {
            $wrong[] = 'mods';
        }
        // The game reads all of this when it starts. Only a running server can lag behind.
        $status = rescue(fn (): array => (new Console($server))->status(), null, false);
        if ($status !== null && $status['state'] !== 'offline' && State::needsRestart($server, $status['uptime'])) {
            $wrong[] = 'restart';
        }
        if ($reads) {
            $text = (string) (new ServerFiles($server))->text(Place::ini($server, 'user'), 5_000_000);
            foreach (self::ini($cluster->rules) as $key => $value) {
                if (strcasecmp((string) Ini::get($text, 'ServerSettings', $key), $value) !== 0) {
                    $wrong[] = 'rules';
                    break;
                }
            }
        }

        return $wrong;
    }

    /** @param array<string, bool> $rules what is allowed @return array<string, string> key => True or False */
    public static function ini(array $rules): array
    {
        $all = ['noTributeDownloads' => ($rules['bring_survivors'] ?? true) || ($rules['bring_items'] ?? true) || ($rules['bring_creatures'] ?? true) ? 'False' : 'True'];
        foreach (Facts::TRANSFER as $rule => $key) {
            $all[$key] = ($rules[$rule] ?? true) ? 'False' : 'True';
        }

        return $all;
    }

    /** What makes one server a member. @return list<array<string, mixed>> */
    public function work(): array
    {
        $do = [
            ['type' => 'flag', 'name' => 'clusterid', 'value' => $this->cluster_id],
            ['type' => 'flag', 'name' => 'ClusterDirOverride', 'value' => $this->folder],
            ['type' => 'flag', 'name' => 'NoTransferFromFiltering', 'value' => null, 'bare' => true],
        ];
        foreach (self::ini($this->rules) as $key => $value) {
            $do[] = ['type' => 'ini', 'which' => 'user', 'section' => 'ServerSettings', 'key' => $key, 'value' => $value];
        }

        return $do;
    }
}
