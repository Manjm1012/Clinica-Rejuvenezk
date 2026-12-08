<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Faq;
use App\Models\GalleryItem;
use App\Models\Lead;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\Testimonial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * php artisan site:audit-content: informe de contenido SOLO DE LECTURA, por clínica.
 */
class SiteAuditContentTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->clinic = Clinic::query()->orderBy('id')->firstOrFail();
    }

    private function make(string $class, array $attributes, ?Clinic $clinic = null)
    {
        $model = new $class($attributes);
        $model->clinic_id = ($clinic ?? $this->clinic)->id;
        $model->save();

        return $model;
    }

    private function setting(string $key, string $value, string $group = 'branding'): void
    {
        $this->make(SiteSetting::class, ['group' => $group, 'key' => $key, 'value' => $value, 'type' => 'string']);
    }

    /** Ejecuta el comando con --json y devuelve [código de salida, informe]. */
    private function audit(array $options = []): array
    {
        $code = Artisan::call('site:audit-content', ['--json' => true] + $options);

        return [$code, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)];
    }

    private function check(array $report, string $key, ?int $clinicId = null): array
    {
        $clinic = collect($report['clinics'])->firstWhere('id', $clinicId ?? $this->clinic->id);
        $this->assertNotNull($clinic, 'La clínica no aparece en el informe.');

        $check = collect($clinic['checks'])->firstWhere('key', $key);
        $this->assertNotNull($check, "No existe el chequeo {$key}.");

        return $check;
    }

    public function test_detecta_resenas_y_leads_de_ejemplo_con_sus_ids(): void
    {
        $demo = $this->make(Testimonial::class, ['patient_name' => 'Paciente Demo', 'content' => 'x', 'rating' => 5, 'is_active' => true]);
        $this->make(Testimonial::class, ['patient_name' => 'Laura Gómez', 'content' => 'x', 'rating' => 5, 'is_active' => true]);
        $byName = $this->make(Lead::class, ['name' => 'TEST lead', 'phone' => '1', 'email' => 'real@correo.co', 'status' => 'new']);
        $byEmail = $this->make(Lead::class, ['name' => 'Ana', 'phone' => '2', 'email' => 'demo@correo.co', 'status' => 'new']);
        $this->make(Lead::class, ['name' => 'Carlos', 'phone' => '3', 'email' => 'carlos@correo.co', 'status' => 'new']);

        [$code, $report] = $this->audit();

        $this->assertSame(0, $code);
        $testimonials = $this->check($report, 'demo_testimonials');
        $this->assertSame('pendiente', $testimonials['status']);
        $this->assertSame([$demo->id], $testimonials['details']['ids']);

        $leads = $this->check($report, 'demo_leads');
        $this->assertSame('pendiente', $leads['status']);
        $this->assertSame([$byName->id, $byEmail->id], $leads['details']['ids']);
    }

    public function test_detecta_ejemplo_y_example_como_palabras_completas_sin_falsos_positivos(): void
    {
        $seeded = $this->make(Lead::class, ['name' => 'Lead de ejemplo', 'phone' => '1', 'email' => 'lead@example.com', 'status' => 'new']);
        $byEmail = $this->make(Lead::class, ['name' => 'Rosa', 'phone' => '2', 'email' => 'rosa@EXAMPLE.org', 'status' => 'new']);
        $accented = $this->make(Lead::class, ['name' => 'Paciente EJÉMPLO', 'phone' => '3', 'status' => 'new']);
        // Contienen las letras pero no la palabra: no deben marcarse.
        $this->make(Lead::class, ['name' => 'Celeste Testa', 'phone' => '4', 'email' => 'celeste@ejemplos-reales.co', 'status' => 'new']);
        $this->make(Lead::class, ['name' => 'Demóstenes', 'phone' => '5', 'email' => 'contest@examples.co', 'status' => 'new']);

        $testimonial = $this->make(Testimonial::class, ['patient_name' => 'Reseña de Ejemplo', 'content' => 'x', 'rating' => 5, 'is_active' => true]);
        $this->make(Testimonial::class, ['patient_name' => 'Ernesto Testón', 'content' => 'x', 'rating' => 5, 'is_active' => true]);

        [, $report] = $this->audit();

        $this->assertSame([$seeded->id, $byEmail->id, $accented->id], $this->check($report, 'demo_leads')['details']['ids']);
        $this->assertSame([$testimonial->id], $this->check($report, 'demo_testimonials')['details']['ids']);
    }

    public function test_servicio_activo_sin_imagen_o_con_archivo_inexistente(): void
    {
        Storage::disk('public')->put('services/ok.jpg', 'imagen');
        $this->make(Service::class, ['name' => 'Bótox', 'slug' => 'botox', 'short_description' => 'Corto', 'image_path' => 'services/ok.jpg', 'is_active' => true]);
        $empty = $this->make(Service::class, ['name' => 'Peeling', 'slug' => 'peeling', 'short_description' => 'Corto', 'is_active' => true]);
        $gone = $this->make(Service::class, ['name' => 'Láser', 'slug' => 'laser', 'short_description' => 'Corto', 'image_path' => 'services/borrado.jpg', 'is_active' => true]);
        $this->make(Service::class, ['name' => 'Inactivo', 'slug' => 'inactivo', 'short_description' => 'Corto', 'is_active' => false]);

        [, $report] = $this->audit();

        $check = $this->check($report, 'services_image');
        $this->assertSame('pendiente', $check['status']);
        $this->assertSame([$empty->id, $gone->id], array_column($check['details']['servicios'], 'id'));
    }

    public function test_nombre_sospechoso_y_descripcion_corta_vacia_o_larga(): void
    {
        $soon = $this->make(Service::class, ['name' => 'PRÓXIMAMENTE', 'slug' => 'pronto', 'short_description' => '', 'is_active' => true]);
        $long = $this->make(Service::class, ['name' => 'Lorem ipsum', 'slug' => 'lorem', 'short_description' => str_repeat('a', 121), 'is_active' => true]);
        $this->make(Service::class, ['name' => 'Testosterona bioidéntica', 'slug' => 'testo', 'short_description' => 'Bien', 'is_active' => true]);

        [, $report] = $this->audit();

        $suspicious = $this->check($report, 'services_suspicious_name');
        $this->assertSame('pendiente', $suspicious['status']);
        // "Testosterona" no cuenta como "test": se comparan palabras completas.
        $this->assertSame([$soon->id, $long->id], array_column($suspicious['details']['servicios'], 'id'));

        $descriptions = $this->check($report, 'services_short_description');
        $this->assertSame('pendiente', $descriptions['status']);
        $this->assertSame(['vacía', '121 caracteres'], array_column($descriptions['details']['servicios'], 'problema'));
    }

    public function test_menos_de_dos_imagenes_destacadas_unicas_queda_pendiente(): void
    {
        Storage::disk('public')->put('gallery/a.jpg', 'imagen');
        Storage::disk('public')->put('gallery/b.jpg', 'imagen');

        // Dos destacadas con la misma imagen cuentan como una sola.
        $this->make(GalleryItem::class, ['title' => 'Uno', 'type' => 'single', 'image_path' => 'gallery/a.jpg', 'is_featured' => true, 'is_active' => true]);
        $this->make(GalleryItem::class, ['title' => 'Copia', 'type' => 'single', 'image_path' => 'gallery/a.jpg', 'is_featured' => true, 'is_active' => true]);
        $this->make(GalleryItem::class, ['title' => 'Sin destacar', 'type' => 'single', 'image_path' => 'gallery/b.jpg', 'is_featured' => false, 'is_active' => true]);

        [, $report] = $this->audit();
        $check = $this->check($report, 'gallery_featured');
        $this->assertSame('pendiente', $check['status']);
        $this->assertStringContainsString('1 imagen', $check['message']);

        $this->make(GalleryItem::class, ['title' => 'Dos', 'type' => 'single', 'image_path' => 'gallery/b.jpg', 'is_featured' => true, 'is_active' => true]);

        [, $report] = $this->audit();
        $check = $this->check($report, 'gallery_featured');
        $this->assertSame('ok', $check['status']);
        $this->assertStringContainsString('ideal 4', $check['message']);
    }

    public function test_videos_activos_con_archivo_inexistente(): void
    {
        Storage::disk('public')->put('gallery/videos/ok.mp4', 'video');
        $this->make(GalleryItem::class, ['title' => 'Ok', 'type' => 'video', 'video_url' => 'gallery/videos/ok.mp4', 'is_active' => true]);
        $missing = $this->make(GalleryItem::class, ['title' => 'Roto', 'type' => 'video', 'video_url' => 'gallery/videos/no.mp4', 'is_active' => true]);
        $this->make(GalleryItem::class, ['title' => 'YouTube', 'type' => 'video', 'video_url' => 'https://youtu.be/abcdef123', 'is_active' => true]);

        [, $report] = $this->audit();

        $check = $this->check($report, 'gallery_videos');
        $this->assertSame('pendiente', $check['status']);
        $states = collect($check['details']['videos'])->pluck('estado', 'id');
        $this->assertSame('archivo inexistente', $states[$missing->id]);
        $this->assertSame(['ok', 'archivo inexistente', 'externo (no se verifica)'], $states->values()->all());
    }

    public function test_hero_subtitle_largo_y_direccion_sin_tilde(): void
    {
        $this->setting('hero_subtitle', str_repeat('palabra ', 30));
        $this->setting('address', 'Calle 5, Popayan', 'contact');

        [, $report] = $this->audit();

        $subtitle = $this->check($report, 'hero_subtitle');
        $this->assertSame('pendiente', $subtitle['status']);
        $this->assertSame(239, $subtitle['details']['caracteres']); // se mide sin espacios finales

        $this->assertSame('pendiente', $this->check($report, 'address')['status']);
    }

    public function test_hero_subtitle_corto_y_ajustes_completos_quedan_ok(): void
    {
        Storage::disk('public')->put('branding/og.jpg', 'imagen');
        $this->setting('hero_subtitle', 'Resultados naturales.');
        $this->setting('address', 'Calle 5, Popayán', 'contact');
        $this->setting('whatsapp_url', 'https://wa.me/573000000000', 'contact');
        $this->setting('og_image_url', 'branding/og.jpg');

        [, $report] = $this->audit();

        foreach (['hero_subtitle', 'address', 'whatsapp', 'og_image_url'] as $key) {
            $this->assertSame('ok', $this->check($report, $key)['status'], $key);
        }
        $this->assertSame('pendiente', $this->check($report, 'seo_city')['status']);
    }

    public function test_nombres_de_personas_distintas_se_marcan(): void
    {
        $this->make(Doctor::class, ['name' => 'Kevin Rejuvenezk', 'is_active' => true]);
        $this->setting('clinic_name', 'Dr. Kevin Rejuvenezk');

        [, $report] = $this->audit();
        $this->assertSame('ok', $this->check($report, 'names')['status']);

        SiteSetting::query()->withoutGlobalScopes()->where('key', 'clinic_name')->update(['value' => 'Dra. María Pérez']);

        [, $report] = $this->audit();
        $check = $this->check($report, 'names');
        $this->assertSame('pendiente', $check['status']);
        $this->assertSame('Dra. María Pérez', $check['details']['valores']['título del encabezado']);
    }

    public function test_perfil_del_medico_faq_banners_y_tildes(): void
    {
        $this->make(Doctor::class, ['name' => 'Kevin', 'specialty' => 'Medicina estética', 'is_active' => true]);
        $this->make(Faq::class, ['question' => '¿Duele?', 'answer' => 'No.', 'is_active' => true]);
        Storage::disk('public')->put('banners/1.jpg', 'imagen');
        $this->setting('home_banner_1_image', 'banners/1.jpg');
        $this->setting('home_banner_2_image', 'banners/no-existe.jpg');
        $service = $this->make(Service::class, ['name' => 'Bichectomia y ultrasonido', 'slug' => 'bichectomia', 'short_description' => 'x', 'is_active' => true]);

        [, $report] = $this->audit();

        $this->assertSame('ok', $this->check($report, 'doctor_specialty')['status']);
        $this->assertSame('pendiente', $this->check($report, 'doctor_bio')['status']);
        $this->assertSame('pendiente', $this->check($report, 'doctor_photo')['status']);
        $this->assertSame(1, $this->check($report, 'faqs')['details']['total']);

        $banners = $this->check($report, 'home_banners');
        $this->assertSame('ok', $banners['status']);
        $this->assertStringContainsString('1 de 3', $banners['message']);

        $accents = $this->check($report, 'accents');
        $this->assertSame('pendiente', $accents['status']);
        $this->assertSame($service->id, $accents['details']['textos'][0]['id']);
        $this->assertSame(['Bichectomia' => 'bichectomía'], $accents['details']['textos'][0]['sugerencia']);
    }

    public function test_audita_cada_clinica_activa_o_solo_la_indicada(): void
    {
        $other = Clinic::query()->create(['name' => 'Sede Norte', 'slug' => 'sede-norte', 'is_active' => true]);
        $this->make(Testimonial::class, ['patient_name' => 'Demo Norte', 'content' => 'x', 'rating' => 5, 'is_active' => true], $other);

        [, $report] = $this->audit();
        $this->assertSame([$this->clinic->id, $other->id], array_column($report['clinics'], 'id'));
        $this->assertSame('ok', $this->check($report, 'demo_testimonials')['status']);
        $this->assertSame('pendiente', $this->check($report, 'demo_testimonials', $other->id)['status']);

        [, $report] = $this->audit(['--clinic' => $other->id]);
        $this->assertSame(['Sede Norte'], array_column($report['clinics'], 'name'));
    }

    public function test_no_modifica_la_base_de_datos_ni_archivos(): void
    {
        Storage::disk('public')->put('gallery/a.jpg', 'imagen');
        $this->make(Testimonial::class, ['patient_name' => 'Paciente Demo', 'content' => 'x', 'rating' => 5, 'is_active' => true]);
        $this->make(Lead::class, ['name' => 'test', 'phone' => '1', 'status' => 'new']);
        $this->make(Service::class, ['name' => 'PROXIMAMENTE', 'slug' => 'p', 'is_active' => true]);
        $this->make(GalleryItem::class, ['title' => 'Uno', 'type' => 'single', 'image_path' => 'gallery/a.jpg', 'is_featured' => true, 'is_active' => true]);
        $this->setting('hero_subtitle', str_repeat('x', 300));

        $snapshot = fn () => collect(Schema::getTableListing())
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])
            ->all();
        $rows = fn () => [
            DB::table('site_settings')->orderBy('id')->get()->toArray(),
            DB::table('services')->orderBy('id')->get()->toArray(),
            DB::table('leads')->orderBy('id')->get()->toArray(),
        ];

        $countsBefore = $snapshot();
        $rowsBefore = $rows();
        $filesBefore = Storage::disk('public')->allFiles();

        $this->assertSame(0, Artisan::call('site:audit-content'));
        $this->assertSame(0, Artisan::call('site:audit-content', ['--json' => true]));

        $this->assertSame($countsBefore, $snapshot());
        $this->assertEquals($rowsBefore, $rows());
        $this->assertSame($filesBefore, Storage::disk('public')->allFiles());
    }

    public function test_salida_de_texto_con_marcas_y_resumen_de_pendientes(): void
    {
        $this->make(Testimonial::class, ['patient_name' => 'Demo', 'content' => 'x', 'rating' => 5, 'is_active' => true]);

        $this->assertSame(0, Artisan::call('site:audit-content'));
        $output = Artisan::output();

        $this->assertStringContainsString('Clínica #'.$this->clinic->id, $output);
        $this->assertStringContainsString('✔ OK', $output);
        $this->assertStringContainsString('✖ PENDIENTE', $output);
        $this->assertMatchesRegularExpression('/\d+ pendientes\./', $output);
        $this->assertStringContainsString('solo lectura', $output);
    }
}
