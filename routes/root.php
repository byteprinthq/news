<?php

use Illuminate\Support\Facades\Route;
use News\StatusController;

// /status: open to everybody, without a session, so that a visitor costs next to nothing and any cache in front may keep the answer.
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('/', fn (StatusController $status) => $status->page(request()));
    Route::get('/status.json', [StatusController::class, 'json']);
    Route::get('/feed.atom', [StatusController::class, 'feed']);
    // What the sign-in page shows. It is there also when the status page is off.
    Route::get('/sign-in.json', [StatusController::class, 'signin']);
    // The words of our own pages, for any language but English, also on the sign-in page. See src/words.ts.
    Route::get('/words/{language}', [StatusController::class, 'words'])->where('language', '[A-Za-z_-]{2,12}');
});
