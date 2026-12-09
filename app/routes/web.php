<?php

use App\Http\Controllers\OcrController;
use App\Http\Controllers\ReceiptController;
use Illuminate\Support\Facades\Route;

// 入口はログイン後の画面（公開デモのときだけ説明ページ）
Route::get('/', fn () => config('kexpense.demo') ? view('demo-landing') : redirect('/admin'));

// 領収書（ログインしていて、その申請を見られる人だけ）
Route::get('/receipt/{item}', ReceiptController::class)->middleware(['web', \Filament\Http\Middleware\Authenticate::class])->name('receipt');

// 領収書の読み取り（OCR のサーバーへの取り次ぎ。ログインしている人だけ・1分に20回まで）
Route::middleware(['web', \Filament\Http\Middleware\Authenticate::class, 'throttle:20,1'])->group(function () {
    Route::post('/ocr', [OcrController::class, 'start'])->name('ocr.start');
});
Route::get('/ocr/{job}', [OcrController::class, 'show'])->where('job', '[0-9a-f]{8,32}')
    ->middleware(['web', \Filament\Http\Middleware\Authenticate::class, 'throttle:120,1'])->name('ocr.show');
