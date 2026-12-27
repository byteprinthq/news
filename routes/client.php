<?php

use Illuminate\Support\Facades\Route;
use News\DeskController;
use News\ReaderController;
use News\SavedTexts;

// /api/client/extensions/news: everybody who is signed in, and only what is for them.
Route::get('/now', [ReaderController::class, 'now']);
Route::get('/all', [ReaderController::class, 'all']);
Route::post('/seen', [ReaderController::class, 'seen']);
Route::post('/notes/{note}/close', [ReaderController::class, 'close'])->whereNumber('note');
Route::post('/notes/{note}/heard', [ReaderController::class, 'heard'])->whereNumber('note');
Route::put('/mail', [ReaderController::class, 'mail']);

// Writers: administrators and the people the owner named. Each of these asks for it itself.
Route::get('/desk', [DeskController::class, 'notes']);
Route::get('/desk/people', [DeskController::class, 'people']);
Route::get('/desk/targets/{kind}', [DeskController::class, 'targets'])->whereIn('kind', ['nodes', 'eggs', 'servers', 'people']);
Route::get('/desk/texts', [SavedTexts::class, 'all']);
Route::post('/desk/texts', [SavedTexts::class, 'save']);
Route::delete('/desk/texts/{text}', [SavedTexts::class, 'remove'])->whereNumber('text');
Route::post('/desk', [DeskController::class, 'add']);
Route::get('/desk/{note}', [DeskController::class, 'one'])->whereNumber('note');
Route::put('/desk/{note}', [DeskController::class, 'save'])->whereNumber('note');
Route::delete('/desk/{note}', [DeskController::class, 'remove'])->whereNumber('note');
Route::post('/desk/{note}/end', [DeskController::class, 'end'])->whereNumber('note');
Route::post('/desk/{note}/updates', [DeskController::class, 'update'])->whereNumber('note');
Route::delete('/desk/{note}/updates/{update}', [DeskController::class, 'removeUpdate'])->whereNumber(['note', 'update']);
