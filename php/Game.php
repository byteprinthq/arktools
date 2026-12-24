<?php

declare(strict_types=1);

namespace ToolsforARK;

use Pterodactyl\Models\User;

/** What is said to the players, in the language of the person it is said for. */
final class Game
{
    public static function words(?User $user, string $key): string
    {
        return (string) trans("ext-arktools::ui.$key", [], $user?->language ?: config('app.locale'));
    }
}
