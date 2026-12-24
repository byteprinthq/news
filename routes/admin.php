<?php

use Illuminate\Support\Facades\Route;
use News\AdminController;

// /api/admin/extensions/news: administrators only, the panel sees to it.
Route::get('/options', [AdminController::class, 'options']);
Route::put('/options', [AdminController::class, 'saveOptions']);
Route::put('/nodes', [AdminController::class, 'saveNodes']);
Route::get('/writers', [AdminController::class, 'writers']);
Route::post('/writers', [AdminController::class, 'addWriter']);
Route::delete('/writers/{writer}', [AdminController::class, 'removeWriter'])->whereNumber('writer');
