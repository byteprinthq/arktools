<?php

declare(strict_types=1);

namespace ToolsforARK;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class ToolsforARKProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $say = fn (string $key): string => (string) trans("ext-arktools::settings.$key");
        $this->registerPermissions($say('rights'), array_combine(
            $all = ['view', 'settings', 'people', 'admins', 'wipe', 'cluster', 'restart'],
            array_map(fn (string $right): string => $say("right_$right"), $all),
        ));
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('eggs', 'eggs', [])->list(['max:191'], 100)->label($say('eggs'))->help($say('eggs_help')),
            Setting::make('copies', 'copies', 3, ['integer', 'between:1,20'])->field('number')->label($say('copies'))->help($say('copies_help')),
            Setting::make('days', 'days', 30, ['integer', 'between:1,365'])->field('number')->label($say('days'))->help($say('days_help')),
        ]));
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // The menu of every server asks this: it goes along with the panel's own answer.
        Along::with($this->id(), fn (User $user, Server $server): array => ['fits' => $user->can('ext.arktools.view', $server) && Place::fits($server)]);
        $this->registerSchedule(function (Schedule $schedule): void {
            // Both ask nodes, so the schedule only puts them into the queue, and only when there is something.
            $schedule->call(function (): void {
                Round::dispatch('jobs');
            })->everyMinute()->name('arktools:jobs')->withoutOverlapping(5)->when(Jobs::waits(...));
            $schedule->call(function (): void {
                Round::dispatch('tidy');
            })->dailyAt('04:50')->name('arktools:tidy')->withoutOverlapping(60)->when(fn (): bool => (bool) rescue(fn (): bool => Job::query()->exists(), false, false));
        });
    }
}
