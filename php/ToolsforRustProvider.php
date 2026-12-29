<?php

declare(strict_types=1);

namespace ToolsforRust;

use Pterodactyl\Exceptions\Extensions\InvalidExtensionException;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Events\Extensions\ExtensionRemoving;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;
use ToolsforRust\Closed\Door;

final class ToolsforRustProvider extends ExtensionProvider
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
        $say = fn (string $key): string => (string) trans("ext-rusttools::settings.$key");
        $this->registerPermissions($say('rights'), array_combine(
            $all = ['view', 'wipe', 'plugins', 'permissions', 'settings', 'people', 'quick', 'bodies', 'addresses', 'events', 'updates'],
            array_map(fn (string $right): string => $say("right_$right"), $all),
        ));
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('eggs', 'eggs', [])->list(['max:191'], 100)->label($say('eggs'))->help($say('eggs_help')),
            Setting::make('copies', 'copies', 2, ['integer', 'between:1,20'])->field('number')->label($say('copies'))->help($say('copies_help')),
            Setting::make('days', 'days', 30, ['integer', 'between:1,365'])->field('number')->label($say('days'))->help($say('days_help')),
            Setting::make('people_days', 'people_days', 90, ['integer', 'between:1,730'])->field('number')->label($say('people_days'))->help($say('people_days_help')),
            Setting::make('umod', 'umod', true, ['boolean'])->field('toggle')->label($say('umod'))->help($say('umod_help')),
        ]));
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // The menu of every server asks this: it goes along with the panel's own answer.
        Along::with($this->id(), fn (User $user, Server $server): array => ['fits' => $user->can('ext.rusttools.view', $server) && Place::fits($server)]);
        // Wipes are read by Planner itself. This adds what the desk does by itself at a time that is known.
        Planned::show(static function (object $entries): void {
            Updates::plan($entries);
        });
        // After every other extension has started, so that ours stands in front: one that moves deleted files into a trash would take the folder along.
        $this->app->booted(function (): void {
            foreach (Door::ACTIONS as $action => $closed) {
                $this->wrapAction($action, fn (object $inner): object => new $closed($inner));
            }
        });
        Event::listen(RouteMatched::class, Door::download(...));
        // The panel takes away the files and the settings. Tables are ours to take, while the migrations are still here. What lies on a
        // server must not be forgotten with them: the owner is told first, with the one command.
        Event::listen(ExtensionRemoving::class, function (ExtensionRemoving $event): void {
            if ($event->manifest->id !== $this->id()) {
                return;
            }
            throw_if(Schema::hasTable('rusttools_wipes') && Wipe::query()->where('kept', true)->exists(), InvalidExtensionException::class, trans('ext-rusttools::ui.removing_kept'));
            rescue(fn () => $this->app->make('migrator')->reset([$this->extensionPath('database', 'migrations')]));
        });
        $this->registerCommands([ClearCommand::class]);
        $this->registerSchedule(function (Schedule $schedule): void {
            $schedule->call(Clock::tick(...))->everyMinute()->when(Clock::due(...))->name('rusttools:clock')->withoutOverlapping(5);
            $schedule->call(static function (): void {
                rescue(fn () => Figures::tidy());
                rescue(fn () => Known::tidy((int) ((new \Pterodactyl\Services\Extensions\ExtensionSettings('rusttools'))->get('people_days') ?? 90)));
                rescue(fn () => Pictures::tidy());
            })->dailyAt('04:50')->when(Clock::old(...))->name('rusttools:old')->withoutOverlapping(60);
            $schedule->call(Tidy::all(...))->dailyAt('04:40')->when(Clock::kept(...))->name('rusttools:tidy')->withoutOverlapping(60);
        });
    }
}
