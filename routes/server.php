<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use ToolsforRust\DeskController;
use ToolsforRust\PeopleController;
use ToolsforRust\PluginsController;
use ToolsforRust\RightsController;
use ToolsforRust\ServerController;
use ToolsforRust\WipesController;

// /api/client/servers/{server}/extensions/rusttools. The panel lets every person of a server through: each action checks its own rights.
Route::get('/here', [WipesController::class, 'here']);

Route::get('/wipes', [WipesController::class, 'index']);
Route::get('/wipes/look', [WipesController::class, 'look']);
Route::post('/wipes', [WipesController::class, 'now']);
Route::post('/wipes/{wipe}/cancel', [WipesController::class, 'cancel'])->whereNumber('wipe');
Route::post('/wipes/{wipe}/back', [WipesController::class, 'back'])->whereNumber('wipe');
Route::get('/wipes/{wipe}/back', [WipesController::class, 'backLook'])->whereNumber('wipe');
Route::post('/wipes/{wipe}/mend', [WipesController::class, 'mend'])->whereNumber('wipe');
Route::delete('/wipes/{wipe}', [WipesController::class, 'forget'])->whereNumber('wipe');
Route::post('/plans/preview', [WipesController::class, 'preview']);
Route::post('/plans', [WipesController::class, 'store']);
Route::get('/plans/{plan}/look', [WipesController::class, 'planLook'])->whereNumber('plan');
Route::put('/plans/{plan}', [WipesController::class, 'update'])->whereNumber('plan');
Route::delete('/plans/{plan}', [WipesController::class, 'destroy'])->whereNumber('plan');

Route::get('/state', [DeskController::class, 'state']);
Route::get('/state/now', [DeskController::class, 'now']);
Route::get('/figures', [DeskController::class, 'figures']);
Route::put('/figures', [DeskController::class, 'keepFigures']);
Route::get('/updates', [DeskController::class, 'updates']);
Route::put('/updates', [DeskController::class, 'plan']);
Route::post('/restart', [DeskController::class, 'restart']);

Route::get('/known', [PeopleController::class, 'known']);
Route::post('/known', [PeopleController::class, 'look']);
Route::get('/items', [PeopleController::class, 'items']);
Route::get('/map', [PeopleController::class, 'map']);
Route::where(['person' => '7656119\d{10}'])->group(function (): void {
    Route::get('/known/{person}', [PeopleController::class, 'show']);
    Route::get('/known/{person}/now', [PeopleController::class, 'card']);
    Route::post('/known/{person}', [PeopleController::class, 'act']);
});

Route::post('/helper', [PluginsController::class, 'helper']);
Route::delete('/helper', [PluginsController::class, 'helperAway']);
Route::post('/plugins/about', [PluginsController::class, 'about']);
Route::get('/plugins', [PluginsController::class, 'index']);
Route::get('/plugins/loaded', [PluginsController::class, 'loaded']);
Route::get('/plugins/search', [PluginsController::class, 'search']);
Route::put('/framework', [PluginsController::class, 'framework']);
Route::where(['plugin' => '\w{1,80}'])->group(function (): void {
    Route::get('/plugins/{plugin}/newest', [PluginsController::class, 'newest']);
    Route::post('/plugins/{plugin}/install', [PluginsController::class, 'install']);
    Route::post('/plugins/{plugin}/back', [PluginsController::class, 'bringBack']);
    Route::post('/plugins/{plugin}/tell', [PluginsController::class, 'tell']);
    Route::get('/plugins/{plugin}/config', [PluginsController::class, 'config']);
    Route::post('/plugins/{plugin}/config/show', [PluginsController::class, 'show']);
    Route::get('/plugins/{plugin}/saving', [PluginsController::class, 'saving']);
    Route::put('/plugins/{plugin}/config', [PluginsController::class, 'configure']);
    Route::delete('/plugins/{plugin}', [PluginsController::class, 'remove']);
});

Route::get('/rights', [RightsController::class, 'index']);
Route::get('/rights/{group}', [RightsController::class, 'group'])->where('group', '[A-Za-z0-9_\-]{1,60}');
Route::post('/rights', [RightsController::class, 'change']);

Route::get('/settings', [ServerController::class, 'settings']);
Route::put('/settings', [ServerController::class, 'change']);
Route::post('/settings/reload', [ServerController::class, 'reload']);
Route::get('/people', [ServerController::class, 'people']);
Route::get('/people/online', [ServerController::class, 'online']);
Route::post('/people', [ServerController::class, 'person']);
Route::post('/quick', [ServerController::class, 'quick']);
Route::post('/events', [ServerController::class, 'event']);
