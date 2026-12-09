<?php

use App\Http\Controllers\ReceiptController;
use Illuminate\Support\Facades\Route;

// 入口はログイン後の画面（公開デモのときだけ説明ページ）
Route::get('/', fn () => config('kexpense.demo') ? view('demo-landing') : redirect('/admin'));

// 領収書（ログインしていて、その申請を見られる人だけ）
Route::get('/receipt/{item}', ReceiptController::class)->middleware(['web', \Filament\Http\Middleware\Authenticate::class])->name('receipt');
