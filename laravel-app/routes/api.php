<?php

use Illuminate\Support\Facades\Route;

Route::get('/graph/ping', [\App\Http\Controllers\GraphController::class, 'ping']);
Route::post('/graph/person', [\App\Http\Controllers\GraphController::class, 'addPerson']);
Route::get('/graph/person', [\App\Http\Controllers\GraphController::class, 'listPersons']);
Route::post('/graph/edge', [\App\Http\Controllers\GraphController::class, 'addEdge']);
Route::get('/graph', [\App\Http\Controllers\GraphController::class, 'graph']);
