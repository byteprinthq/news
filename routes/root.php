<?php

use Illuminate\Support\Facades\Route;
use News\GuestController;
use News\StatusController;

// /status: open to everybody, without a session, so that a visitor costs next to nothing and any cache in front may keep the answer.
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('/', fn (StatusController $status) => $status->page(request()));
    Route::get('/status.json', [StatusController::class, 'json']);
    Route::get('/feed.atom', [StatusController::class, 'feed']);
    // For a website of the owner: a picture, and a box that may stand in a frame there.
    Route::get('/badge.svg', [StatusController::class, 'badge']);
    Route::get('/box', [StatusController::class, 'box']);
    // Letters for guests. A link in a letter only shows a button: programs that look at mail follow links, and none of them may say yes or no for a person.
    Route::post('/mail', [GuestController::class, 'ask']);
    Route::get('/mail/{what}/{guest}/{sign}', [GuestController::class, 'look'])->whereIn('what', ['confirm', 'end'])->whereNumber('guest')->where('sign', '[a-f0-9]{40}');
    Route::post('/mail/{what}/{guest}/{sign}', [GuestController::class, 'press'])->whereIn('what', ['confirm', 'end'])->whereNumber('guest')->where('sign', '[a-f0-9]{40}');
    // What the sign-in page shows. It is there also when the status page is off.
    Route::get('/sign-in.json', [StatusController::class, 'signin']);
    // The words of our own pages, for any language but English, also on the sign-in page. See src/words.ts.
    Route::get('/words/{language}', [StatusController::class, 'words'])->where('language', '[A-Za-z_-]{2,12}');
});
