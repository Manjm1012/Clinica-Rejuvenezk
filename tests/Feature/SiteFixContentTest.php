<?php

namespace Tests\Feature;

use App\Console\Commands\FixSiteContent;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\GalleryItem;
use App\Models\Lead;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\Testimonial;
use App\Support\CurrentClinic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * php artisan site:fix-content: simulación por defecto, --apply escribe en una transacción,
 * idempotente y condicionado al valor actual.
 */
class SiteFixContentTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private string $longSubtitle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Clinic::query()->orderBy('id')->firstOrFail();
        $this->longSubtitle = str_repeat('Texto viejo de la plataforma comercializable. ', 6);
    }

    private function make(string $class, array $attributes, ?Clinic $clinic = null)
    {
        $model = new $class($attributes);
        $model->clinic_id = ($clinic ?? $this->clinic)->id;
        $model->save();

        return $model;
    }

    private function setting(string $key, string $value, string $group = 'branding', ?Clinic $clinic = null): SiteSetting
    {
        return $this->make(SiteSetting::class, ['group' => $group, 'key' => $key, 'value' => $value, 'type' => 'string', 'label' => $key], $clinic);
    }

    private function settingValue(string $key, ?Clinic $clinic = null): ?string
    {
        return SiteSetting::query()->withoutGlobalScopes()
            ->where('clinic_id', ($clinic ?? $this->clinic)->id)->where('key', $key)->value('value');
    }

    /** Los 8 casos a corregir, en la clínica indicada. */
    private function seedProblems(?Clinic $clinic = null): array
    {
        $this->setting('hero_subtitle', $this->longSubtitle, 'branding', $clinic);
        $this->setting('address', 'Calle 22N #8-50, Popayan', 'contact', $clinic);

        return [
            'bichectomia' => $this->make(Service::class, ['name' => 'Bichectomia', 'slug' => 'bichectomia', 'short_description' => 'x', 'is_active' => true], $clinic),
            'video' => $this->make(GalleryItem::class, ['title' => 'Resultado Toxina Botulinica frente', 'type' => 'video', 'video_url' => 'gallery/videos/a.mp4', 'is_active' => true], $clinic),
            'soon' => $this->make(Service::class, ['name' => 'PROXIMAMENTE', 'slug' => 'proximamente', 'short_description' => '', 'is_active' => true], $clinic),
            'doctor' => $this->make(Doctor::class, ['name' => 'Kevin Maldonado Carbono', 'is_active' => true], $clinic),
        ];
    }

    private function fix(array $options = []): string
    {
        $this->assertSame(0, Artisan::call('site:fix-content', $options));

        return Artisan::output();
    }

    private function snapshot(): array
    {
        return collect(Schema::getTableListing())
            ->reject(fn (string $table) => in_array($table, ['cache', 'cache_locks'], true))
            // En sqlite el listado puede venir con prefijo de esquema ("main.leads").
            ->mapWithKeys(fn (string $table) => [Str::afterLast($table, '.') => DB::table($table)->get()->map(fn ($row) => (array) $row)->all()])
            ->all();
    }

    public function test_simulacion_muestra_los_cambios_y_no_modifica_nada(): void
    {
        $this->seedProblems();
        $before = $this->snapshot();

        $output = $this->fix();

        $this->assertSame($before, $this->snapshot());
        $this->assertStringContainsString('SIMULACIÓN', $output);
        $this->assertStringContainsString('"Bichectomia" → "Bichectomía"', $output);
        $this->assertStringContainsString('branding.seo_city · (vacío) → "Popayán"', $output);
        $this->assertStringContainsString('8 cambio(s) aplicable(s) / 0 aplicado(s).', $output);
        $this->assertStringContainsString('respaldo', $output);
    }

    public function test_apply_aplica_los_ocho_cambios(): void
    {
        $items = $this->seedProblems();

        $output = $this->fix(['--apply' => true]);

        $this->assertStringContainsString('8 cambio(s) aplicable(s) / 8 aplicado(s).', $output);
        $this->assertStringContainsString('php artisan site:audit-content', $output);

        $this->assertSame(FixSiteContent::HERO_SUBTITLE, $this->settingValue('hero_subtitle'));
        $this->assertSame(FixSiteContent::ADDRESS, $this->settingValue('address'));

        $city = SiteSetting::query()->withoutGlobalScopes()->where('clinic_id', $this->clinic->id)->where('key', 'seo_city')->sole();
        $this->assertSame(['branding', 'Popayán', 'string', 'Ciudad para SEO'], [$city->group, $city->value, $city->type, $city->label]);
        $description = SiteSetting::query()->withoutGlobalScopes()->where('clinic_id', $this->clinic->id)->where('key', 'seo_description')->sole();
        $this->assertSame(['branding', FixSiteContent::SEO_DESCRIPTION, 'text', 'Descripción SEO del inicio'], [$description->group, $description->value, $description->type, $description->label]);

        $service = $items['bichectomia']->fresh();
        $this->assertSame('Bichectomía', $service->name);
        $this->assertSame('bichectomia', $service->slug, 'El slug no debe cambiar.');

        $this->assertSame('Resultado Toxina Botulínica frente', $items['video']->fresh()->title);

        $soon = Service::query()->withoutGlobalScopes()->find($items['soon']->id);
        $this->assertNotNull($soon, 'PRÓXIMAMENTE no se borra.');
        $this->assertFalse($soon->is_active);

        $this->assertSame('Dr. Kevin Maldonado Carbono', $items['doctor']->fresh()->name);
    }

    public function test_si_una_correccion_falla_se_revierte_todo(): void
    {
        $this->seedProblems();
        $before = $this->snapshot();

        // El médico se corrige al final: si falla, lo anterior ya escrito debe revertirse.
        Doctor::saving(fn () => throw new \RuntimeException('falla simulada'));

        $this->assertSame(1, Artisan::call('site:fix-content', ['--apply' => true]));
        $this->assertStringContainsString('se revirtieron todos los cambios', Artisan::output());
        $this->assertSame($before, $this->snapshot());
    }

    public function test_es_idempotente(): void
    {
        $this->seedProblems();
        $this->fix(['--apply' => true]);
        $after = $this->snapshot();

        $output = $this->fix(['--apply' => true]);

        $this->assertSame($after, $this->snapshot());
        $this->assertStringContainsString('0 cambio(s) aplicable(s) / 0 aplicado(s).', $output);
        $this->assertStringContainsString('sin cambios', $output);
        $this->assertStringNotContainsString('→ "', $output);
    }

    public function test_no_pisa_valores_ya_corregidos(): void
    {
        $this->setting('hero_subtitle', 'Subtítulo corto escrito a mano.');
        $this->setting('address', 'Carrera 9 #10-20, Popayán', 'contact');
        $this->setting('seo_city', 'Cali');
        $this->setting('seo_description', 'Descripción propia.');
        $bichectomy = $this->make(Service::class, ['name' => 'Bichectomía', 'slug' => 'bichectomia', 'is_active' => true]);
        $lower = $this->make(Service::class, ['name' => 'bichectomia', 'slug' => 'bichectomia-2', 'is_active' => true]);
        $video = $this->make(GalleryItem::class, ['title' => 'Toxina Botulínica', 'type' => 'video', 'is_active' => true]);
        $photo = $this->make(GalleryItem::class, ['title' => 'Toxina Botulinica', 'type' => 'single', 'is_active' => true]);
        $doctor = $this->make(Doctor::class, ['name' => 'Dr. Kevin Maldonado Carbono', 'is_active' => true]);
        $inactive = $this->make(Doctor::class, ['name' => 'Kevin Maldonado Carbono', 'is_active' => false]);
        $before = $this->snapshot();

        $output = $this->fix(['--apply' => true]);

        $this->assertSame($before, $this->snapshot());
        $this->assertStringContainsString('0 cambio(s) aplicable(s) / 0 aplicado(s).', $output);
        $this->assertSame('bichectomia', $lower->fresh()->name, 'Solo cambia el nombre exacto "Bichectomia".');
        $this->assertSame('Toxina Botulinica', $photo->fresh()->title, 'Solo se corrigen videos.');
        $this->assertSame('Kevin Maldonado Carbono', $inactive->fresh()->name, 'Solo el médico activo.');
        $this->assertSame('Bichectomía', $bichectomy->fresh()->name);
        $this->assertSame('Toxina Botulínica', $video->fresh()->title);
        $this->assertSame('Dr. Kevin Maldonado Carbono', $doctor->fresh()->name);
    }

    public function test_rellena_seo_vacio_sin_duplicar_el_ajuste(): void
    {
        $this->setting('seo_city', '   ');

        $this->fix(['--apply' => true, '--only' => 'seo']);

        $rows = SiteSetting::query()->withoutGlobalScopes()->where('clinic_id', $this->clinic->id)->where('key', 'seo_city')->get();
        $this->assertCount(1, $rows);
        $this->assertSame('Popayán', $rows->first()->value);
    }

    public function test_only_filtra_los_grupos(): void
    {
        $items = $this->seedProblems();

        $output = $this->fix(['--apply' => true, '--only' => 'doctor, seo']);

        $this->assertStringContainsString('3 cambio(s) aplicable(s) / 3 aplicado(s).', $output);
        $this->assertSame('Dr. Kevin Maldonado Carbono', $items['doctor']->fresh()->name);
        $this->assertSame('Popayán', $this->settingValue('seo_city'));
        $this->assertSame($this->longSubtitle, $this->settingValue('hero_subtitle'));
        $this->assertSame('Bichectomia', $items['bichectomia']->fresh()->name);
        $this->assertTrue($items['soon']->fresh()->is_active);
    }

    public function test_only_con_grupo_desconocido_no_cambia_nada(): void
    {
        $this->seedProblems();
        $before = $this->snapshot();

        $output = $this->fix(['--apply' => true, '--only' => 'hero,leads']);

        $this->assertSame($before, $this->snapshot());
        $this->assertStringContainsString('Grupo desconocido en --only: leads', $output);
    }

    public function test_no_toca_leads_resenas_clinicas_ni_clinic_name(): void
    {
        $this->seedProblems();
        $this->setting('clinic_name', 'Kevin Maldonado Carbono');
        $this->make(Lead::class, ['name' => 'Lead de ejemplo', 'phone' => '1', 'email' => 'lead@example.com', 'status' => 'new']);
        $this->make(Testimonial::class, ['patient_name' => 'Paciente Demo', 'content' => 'Popayan', 'rating' => 5, 'is_active' => true]);
        $before = $this->snapshot();

        $this->fix(['--apply' => true]);
        $after = $this->snapshot();

        foreach (['leads', 'testimonials', 'clinics', 'users', 'patients', 'faqs', 'doctor_credentials'] as $table) {
            $this->assertSame($before[$table], $after[$table], "No debe tocar {$table}.");
        }
        $this->assertSame('Kevin Maldonado Carbono', $this->settingValue('clinic_name'));
    }

    public function test_solo_corrige_la_clinica_elegida(): void
    {
        // En sqlite (pruebas) site_settings es único por (group, key) sin clínica; en MariaDB es por
        // clínica. Por eso los ajustes de este caso solo existen en la otra clínica.
        $other = Clinic::query()->create(['name' => 'Sede Norte', 'slug' => 'sede-norte', 'is_active' => true]);
        $this->setting('hero_subtitle', $this->longSubtitle, 'branding', $other);
        $mine = $this->make(Doctor::class, ['name' => 'Kevin Maldonado Carbono', 'is_active' => true]);
        $theirs = $this->make(Doctor::class, ['name' => 'Kevin Maldonado Carbono', 'is_active' => true], $other);
        $theirService = $this->make(Service::class, ['name' => 'Bichectomia', 'slug' => 'bichectomia-norte', 'is_active' => true], $other);

        $this->fix(['--apply' => true, '--only' => 'hero,names,doctor']);
        $this->assertSame('Dr. Kevin Maldonado Carbono', $mine->fresh()->name);
        $this->assertSame('Kevin Maldonado Carbono', $theirs->fresh()->name);
        $this->assertSame('Bichectomia', $theirService->fresh()->name);
        $this->assertSame($this->longSubtitle, $this->settingValue('hero_subtitle', $other));

        $output = $this->fix(['--apply' => true, '--only' => 'hero,names,doctor', '--clinic' => $other->id]);
        $this->assertStringContainsString('Clínica #'.$other->id.': Sede Norte', $output);
        $this->assertSame('Dr. Kevin Maldonado Carbono', $theirs->fresh()->name);
        $this->assertSame('Bichectomía', $theirService->fresh()->name);
        $this->assertSame(FixSiteContent::HERO_SUBTITLE, $this->settingValue('hero_subtitle', $other));
    }

    public function test_apply_invalida_la_cache_de_ajustes_de_la_clinica(): void
    {
        $this->seedProblems();
        app()->instance(CurrentClinic::class, new CurrentClinic($this->clinic));
        Cache::flush();

        // El sitio ya tiene en caché los valores viejos.
        $this->assertSame($this->longSubtitle, SiteSetting::get('branding', 'hero_subtitle'));
        $this->assertArrayNotHasKey('seo_city', SiteSetting::group('branding'));

        $this->fix(['--apply' => true]);

        $this->assertSame(FixSiteContent::HERO_SUBTITLE, SiteSetting::get('branding', 'hero_subtitle'));
        $this->assertSame('Popayán', SiteSetting::group('branding')['seo_city']);
        $this->assertSame(FixSiteContent::ADDRESS, SiteSetting::group('contact')['address']);
        $this->assertSame($this->clinic->id, app(CurrentClinic::class)->id(), 'Se restaura la clínica actual previa.');
    }
}
