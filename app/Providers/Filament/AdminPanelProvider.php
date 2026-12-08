<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login as AdminLogin;
use App\Http\Middleware\SetAdminClinic;
use App\Models\Clinic;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(AdminLogin::class)
            ->colors([
                'primary' => Color::hex('#A8BFA3'),
                'gray' => Color::Stone,
                'warning' => Color::hex('#C9A96E'),
            ])
            ->theme(asset('css/filament/admin/theme.css'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                Widgets\FilamentInfoWidget::class,
            ])
            ->brandName('Dr. Kevin Rejuvenezk')
            ->brandLogo(fn (): ?string => $this->getBrandLogo())
            ->darkModeBrandLogo(fn (): ?string => $this->getBrandLogo())
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('favicon.ico'))
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups([
                'Contenido del Sitio',
                'Procedimientos',
                'Pacientes',
                'CRM & Leads',
                'Configuración',
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            // Aislamiento por clínica: persistente para que también corra en las peticiones de Livewire.
            // Para revertir, basta con quitar este bloque.
            ->authMiddleware([
                SetAdminClinic::class,
            ], isPersistent: true);
    }

    protected function getBrandLogo(): ?string
    {
        $logoPath = Clinic::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->value('logo_path');

        // Logo público: URL estática (/storage); null si el archivo no existe.
        return \App\Support\Media::url($logoPath);
    }
}
