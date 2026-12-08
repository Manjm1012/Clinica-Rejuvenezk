<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Faq;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Support\SiteBrand;
use App\Support\Text;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Pulido de textos y SEO técnico sin dominio fijo: recortes por palabra completa, respaldo de
 * imagen de tratamiento, pie legal, ciudad/descripcion/og:image opcionales, robots.txt dinámico
 * y datos estructurados FAQPage y Service. Pie, tarjetas y hero revisados a 375, 768 y 1280 px.
 */
class ContentSeoTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Clinic::query()->orderBy('id')->firstOrFail();
    }

    private function make(string $class, array $attributes)
    {
        $model = new $class($attributes);
        $model->clinic_id = $this->clinic->id;
        $model->save();

        return $model;
    }

    private function setting(string $key, string $value, string $group = 'branding'): void
    {
        $this->make(SiteSetting::class, ['group' => $group, 'key' => $key, 'value' => $value, 'type' => 'string']);
        Cache::flush();
    }

    private function meta(string $html, string $attribute, string $name): ?string
    {
        preg_match('#<meta '.$attribute.'="'.preg_quote($name, '#').'" content="([^"]*)"#', $html, $match);

        return isset($match[1]) ? html_entity_decode($match[1], ENT_QUOTES) : null;
    }

    /** JSON-LD de la página por @type. */
    private function jsonLd(string $html, string $type): ?array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $blocks);

        foreach ($blocks[1] as $json) {
            $data = json_decode($json, true);
            foreach (array_is_list($data) ? $data : [$data] as $item) {
                if (($item['@type'] ?? null) === $type) {
                    return $item;
                }
            }
        }

        return null;
    }

    /** $excerpt termina en "…", cabe en $limit y corta en un límite de palabra de $original. */
    private function assertWordCut(string $original, string $excerpt, int $limit): void
    {
        $this->assertStringEndsWith('…', $excerpt);
        $this->assertStringNotContainsString('...', $excerpt);
        $body = mb_substr($excerpt, 0, -1);
        $this->assertLessThanOrEqual($limit, mb_strlen($body));
        $this->assertStringStartsWith($body, $original);
        $next = mb_substr($original, mb_strlen($body), 1);
        $this->assertMatchesRegularExpression('/^[\s,;:.]$/u', $next, "Cortó a mitad de palabra: «{$body}» + «{$next}»");
    }

    // 1. Textos cortados por palabra completa

    public function test_excerpt_corta_por_palabra_completa_y_sin_puntuacion_suelta(): void
    {
        $text = 'Rejuvenecimiento facial con bioestimuladores, ácido hialurónico y toxina botulínica para resultados naturales';

        $this->assertSame('Rejuvenecimiento facial con bioestimuladores…', Text::excerpt($text, 48));
        $this->assertWordCut($text, Text::excerpt($text, 60), 60);
        $this->assertSame('Texto corto', Text::excerpt('  Texto   corto ', 120));
    }

    public function test_el_subtitulo_del_hero_corta_por_palabra_completa(): void
    {
        $subtitle = str_repeat('Valoración personalizada con médico certificado y resultados naturales sin perder tu expresión. ', 4);
        $this->setting('hero_subtitle', trim($subtitle));

        $html = $this->get('/')->assertOk()->getContent();
        preg_match('#<p class="dk-hero-subtitle">(.*?)</p>#s', $html, $match);

        $this->assertWordCut(trim($subtitle), html_entity_decode($match[1]), 210);
    }

    public function test_la_tarjeta_de_servicio_corta_a_120_por_palabra_completa(): void
    {
        $description = 'Armonización facial con ácido hialurónico para restaurar volumen, definir contornos y mejorar la hidratación de la piel de forma progresiva y natural.';
        $this->make(Service::class, ['name' => 'Armonización', 'slug' => 'armonizacion', 'short_description' => $description, 'is_active' => true, 'is_featured' => true]);

        $html = $this->get('/')->assertOk()->getContent();
        preg_match('#<div class="svc-card-copy">\s*<h3>Armonización</h3>\s*<p>(.*?)</p>#s', $html, $match);

        $this->assertGreaterThan(120, mb_strlen($description));
        $this->assertWordCut($description, html_entity_decode($match[1]), 120);
    }

    public function test_la_meta_description_corta_a_160_por_palabra_completa(): void
    {
        $description = str_repeat('Medicina estética facial y corporal con valoración médica personalizada. ', 4);
        $this->setting('seo_description', trim($description));

        $meta = $this->meta($this->get('/')->getContent(), 'name', 'description');

        $this->assertWordCut(trim($description), $meta, 160);
    }

    // 2. Tarjeta de servicio sin imagen

    public function test_servicio_sin_imagen_muestra_bloque_con_nombre_sin_letra_gigante(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('services/peeling.jpg', 'img');
        // Destacados sin categoría: la portada los muestra en tarjetas con la misma imagen (partials.service-media).
        $this->make(Service::class, ['name' => 'Bioestimuladores', 'slug' => 'bioestimuladores', 'is_active' => true, 'is_featured' => true]);
        $this->make(Service::class, ['name' => 'Peeling químico', 'slug' => 'peeling', 'image_path' => 'services/peeling.jpg', 'is_active' => true, 'is_featured' => true]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<div class="dk-svc-media-empty" aria-hidden="true">\s*<span class="dk-svc-media-name">Bioestimuladores</span>\s*</div>#', $html);
        $this->assertStringNotContainsString('dk-svc-media-mono', $html);
        $this->assertStringContainsString('alt="Tratamiento: Peeling químico"', $html);
        $this->assertStringNotContainsString('Afiche del tratamiento', $html);
    }

    // 3. Pie legal

    public function test_el_pie_tiene_copyright_y_descargo_por_defecto_en_las_paginas_publicas(): void
    {
        $year = now()->year;

        foreach (['/', route('services.index'), route('results'), route('about'), route('faq'), route('contact'), route('legal.data-policy')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            preg_match('#<div class="container dk-footer-bottom">(.*?)</div>#s', $html, $footer);

            $this->assertNotEmpty($footer, "Pie legal en {$url}");
            $this->assertStringContainsString('© '.$year.' Dr. Kevin Rejuvenezk. Todos los derechos reservados.', $footer[1], "Copyright en {$url}");
            $this->assertStringContainsString(e(SiteBrand::DEFAULT_LEGAL_DISCLAIMER), $footer[1], "Descargo en {$url}");
        }
    }

    public function test_el_descargo_respeta_legal_disclaimer(): void
    {
        $this->setting('legal_disclaimer', 'Texto legal propio de la clínica.');

        $this->get('/')->assertOk()
            ->assertSee('<p class="dk-footer-disclaimer">Texto legal propio de la clínica.</p>', false)
            ->assertDontSee('no reemplaza una consulta médica');
    }

    // 4. SEO técnico

    public function test_sin_ciudad_el_titulo_y_el_json_ld_no_cambian(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<title>Dr. Kevin Rejuvenezk | Medicina estética con resultados naturales</title>', $html);
        $clinic = $this->jsonLd($html, 'MedicalClinic');
        $this->assertArrayNotHasKey('areaServed', $clinic);
        $this->assertArrayNotHasKey('address', $clinic);
    }

    public function test_con_seo_city_el_titulo_y_el_json_ld_incluyen_la_ciudad(): void
    {
        $this->setting('seo_city', 'Medellín');
        $this->setting('address', 'Calle 10 # 40-20', 'contact');

        $html = $this->get('/')->assertOk()->getContent();
        $clinic = $this->jsonLd($html, 'MedicalClinic');

        $this->assertStringContainsString('<title>Dr. Kevin Rejuvenezk | Medicina estética en Medellín</title>', $html);
        $this->assertSame('Medellín', $clinic['address']['addressLocality']);
        $this->assertSame('Calle 10 # 40-20', $clinic['address']['streetAddress']);
        $this->assertSame(['@type' => 'City', 'name' => 'Medellín'], $clinic['areaServed']);
    }

    public function test_seo_description_reemplaza_el_subtitulo_solo_en_el_home(): void
    {
        $this->setting('seo_description', 'Clínica de medicina estética con valoración médica.');

        $this->assertSame('Clínica de medicina estética con valoración médica.', $this->meta($this->get('/')->getContent(), 'name', 'description'));
        $this->assertNotSame('Clínica de medicina estética con valoración médica.', $this->meta($this->get(route('faq'))->getContent(), 'name', 'description'));
    }

    public function test_og_image_usa_og_image_url_luego_logo_luego_foto_del_medico(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('doctors/ruiz.jpg', 'foto');
        Storage::disk('public')->put('branding/logo.png', 'logo');
        $this->make(Doctor::class, ['name' => 'Dra. Ruiz', 'photo_path' => 'doctors/ruiz.jpg', 'is_active' => true]);

        // Sin logo ni og_image_url: foto del médico.
        $this->assertSame(Storage::disk('public')->url('doctors/ruiz.jpg'), $this->meta($this->get('/')->getContent(), 'property', 'og:image'));

        // Con logo: el logo va antes que la foto.
        $this->clinic->forceFill(['logo_path' => 'branding/logo.png'])->save();
        $this->assertSame(Storage::disk('public')->url('branding/logo.png'), $this->meta($this->get('/')->getContent(), 'property', 'og:image'));

        // Con og_image_url: manda sobre todo lo demás.
        $this->setting('og_image_url', 'https://cdn.example.com/compartir.jpg');
        $this->assertSame('https://cdn.example.com/compartir.jpg', $this->meta($this->get('/')->getContent(), 'property', 'og:image'));
        $this->assertSame('https://cdn.example.com/compartir.jpg', $this->meta($this->get(route('faq'))->getContent(), 'property', 'og:image'));
    }

    public function test_robots_txt_es_dinamico_con_sitemap_sin_dominio_fijo(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'), 'El archivo estático taparía la ruta');

        $response = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $body = $response->getContent();

        $this->assertStringStartsWith("User-agent: *\n", $body);
        foreach (['/admin', '/medico', '/mi-cuenta', '/formulas', '/ingresar', '/registro'] as $path) {
            $this->assertStringContainsString("Disallow: {$path}\n", $body);
        }
        $this->assertStringEndsWith("\nSitemap: ".url('/sitemap.xml')."\n", $body);

        // Sin dominio en el código: el Sitemap sigue la raíz de URLs de la app (APP_URL en producción,
        // el dominio de la petición en local), igual que el sitemap y el canonical.
        URL::forceRootUrl('https://clinica-ejemplo.test');
        $this->get('/robots.txt')->assertOk()
            ->assertSee("Sitemap: https://clinica-ejemplo.test/sitemap.xml\n", false);
    }

    public function test_faqpage_solo_con_preguntas_activas(): void
    {
        $this->make(Faq::class, ['question' => 'Pregunta oculta', 'answer' => 'x', 'is_active' => false]);
        $this->assertNull($this->jsonLd($this->get(route('faq'))->assertOk()->getContent(), 'FAQPage'));

        $this->make(Faq::class, ['question' => '¿Duele la aplicación?', 'answer' => 'Se usa anestesia tópica.', 'is_active' => true]);
        $faq = $this->jsonLd($this->get(route('faq'))->assertOk()->getContent(), 'FAQPage');

        $this->assertCount(1, $faq['mainEntity']);
        $this->assertSame('¿Duele la aplicación?', $faq['mainEntity'][0]['name']);
        $this->assertSame('Se usa anestesia tópica.', $faq['mainEntity'][0]['acceptedAnswer']['text']);
    }

    public function test_la_pagina_de_servicio_tiene_json_ld_service_sin_precios_ni_valoraciones(): void
    {
        $service = $this->make(Service::class, ['name' => 'Toxina botulínica', 'slug' => 'toxina', 'short_description' => 'Suaviza líneas de expresión.', 'is_active' => true]);

        $schema = $this->jsonLd($this->get(route('services.show', $service))->assertOk()->getContent(), 'Service');

        $this->assertSame('Toxina botulínica', $schema['name']);
        $this->assertSame('Suaviza líneas de expresión.', $schema['description']);
        $this->assertSame(route('services.show', $service), $schema['url']);
        $this->assertSame(['@type' => 'MedicalClinic', 'name' => 'Dr. Kevin Rejuvenezk', 'url' => route('home')], $schema['provider']);
        $this->assertArrayNotHasKey('areaServed', $schema);
        foreach (['offers', 'price', 'aggregateRating', 'review'] as $invented) {
            $this->assertArrayNotHasKey($invented, $schema);
        }

        $this->setting('seo_city', 'Medellín');
        $schema = $this->jsonLd($this->get(route('services.show', $service))->getContent(), 'Service');
        $this->assertSame(['@type' => 'City', 'name' => 'Medellín'], $schema['areaServed']);
    }
}
