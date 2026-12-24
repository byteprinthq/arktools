<?php

declare(strict_types=1);

namespace ToolsforARK;

use Pterodactyl\Models\Server;

/** What Zrzur Bot is told, when it is there. Without it nothing happens. */
final class Tell
{
    /** @param array<string, string> $words */
    public static function about(string $kind, Server $server, array $words = []): void
    {
        // Telling must never get in the way of what was done.
        rescue(function () use ($kind, $server, $words): void {
            $words = ['server' => $server->name] + $words;
            $url = url("/server/{$server->uuidShort}/arktools");
            Zrzur::event($kind, $server, $words, $url);
            Zrzur::person($server->user, $kind, $words, $url);
        });
    }
}
