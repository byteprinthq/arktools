<?php

declare(strict_types=1);

namespace ToolsforARK;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Whether a server runs ARK, which of the two, and where on it things lie. */
final class Place
{
    public const string SAVES = 'ShooterGame/Saved/SavedArks';

    public static function fits(Server $server): bool
    {
        $egg = $server->egg;
        $chosen = array_filter(array_map(fn (mixed $name): string => mb_strtolower(trim((string) $name)), (array) (Extensions::settings('arktools')->get('eggs') ?? [])));
        if ($chosen !== []) {
            return in_array(mb_strtolower($egg->name), $chosen, true);
        }
        $marks = array_map(mb_strtolower(...), [...(array) $egg->inherit_features, ...$egg->tags->map(fn ($tag): string => $tag->slug)->all()]);

        return array_intersect(['ark', 'ark-se', 'ark-sa'], $marks) !== [] || self::reads($server->startup, $egg->name);
    }

    public static function reads(string $startup, string $egg): bool
    {
        // PixARK and other games are built on the same program but are not this game.
        return preg_match('/pix\s?ark/i', $egg) !== 1
            && (preg_match('/ShooterGameServer|ArkAscendedServer/', $startup) === 1 || preg_match('/\bark\b[:\s-]*survival/i', $egg) === 1);
    }

    /** "se" (Evolved) or "sa" (Ascended). */
    public static function edition(Server $server): string
    {
        return preg_match('/ArkAscended/i', $server->startup) === 1 || preg_match('/ascended/i', $server->egg->name) === 1 ? 'sa' : 'se';
    }

    /** The folder of the program differs: Ascended is the Windows program. */
    public static function platform(Server $server): string
    {
        return self::edition($server) === 'sa' || str_contains($server->startup, 'Win64') ? 'Win64' : 'Linux';
    }

    public static function ini(Server $server, string $which): string
    {
        return 'ShooterGame/Saved/Config/'.(self::platform($server) === 'Win64' ? 'WindowsServer' : 'LinuxServer').($which === 'user' ? '/GameUserSettings.ini' : '/Game.ini');
    }

    public static function admins(Server $server): string
    {
        return 'ShooterGame/Saved/'.(self::edition($server) === 'sa' ? 'AllowedCheaterAccountIDs.txt' : 'AllowedCheaterSteamIDs.txt');
    }

    public static function whitelist(Server $server): string
    {
        return 'ShooterGame/Binaries/'.self::platform($server).'/PlayersExclusiveJoinList.txt';
    }

    /** What an account id looks like: Steam 17 digits or Epic 19 on Evolved, 32 signs on Ascended. */
    public static function id(Server $server): string
    {
        return self::edition($server) === 'sa' ? '/^[0-9a-f]{32}$/Di' : '/^(\d{17}|\d{19})$/D';
    }

    /** What is in the variable of the egg with one of these names. */
    public static function variable(Server $server, string $what): ?EggVariable
    {
        $names = match ($what) {
            'map' => ['SERVER_MAP'],
            'mods' => self::edition($server) === 'sa' ? ['MOD_IDS'] : ['MOD_ID'],
            'args' => self::edition($server) === 'sa' ? ['ARGS_FLAGS'] : ['ARGS'],
            'admin' => ['ARK_ADMIN_PASSWORD'],
            'players' => ['MAX_PLAYERS'],
        };

        return $server->resolvedVariables()->first(fn (EggVariable $one): bool => in_array($one->env_variable, $names, true)
            && preg_match('/\b'.preg_quote($one->env_variable, '/').'\b/', $server->startup) === 1);
    }

    public static function value(Server $server, string $what): string
    {
        return (string) (self::variable($server, $what)?->server_value ?? '');
    }

    /** May this person change this variable of this server? */
    public static function may(Server $server, string $what, ?User $user): bool
    {
        $variable = self::variable($server, $what);

        return $variable !== null && $user !== null && $user->can('startup.update', $server) && ($variable->user_editable || $user->root_admin);
    }

    /** Refuses what the egg would refuse, before anything is stopped. */
    public static function check(Server $server, string $what, string $value, ?User $user): EggVariable
    {
        $variable = self::variable($server, $what) ?? throw new Refused('no_variable', 422, ['name' => $what]);
        throw_unless(self::may($server, $what, $user), new Refused('fixed', 403, ['name' => $variable->name]));
        $problem = Validator::make(['value' => $value], ['value' => $variable->rules]);
        throw_if($problem->fails(), new Refused('variable', 422, ['name' => $variable->name]));

        return $variable;
    }

    public static function write(Server $server, string $what, string $value, ?User $user): void
    {
        $variable = self::check($server, $what, $value, $user);
        app(UpdatesServerVariable::class)->update($server, $variable->id, $value);
    }

    /** A start line with the flag -name=value set, changed or taken away (null). Other words stay as they are. */
    public static function flag(string $line, string $name, ?string $value, bool $bare = false): string
    {
        $words = preg_split('/\s+/', trim($line), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $at = null;
        foreach ($words as $place => $word) {
            if (preg_match('/^-'.preg_quote($name, '/').'(=|$)/i', $word) === 1) {
                $at ??= $place;
                unset($words[$place]);
            }
        }
        $new = $value !== null ? "-$name=$value" : ($bare ? "-$name" : null);
        if ($new !== null) {
            $words[$at ?? (count($words) === 0 ? 0 : max(array_keys($words)) + 1)] = $new;
            ksort($words);
        }

        return implode(' ', $words);
    }

    public static function hasFlag(string $line, string $name): ?string
    {
        return preg_match('/(?:^|\s)-'.preg_quote($name, '/').'(?:=(\S*))?(?=\s|$)/i', $line, $part) === 1 ? ($part[1] ?? '') : null;
    }
}
