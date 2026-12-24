<?php

declare(strict_types=1);

namespace ToolsforARK;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/** What the panel remembers about one server: when something changed that needs a restart, names of mods and people, bans made here. */
final class State
{
    /** @return array{names?: array<string, string>, bans?: array<string, array{name: string, at: string}>} */
    public static function of(Server $server): array
    {
        return (array) json_decode((string) DB::table('arktl_state')->where('server_id', $server->id)->value('data'), true);
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $change */
    public static function change(Server $server, callable $change): void
    {
        Refused::locked('arktools:state:'.$server->id, 10, 5, function () use ($server, $change): void {
            DB::table('arktl_state')->updateOrInsert(['server_id' => $server->id], ['data' => json_encode($change(self::of($server)), JSON_THROW_ON_ERROR)]);
        });
    }

    public static function changed(Server $server): void
    {
        DB::table('arktl_state')->updateOrInsert(['server_id' => $server->id], ['changed_at' => now()]
            + (DB::table('arktl_state')->where('server_id', $server->id)->exists() ? [] : ['data' => '{}']));
    }

    /** Whether something changed here after the running server started. */
    public static function needsRestart(Server $server, ?int $uptime): bool
    {
        $at = DB::table('arktl_state')->where('server_id', $server->id)->value('changed_at');

        return $at !== null && $uptime !== null && \Carbon\Carbon::parse($at, config('app.timezone'))->getTimestamp() > time() - intdiv($uptime, 1000);
    }
}
