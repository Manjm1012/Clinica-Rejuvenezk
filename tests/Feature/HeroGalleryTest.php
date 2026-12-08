<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\GalleryItem;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Mosaico de procedimientos en el hero de la portada: solo elementos de galería activos,
 * "Destacado", de imagen y con archivo existente (máx. 4). Con menos de 2, hero anterior.
 * El diseño responsive (375, 768 y 1280 px) se revisó en navegador.
 */
class HeroGalleryTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->clinic = Clinic::query()->orderBy('id')->firstOrFail();
    }

    private function make(string $class, array $attributes)
    {
        $model = new $class($attributes);
        $model->clinic_id = $this->clinic->id;
        $model->save();

        return $model;
    }

    private function item(string $title, array $attributes = []): GalleryItem
    {
        $path = 'gallery/'.str($title)->slug().'.jpg';
        Storage::disk('public')->put($path, 'imagen');

        return $this->make(GalleryItem::class, [
            'title' => $title,
            'type' => 'single',
            'image_path' => $path,
            'is_active' => true,
            'is_featured' => true,
            'sort_order' => 0,
            ...$attributes,
        ]);
    }

    /** HTML de la sección del hero (la galería de Resultados más abajo también lista destacados). */
    private function hero(): string
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<section class="dk-hero".*?</section>#s', $html, $match));

        return $match[0];
    }

    public function test_con_cuatro_destacadas_aparece_el_mosaico_en_orden(): void
    {
        foreach (['Rinomodelación', 'Bichectomía', 'Lipopapada', 'Toxina'] as $i => $title) {
            $this->item($title, ['sort_order' => $i + 1]);
        }
        $this->item('Quinta destacada', ['sort_order' => 9]);
        $this->make(Doctor::class, ['name' => 'Dra. Ruiz', 'is_active' => true, 'professional_registration' => 'RM-12345']);

        $hero = $this->hero();

        $this->assertStringContainsString('dk-hero-mosaic--4', $hero);
        $this->assertStringNotContainsString('class="dk-hero-media"', $hero);
        $this->assertSame(4, substr_count($hero, 'class="dk-hero-tile"'));
        $this->assertStringNotContainsString('Quinta destacada', $hero);
        $this->assertMatchesRegularExpression('#alt="Resultado de Rinomodelación".*alt="Resultado de Bichectomía".*alt="Resultado de Lipopapada".*alt="Resultado de Toxina"#s', $hero);
        $this->assertSame(1, substr_count($hero, 'fetchpriority="high"'));
        $this->assertSame(3, substr_count($hero, 'loading="lazy"'));
        $this->assertStringContainsString('Resultados reales; pueden variar según cada paciente.', $hero);

        // El médico sigue visible como tarjeta, con su registro profesional.
        $this->assertStringContainsString('dk-doctor-chip', $hero);
        $this->assertStringContainsString('Dra. Ruiz', $hero);
        $this->assertStringContainsString('Registro profesional RM-12345', $hero);
    }

    public function test_con_menos_de_dos_imagenes_se_mantiene_el_hero_anterior(): void
    {
        $this->item('Única destacada');

        $hero = $this->hero();

        $this->assertStringContainsString('class="dk-hero-media"', $hero);
        $this->assertStringNotContainsString('dk-hero-mosaic', $hero);
        $this->assertStringNotContainsString('Única destacada', $hero);
        $this->assertStringNotContainsString('Resultados reales; pueden variar', $hero);
    }

    public function test_sin_registro_profesional_no_se_imprime_la_linea(): void
    {
        $this->make(Doctor::class, ['name' => 'Dr. Sin Registro', 'is_active' => true]);

        $this->assertStringNotContainsString('Registro profesional', $this->hero());
    }

    public function test_no_aparecen_inactivas_no_destacadas_videos_ni_imagenes_sin_archivo(): void
    {
        $this->item('Visible uno', ['sort_order' => 1]);
        $this->item('Visible dos', ['sort_order' => 2]);
        $this->item('Inactiva', ['is_active' => false]);
        $this->item('No destacada', ['is_featured' => false]);
        $this->item('Un video', ['type' => 'video', 'video_url' => 'gallery/videos/clip.mp4']);
        $this->make(GalleryItem::class, ['title' => 'Sin archivo', 'type' => 'single', 'image_path' => 'gallery/no-existe.jpg', 'is_active' => true, 'is_featured' => true]);

        $hero = $this->hero();

        $this->assertStringContainsString('dk-hero-mosaic--2', $hero);
        $this->assertStringContainsString('Resultado de Visible uno', $hero);
        $this->assertStringContainsString('Resultado de Visible dos', $hero);
        foreach (['Inactiva', 'No destacada', 'Un video', 'Sin archivo'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $hero, "{$hidden} no debe salir en el hero");
        }
    }

    public function test_los_enlaces_apuntan_al_servicio_activo_y_sin_servicio_no_hay_enlace(): void
    {
        $active = $this->make(Service::class, ['name' => 'Rinomodelación', 'slug' => 'rinomodelacion', 'is_active' => true]);
        $inactive = $this->make(Service::class, ['name' => 'Oculto', 'slug' => 'oculto', 'is_active' => false]);

        $this->item('Con servicio', ['service_id' => $active->id, 'sort_order' => 1]);
        $this->item('Servicio inactivo', ['service_id' => $inactive->id, 'sort_order' => 2]);
        $this->item('Sin servicio', ['sort_order' => 3]);

        $hero = $this->hero();

        $this->assertStringContainsString('dk-hero-mosaic--3', $hero);
        $this->assertSame(1, substr_count($hero, 'dk-hero-tile-link'));
        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(route('services.show', $active), '#').'" class="dk-hero-tile-inner dk-hero-tile-link">\s*<img[^>]+alt="Resultado de Con servicio"#',
            $hero
        );
        $this->assertStringNotContainsString(route('services.show', $inactive), $hero);
    }

    public function test_la_portada_responde_200_sin_galeria(): void
    {
        $this->get('/')->assertOk()->assertSee('class="dk-hero-media"', false);
    }
}
