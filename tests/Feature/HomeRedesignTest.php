<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\GalleryItem;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\View\TreatmentZones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Portada rediseñada: tratamientos por zona, valoración, videos del doctor y catálogo filtrado. */
class HomeRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function make(string $class, array $attributes)
    {
        $model = new $class($attributes);
        $model->clinic_id = Clinic::query()->orderBy('id')->firstOrFail()->id;
        $model->save();

        return $model;
    }

    private function service(string $name, string $slug, bool $active = true): Service
    {
        return $this->make(Service::class, ['name' => $name, 'slug' => $slug, 'is_active' => $active]);
    }

    public function test_los_tratamientos_se_agrupan_por_zona_y_solo_salen_zonas_con_servicios(): void
    {
        $lips = $this->service('Hidratación de labios', 'hidratacion-de-labios');
        $this->service('Rinomodelación', 'rinomodelacion');
        $this->service('Sculptra oculta', 'sculptra', active: false);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-zone-card'));
        $this->assertSame(1, substr_count($html, 'aria-expanded="true" aria-controls="zona-'));
        $this->assertStringContainsString('href="'.route('services.show', $lips).'"', $html);
        $this->assertStringContainsString('href="'.route('services.index', ['zona' => 'labios']).'"', $html);
        $this->assertStringNotContainsString('id="zona-piel"', $html);
        $this->assertStringNotContainsString('Sculptra oculta', $html);
        $this->assertStringNotContainsString('Más tratamientos', $html);
    }

    public function test_un_servicio_sin_zona_aparece_en_mas_tratamientos(): void
    {
        $this->service('Tratamiento nuevo', 'tratamiento-nuevo');

        $this->get('/')->assertOk()->assertSee('Más tratamientos')->assertSee('Tratamiento nuevo');
    }

    public function test_ningun_slug_esta_en_dos_zonas(): void
    {
        $slugs = collect(TreatmentZones::ZONES)->pluck('slugs')->flatten();

        $this->assertSame([], $slugs->duplicates()->values()->all());
    }

    public function test_el_catalogo_se_filtra_por_zona_y_una_zona_desconocida_muestra_todo(): void
    {
        $category = $this->make(ServiceCategory::class, ['name' => 'Facial', 'slug' => 'facial', 'is_active' => true]);
        foreach ([['Hidratación de labios', 'hidratacion-de-labios'], ['Rinomodelación', 'rinomodelacion']] as [$name, $slug]) {
            $this->service($name, $slug)->update(['service_category_id' => $category->id]);
        }

        $this->get('/servicios?zona=labios')->assertOk()
            ->assertSee('<h3>Hidratación de labios</h3>', false)->assertDontSee('<h3>Rinomodelación</h3>', false)
            ->assertSee('Ver todo el catálogo');

        foreach (['/servicios?zona=otra', '/servicios?zona[]=labios', '/servicios'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('<h3>Hidratación de labios</h3>', false)->assertSee('<h3>Rinomodelación</h3>', false);
        }
    }

    public function test_los_videos_van_en_su_seccion_y_no_se_repiten_en_resultados(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('gallery/videos/clip.mp4', 'x');
        $this->make(GalleryItem::class, ['title' => 'Blefaroplastia', 'type' => 'video', 'video_url' => 'gallery/videos/clip.mp4', 'is_active' => true]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('id="videos"', $html);
        $this->assertSame(1, substr_count($html, 'gallery/videos/clip.mp4'));
        $this->assertStringNotContainsString('Caso real', $html); // el video es del doctor, no de un paciente
    }

    public function test_sin_videos_no_hay_seccion_ni_enlace_roto(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('id="videos"', $html);
        $this->assertStringNotContainsString('href="#videos"', $html);
    }

    public function test_las_fotos_de_la_portada_existen(): void
    {
        $this->service('Hidratación de labios', 'hidratacion-de-labios');
        preg_match_all('#images/portada/[a-z-]+\.webp#', $this->get('/')->getContent(), $matches);

        $this->assertNotEmpty($matches[0]);
        foreach ([...$matches[0], ...collect(TreatmentZones::ZONES)->map(fn ($zone, $key) => "images/portada/{$key}.webp")] as $path) {
            $this->assertFileExists(public_path($path));
        }
    }
}
