<?php

use App\Http\Controllers\NoticeApiController;
use App\Http\Controllers\WebhookController;
use App\Http\Middleware\RequireApiToken;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/{source}', WebhookController::class)->middleware('throttle:120,1');

Route::middleware([RequireApiToken::class, 'throttle:60,1'])->group(function () {
    Route::get('/notices', [NoticeApiController::class, 'index']);
    Route::get('/notices/{notice}', [NoticeApiController::class, 'show']);
});
