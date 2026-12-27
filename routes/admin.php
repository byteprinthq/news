<?php

use Illuminate\Support\Facades\Route;
use News\AdminController;

// /api/admin/extensions/news: administrators only, the panel sees to it.
Route::get('/options', [AdminController::class, 'options']);
Route::put('/options', [AdminController::class, 'saveOptions']);
Route::put('/things', [AdminController::class, 'saveThings']);
Route::post('/checks', [AdminController::class, 'addCheck']);
Route::post('/checks/try', [AdminController::class, 'tryCheck']);
Route::put('/checks/{check}', [AdminController::class, 'changeCheck'])->whereNumber('check');
Route::delete('/checks/{check}', [AdminController::class, 'removeCheck'])->whereNumber('check');
Route::delete('/guests', [AdminController::class, 'forgetGuests']);
Route::get('/writers', [AdminController::class, 'writers']);
Route::post('/writers', [AdminController::class, 'addWriter']);
Route::delete('/writers/{writer}', [AdminController::class, 'removeWriter'])->whereNumber('writer');
