<?php

declare(strict_types=1);

namespace ToolsforARK;

use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

/** The console of the server. The usual eggs hand what is typed there to the game (RCON) and show what it answers. */
final readonly class Console
{
    public function __construct(private Server $server) {}

    /** @return array{state: string, uptime: int|null} */
    public function status(): array
    {
        $all = (array) json_decode((string) json_encode(Daemon::server($this->server)->details()), true);
        $state = $all['state'] ?? null;
        // Files move only while it is off, so an answer without a state must never count as "off".
        throw_unless(is_string($state) && $state !== '', \RuntimeException::class, 'The node did not say how the server is.');

        return ['state' => $state, 'uptime' => isset($all['utilization']['uptime']) ? (int) $all['utilization']['uptime'] : null];
    }

    public function state(): string
    {
        return $this->status()['state'];
    }

    public function say(string $command): void
    {
        try {
            Daemon::server($this->server)->commands($command);
        } catch (DaemonConnectionException $problem) {
            throw $problem->getStatusCode() === 502 ? new Refused('offline') : $problem;
        }
    }

    /** A sentence for everybody in the game. One line, whatever was typed. */
    public function tell(string $text): void
    {
        $text = self::line($text);
        $text === '' || $this->say("ServerChat $text");
    }

    public static function line(string $text, int $most = 200): string
    {
        return mb_substr(trim((string) preg_replace('/[\p{C}\p{Zl}\p{Zp}]+/u', ' ', $text)), 0, $most);
    }

    /**
     * Who is on. The exact form of the game's answer is not documented; what is read here is "0. Name, id". Anything else is shown as it came.
     *
     * @return array{players: list<array{id: string, name: string}>|null, said: list<string>}
     */
    public function players(int $seconds = 7): array
    {
        return Refused::locked('arktools:ask:'.$this->server->id, $seconds + 10, $seconds + 4, function () use ($seconds): array {
            $before = $this->lines();
            $this->say('ListPlayers');
            $until = microtime(true) + $seconds;
            $fresh = [];
            do {
                usleep(350_000);
                $after = $this->lines();
                $fresh = self::fresh($before, $after);
                $found = self::read($fresh);
                if ($found !== null) {
                    return ['players' => $found, 'said' => []];
                }
            } while (microtime(true) < $until);

            return ['players' => null, 'said' => array_slice(array_values(array_filter($fresh, fn (string $line): bool => trim($line) !== 'ListPlayers')), -8)];
        });
    }

    /** @param list<string> $lines @return list<array{id: string, name: string}>|null null: no answer we know */
    public static function read(array $lines): ?array
    {
        $found = [];
        $none = false;
        foreach ($lines as $line) {
            if (preg_match('/^\s*\d+\.\s(.+),\s*(\d{17}|\d{19}|[0-9a-f]{32})\s*$/iu', $line, $part) === 1) {
                $found[$part[2]] = ['id' => $part[2], 'name' => self::line($part[1], 64)];
            } elseif (preg_match('/no players connected/i', $line) === 1) {
                $none = true;
            }
        }

        return $found !== [] ? array_values($found) : ($none ? [] : null);
    }

    /** What came after the first look: the last lines seen before are looked for in the new ones. */
    public static function fresh(array $before, array $after): array
    {
        for ($take = min(count($before), count($after)); $take > 0; $take--) {
            if (array_slice($before, -$take) === array_slice($after, 0, $take)) {
                return array_slice($after, $take);
            }
        }

        return $after;
    }

    /** @return list<string> */
    private function lines(): array
    {
        return array_values(array_map(
            fn (mixed $line): string => rtrim((string) preg_replace('/\e\[[\d;?]*[A-Za-z]|\r/', '', (string) $line)),
            Daemon::server($this->server)->logs(100),
        ));
    }
}
