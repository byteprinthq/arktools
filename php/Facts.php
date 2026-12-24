<?php

declare(strict_types=1);

namespace ToolsforARK;

/**
 * What the game calls things. From https://ark.wiki.gg/wiki/Server_configuration and /wiki/Console_commands, read 2026-12-23.
 */
final class Facts
{
    /** The names the start command takes. */
    public const array MAPS = [
        'se' => [
            'TheIsland' => 'The Island', 'TheCenter' => 'The Center', 'ScorchedEarth_P' => 'Scorched Earth', 'Ragnarok' => 'Ragnarok', 'Aberration_P' => 'Aberration',
            'Extinction' => 'Extinction', 'Valguero_P' => 'Valguero', 'Genesis' => 'Genesis: Part 1', 'CrystalIsles' => 'Crystal Isles', 'Gen2' => 'Genesis: Part 2',
            'LostIsland' => 'Lost Island', 'Fjordur' => 'Fjordur', 'Aquatica' => 'Aquatica',
        ],
        'sa' => [
            'TheIsland_WP' => 'The Island', 'TheCenter_WP' => 'The Center', 'ScorchedEarth_WP' => 'Scorched Earth', 'Ragnarok_WP' => 'Ragnarok',
            'Aberration_WP' => 'Aberration', 'Extinction_WP' => 'Extinction', 'Valguero_WP' => 'Valguero', 'Genesis_WP' => 'Genesis: Part 1',
            'Astraeos_WP' => 'Astraeos', 'LostColony_WP' => 'Lost Colony', 'Dragontopia_WP' => 'Dragontopia',
        ],
    ];

    private const string SERVER = 'ServerSettings';

    private const string MODE = '/Script/ShooterGame.ShooterGameMode';

    /** name => [file, section, key]. 1.0 is what the game does by itself. */
    public const array RATES = [
        'xp' => ['user', self::SERVER, 'XPMultiplier'],
        'taming' => ['user', self::SERVER, 'TamingSpeedMultiplier'],
        'harvest' => ['user', self::SERVER, 'HarvestAmountMultiplier'],
        'mating' => ['game', self::MODE, 'MatingIntervalMultiplier'],
        'hatch' => ['game', self::MODE, 'EggHatchSpeedMultiplier'],
        'mature' => ['game', self::MODE, 'BabyMatureSpeedMultiplier'],
        'cuddle' => ['game', self::MODE, 'BabyCuddleIntervalMultiplier'],
    ];

    /** A rate a preset does not name stays as it is. For mating and cuddle a smaller number means a shorter wait. */
    public const array PRESETS = [
        'official' => ['xp' => '1.0', 'taming' => '1.0', 'harvest' => '1.0', 'mating' => '1.0', 'hatch' => '1.0', 'mature' => '1.0', 'cuddle' => '1.0'],
        'gentle' => ['xp' => '2.0', 'taming' => '3.0', 'harvest' => '2.0', 'mating' => '0.5', 'hatch' => '5.0', 'mature' => '5.0', 'cuddle' => '0.5'],
        'fast' => ['xp' => '5.0', 'taming' => '8.0', 'harvest' => '4.0', 'mating' => '0.25', 'hatch' => '15.0', 'mature' => '15.0', 'cuddle' => '0.25'],
        'breeding' => ['mating' => '0.2', 'hatch' => '10.0', 'mature' => '10.0', 'cuddle' => '0.2'],
    ];

    /** The options of the transfer between servers, in [ServerSettings]. */
    public const array TRANSFER = [
        'take_survivors' => 'PreventUploadSurvivors', 'bring_survivors' => 'PreventDownloadSurvivors',
        'take_items' => 'PreventUploadItems', 'bring_items' => 'PreventDownloadItems',
        'take_creatures' => 'PreventUploadDinos', 'bring_creatures' => 'PreventDownloadDinos',
    ];
}
