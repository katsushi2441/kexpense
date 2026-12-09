<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Filament\Widgets\ExpenseStats;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\HtmlString;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // 自分の名前・パスワードを変える画面。公開デモでは出さない（見本のログインを変えられると次の人が入れない）
        if (! config('kexpense.demo')) {
            $panel->profile();
        }
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // 製品の見た目（kbibase と同じ: 左上に Kurage のキャラと製品名・ティールの色・ライトテーマ固定）
            ->brandName('Kurage 経費精算')
            ->brandLogo(fn () => view('filament.brand.logo'))
            ->brandLogoHeight('2.6rem')
            ->favicon(asset('img/brand/favicon.png'))
            ->font('Noto Sans JP')
            ->darkMode(false)
            ->colors([
                'primary' => Color::hex('#0a9a8f'),
                'gray' => Color::Slate,
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.brand.styles'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => view('filament.brand.login-hero'))
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_END, fn () => view('filament.brand.footer'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.brand.footer'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => config('kexpense.ocr_url') !== '' ? new HtmlString('<script src="'.e(asset('js/kexpense-ocr.js')).'?v=1"></script>') : '')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->widgets([
                ExpenseStats::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->renderHook(PanelsRenderHook::BODY_START, fn () => config('kexpense.demo') ? new HtmlString(
                '<div style="background:#fef3c7;color:#78350f;font-size:13px;padding:7px 16px;text-align:center;border-bottom:1px solid #fde68a">'
                .'これは Kurage 経費精算 のデモです。データは架空のもので、1時間ごとに元に戻ります。'
                .' <a href="'.e(url('/')).'" style="text-decoration:underline">説明に戻る</a></div>') : '')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => config('kexpense.demo') ? view('filament.brand.demo-logins') : '');
    }
}
