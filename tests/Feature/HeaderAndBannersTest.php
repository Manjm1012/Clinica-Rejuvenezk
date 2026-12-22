<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Encabezado (CTA siempre presente, hamburguesa accesible) y carrusel de banners de la portada.
 * El diseño responsive (sticky, tamaños, desbordes) se revisó en navegador a 360–1920px.
 */
class HeaderAndBannersTest extends TestCase
{
    use RefreshDatabase;

    private function banners(int $count): void
    {
        $clinic = Clinic::query()->orderBy('id')->firstOrFail();

        foreach (range(1, $count) as $n) {
            $setting = new SiteSetting(['group' => 'branding', 'key' => "home_banner_{$n}_image", 'value' => "https://example.com/banner-{$n}.jpg", 'type' => 'string']);
            $setting->clinic_id = $clinic->id;
            $setting->save();
        }

        Cache::flush();
    }

    public function test_todas_las_paginas_publicas_tienen_cta_y_menu_accesible_en_la_barra(): void
    {
        foreach (['/', route('services.index'), route('results'), route('about'), route('contact'), route('patient.login'), route('patient.register')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('#<header class="topbar">.*class="topbar-cta".*</header>#s', $html, "CTA dentro de la barra en {$url}");
            $this->assertStringContainsString('aria-controls="mobile-nav-panel"', $html, "Hamburguesa en {$url}");
            $this->assertStringContainsString('aria-label="Abrir menú de navegación"', $html);
            $this->assertMatchesRegularExpression('#class="brand brand-lockup" aria-label="Ir al inicio de [^"]+"#', $html, "El logo conserva el nombre en {$url}");
        }
    }

    public function test_el_carrusel_de_banners_es_accesible_y_separa_los_puntos_del_texto(): void
    {
        $this->banners(3);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('aria-roledescription="carrusel"', $html);
        $this->assertStringContainsString('tabindex="0"', $html); // foco para usar ← →
        $this->assertSame(3, substr_count($html, 'aria-roledescription="diapositiva"'));
        $this->assertStringContainsString('aria-label="1 de 3: Resultados naturales con criterio médico"', $html);
        // Solo la primera diapositiva es visible para lectores de pantalla al cargar.
        $this->assertSame(2, preg_match_all('#<article class="banner-slide[^>]*aria-hidden="true"#s', $html));
        $this->assertStringContainsString('aria-label="Banner anterior"', $html);
        $this->assertStringContainsString('aria-label="Ir a banner 3"', $html);
        $this->assertStringContainsString('aria-current="true"', $html);

        // Los puntos van fuera del bloque de texto de cada diapositiva.
        preg_match_all('#<div class="banner-slide-overlay">(.*?)</div>#s', $html, $overlays);
        $this->assertCount(3, $overlays[1]);
        foreach ($overlays[1] as $overlay) {
            $this->assertStringNotContainsString('banner-indicator', $overlay);
        }

        // Cada banner lleva a una página.
        foreach (['about', 'services.index', 'contact'] as $i => $route) {
            $this->assertStringContainsString('href="'.route($route).'" class="pt-btn"', $overlays[1][$i]);
        }
    }

    public function test_con_un_solo_banner_no_hay_flechas_ni_puntos(): void
    {
        $this->banners(1);

        $this->get('/')->assertOk()
            ->assertSee('class="banner-slide-media"', false)
            ->assertDontSee('banner-prev', false)
            ->assertDontSee('banner-indicators', false);
    }

    public function test_el_carrusel_va_despues_del_hero_y_antes_del_cierre_sin_duplicarse(): void
    {
        $this->banners(3);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'class="banners-carousel-wrap dk-promos"'), 'El carrusel aparece una sola vez');
        $this->assertSame(1, substr_count($html, 'aria-label="Banners promocionales"'));

        $main = strpos($html, '<main id="inicio">');
        $carousel = strpos($html, 'class="banners-carousel-wrap dk-promos"');
        $hero = strpos($html, 'class="dk-hero"');
        $this->assertNotFalse($main);
        $this->assertNotFalse($hero);
        $this->assertTrue($main < $hero && $hero < $carousel && $carousel < strpos($html, 'id="contacto"'), 'El hero va primero; el carrusel, antes del cierre');

        // El único h1 sigue siendo el del hero; los títulos de los banners no son encabezados h1.
        $this->assertSame(1, preg_match_all('#<h1\b#', $html));
        $this->assertMatchesRegularExpression('#<h1 id="dk-hero-title"#', $html);
    }

    public function test_las_imagenes_del_carrusel_cargan_diferidas_y_tienen_alt(): void
    {
        $this->banners(3);

        $html = $this->get('/')->assertOk()->getContent();

        preg_match_all('#<div class="banner-slide-media">\s*(<img\b[^>]*>)#s', $html, $images);
        $this->assertCount(3, $images[1]);

        // El carrusel ya no abre la página: la prioridad es de la foto del hero.
        foreach ($images[1] as $img) {
            $this->assertStringContainsString('loading="lazy"', $img);
            $this->assertStringNotContainsString('fetchpriority', $img);
        }

        foreach ($images[1] as $img) {
            $this->assertMatchesRegularExpression('#\bwidth="\d+"#', $img, 'Dimensiones para evitar saltos de diseño');
            $this->assertMatchesRegularExpression('#\bheight="\d+"#', $img);
            $this->assertMatchesRegularExpression('#\balt="[^"]+"#', $img, 'El alt no puede estar vacío');
        }
        $this->assertStringContainsString('alt="Resultados naturales con criterio médico"', $images[1][0]);
    }

    public function test_sin_banners_no_se_renderiza_el_carrusel(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('banners-carousel-wrap', $html);
        $this->assertStringNotContainsString('aria-label="Banners promocionales"', $html);
        // El hero sigue siendo lo primero del <main>.
        $this->assertMatchesRegularExpression('#<main id="inicio">\s*(?:<!--.*?-->\s*)?<section class="dk-hero"#s', $html);
    }
}
