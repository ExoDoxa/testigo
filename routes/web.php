<?php

use App\Http\Controllers\PanelController;
use App\Http\Middleware\GuardPanel;
use App\Http\Middleware\SetLanguage;
use Illuminate\Support\Facades\Route;

Route::middleware([GuardPanel::class, SetLanguage::class])->controller(PanelController::class)->group(function () {
    Route::get('/', 'index')->name('home');
    Route::get('/pulse', 'pulse')->name('pulse');
    Route::get('/language/{locale}', 'language')->whereIn('locale', SetLanguage::LOCALES)->name('language');
    Route::get('/notices/{notice}', 'show')->name('notices.show');
    Route::post('/notices/{notice}/resend', 'resend')->name('notices.resend');
    Route::post('/notices/{notice}/reply', 'approveReply')->name('notices.reply');
    Route::post('/notices/{notice}/ai', 'askAi')->middleware('throttle:10,1')->name('notices.ai');

    if (config('testigo.demo')) {
        Route::post('/demo/send', 'sendDemo')->middleware('throttle:60,1')->name('demo.send');
        Route::post('/demo/store', 'switchStore')->name('demo.store');
    }
});
