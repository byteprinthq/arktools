<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use ToolsforARK\ClusterController;
use ToolsforARK\PageController;
use ToolsforARK\PeopleController;
use ToolsforARK\SaveController;

// /api/client/servers/{server}/extensions/arktools. The panel lets every person of a server through: each action checks its own rights.
Route::get('/here', [PageController::class, 'here']);
Route::get('/overview', [PageController::class, 'overview']);
Route::post('/time', [PageController::class, 'time']);
Route::get('/map', [PageController::class, 'map']);
Route::post('/map', [PageController::class, 'chooseMap']);
Route::get('/mods', [PageController::class, 'mods']);
Route::put('/mods', [PageController::class, 'saveMods']);
Route::get('/rates', [PageController::class, 'rates']);
Route::post('/rates', [PageController::class, 'saveRates']);
Route::post('/event/end', [PageController::class, 'endEvent']);
Route::delete('/event', [PageController::class, 'keepEvent']);
Route::post('/restart', [PageController::class, 'restartNow']);
Route::get('/job', [PageController::class, 'job']);
Route::post('/job/{job}/cancel', [PageController::class, 'cancel'])->whereNumber('job');

Route::get('/people', [PeopleController::class, 'index']);
Route::get('/people/online', [PeopleController::class, 'online']);
Route::post('/people', [PeopleController::class, 'person']);
Route::post('/list', [PeopleController::class, 'edit']);
Route::post('/whitelist', [PeopleController::class, 'whitelist']);

Route::get('/saves', [SaveController::class, 'index']);
Route::get('/saves/look', [SaveController::class, 'look']);
Route::post('/saves/now', [SaveController::class, 'save']);
Route::post('/saves/wild', [SaveController::class, 'wild']);
Route::post('/wipe', [SaveController::class, 'wipe']);
Route::post('/saves/{job}/back', [SaveController::class, 'back'])->whereNumber('job');
Route::delete('/saves/{job}', [SaveController::class, 'forget'])->whereNumber('job');

Route::get('/cluster', [ClusterController::class, 'index']);
Route::post('/cluster', [ClusterController::class, 'create']);
Route::put('/cluster', [ClusterController::class, 'update']);
Route::post('/cluster/apply', [ClusterController::class, 'apply']);
Route::post('/cluster/members', [ClusterController::class, 'add']);
Route::delete('/cluster/members/{uuid}', [ClusterController::class, 'remove'])->whereUuid('uuid');
