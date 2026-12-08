<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\GalleryItem;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Support\CurrentClinic;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Correcciones de contenido puntuales y seguras para una clínica.
 *
 * Por defecto SOLO SIMULA: muestra cada cambio "antes → después" y no escribe nada.
 * Con --apply escribe todo en una sola transacción (si algo falla, no queda nada a medias).
 *
 * Cada corrección está condicionada al valor actual (idempotente): si alguien ya corrigió el
 * dato a mano, no se pisa. Nunca borra registros; no toca leads, reseñas, pacientes, usuarios,
 * imágenes, credenciales, FAQ, descripciones cortas, clinic_name ni la tabla de clínicas.
 */
class FixSiteContent extends Command
{
    protected $signature = 'site:fix-content
        {--apply : Escribe los cambios (sin esta opción solo se simulan)}
        {--clinic= : ID de la clínica (por defecto, la primera clínica activa)}
        {--only= : Grupos separados por comas: hero,address,seo,names,proximamente,doctor (por defecto, todos)}';

    protected $description = 'Corrige contenido puntual (simulación por defecto; --apply para escribir).';

    public const GROUPS = ['hero', 'address', 'seo', 'names', 'proximamente', 'doctor'];

    public const HERO_SUBTITLE = 'Medicina estética facial y corporal en Popayán. Valoración personalizada con médico certificado y resultados naturales.';

    public const ADDRESS = 'Calle 22N #8-50, Barrio Ciudad Jardín, Popayán, Cauca';

    public const SEO_CITY = 'Popayán';

    public const SEO_DESCRIPTION = 'Medicina estética facial y corporal en Popayán con médico certificado. Valoración personalizada, tratamientos seguros y resultados naturales.';

    private const HERO_SUBTITLE_MAX = 210;

    private int $clinicId;

    public function handle(): int
    {
        $groups = $this->groups();
        if ($groups === null) {
            return self::SUCCESS;
        }

        $clinic = $this->clinic();
        if (! $clinic) {
            $this->warn('No se encontró la clínica (revisa --clinic o que exista una clínica activa). No se cambió nada.');

            return self::SUCCESS;
        }

        $this->clinicId = $clinic->id;
        $apply = (bool) $this->option('apply');

        // Se fija la clínica "actual" para que el scope multi-clínica y la invalidación de caché
        // de SiteSetting usen esta clínica, igual que en una petición web.
        $previous = app()->bound(CurrentClinic::class) ? app(CurrentClinic::class) : null;
        app()->instance(CurrentClinic::class, new CurrentClinic($clinic));

        try {
            return $this->fixClinic($clinic, $groups, $apply);
        } finally {
            $previous
                ? app()->instance(CurrentClinic::class, $previous)
                : app()->forgetInstance(CurrentClinic::class);
        }
    }

    private function fixClinic(Clinic $clinic, array $groups, bool $apply): int
    {
        $this->info(($apply ? 'APLICANDO' : 'SIMULACIÓN (no se escribe nada)')." · Clínica #{$clinic->id}: {$clinic->name}");

        $plan = [];
        foreach ($groups as $group) {
            $this->newLine();
            $this->line('<options=bold>'.$this->groupLabel($group).'</>');

            $items = match ($group) {
                'hero' => $this->planHero(),
                'address' => $this->planAddress(),
                'seo' => $this->planSeo(),
                'names' => $this->planNames(),
                'proximamente' => $this->planProximamente(),
                'doctor' => $this->planDoctor(),
            };

            foreach ($items as $item) {
                if ($item['apply'] === null) {
                    $this->line("   <fg=gray>· {$item['field']} · sin cambios ({$item['reason']})</>");

                    continue;
                }

                $this->line("   <fg=yellow>→</> {$item['field']} · ".$this->show($item['before']).' → '.$this->show($item['after']));
                $plan[] = $item;
            }
        }

        $applied = 0;

        if ($apply && $plan !== []) {
            try {
                DB::transaction(function () use ($plan, &$applied): void {
                    foreach ($plan as $item) {
                        ($item['apply'])();
                        $applied++;
                    }
                });
            } catch (Throwable $e) {
                $this->newLine();
                $this->error('Falló una corrección; se revirtieron todos los cambios. Detalle: '.$e->getMessage());

                return self::FAILURE;
            }

            // Los guardados ya limpian la caché de cada ajuste; se repite tras el commit por si
            // una visita volvió a cachear el valor viejo mientras la transacción seguía abierta.
            foreach ($plan as $item) {
                if (isset($item['setting'])) {
                    SiteSetting::clearCache(...$item['setting']);
                }
            }
        }

        $this->newLine();
        $this->line(count($plan).' cambio(s) aplicable(s) / '.$applied.' aplicado(s).');

        if (! $apply && $plan !== []) {
            $this->line('Para escribirlos: haz un respaldo de la base y ejecuta de nuevo con --apply.');
        }
        if ($apply) {
            $this->line('Revisa el resultado con: php artisan site:audit-content --clinic='.$clinic->id);
        }

        return self::SUCCESS;
    }

    /* ------------------------------------------------------------------ Correcciones */

    private function planHero(): array
    {
        $setting = $this->setting('hero_subtitle', 'branding');

        if (! $setting) {
            return [$this->unchanged('hero_subtitle', 'no existe; el sitio usa el texto por defecto')];
        }

        $length = mb_strlen(trim((string) $setting->value));
        if ($length <= self::HERO_SUBTITLE_MAX) {
            return [$this->unchanged('hero_subtitle', "{$length} caracteres, dentro del máximo")];
        }

        return [$this->updateSetting($setting, self::HERO_SUBTITLE)];
    }

    private function planAddress(): array
    {
        $setting = $this->setting('address', 'contact');

        if (! $setting || ! preg_match('/(?<!\p{L})popayan(?!\p{L})/iu', (string) $setting->value)) {
            return [$this->unchanged('address', $setting ? 'ya estaba corregido' : 'no existe')];
        }

        return [$this->updateSetting($setting, self::ADDRESS)];
    }

    private function planSeo(): array
    {
        return [
            $this->fillSetting('seo_city', self::SEO_CITY, 'string', 'Ciudad para SEO'),
            $this->fillSetting('seo_description', self::SEO_DESCRIPTION, 'text', 'Descripción SEO del inicio'),
        ];
    }

    private function planNames(): array
    {
        $items = [];

        // Solo el nombre exacto; el slug no se toca (las URL siguen igual). La comparación se hace
        // en PHP: en MySQL/MariaDB "Bichectomía" = "Bichectomia" por la intercalación, y eso
        // rompería la idempotencia.
        $services = $this->scoped(Service::class)->orderBy('id')->get()
            ->filter(fn (Service $s) => $s->name === 'Bichectomia');
        foreach ($services as $service) {
            $items[] = $this->change("servicio #{$service->id} · nombre", $service->name, 'Bichectomía', function () use ($service): void {
                $service->name = 'Bichectomía';
                $service->save();
            });
        }
        if ($services->isEmpty()) {
            $items[] = $this->unchanged('servicio "Bichectomia"', 'ya estaba corregido o no existe');
        }

        $videos = $this->scoped(GalleryItem::class)->where('type', 'video')->orderBy('id')->get()
            ->filter(fn (GalleryItem $item) => str_contains((string) $item->title, 'Toxina Botulinica'));
        foreach ($videos as $video) {
            $after = str_replace('Toxina Botulinica', 'Toxina Botulínica', $video->title);
            $items[] = $this->change("galería #{$video->id} · título", $video->title, $after, function () use ($video, $after): void {
                $video->title = $after;
                $video->save();
            });
        }
        if ($videos->isEmpty()) {
            $items[] = $this->unchanged('video "Toxina Botulinica"', 'ya estaba corregido o no existe');
        }

        return $items;
    }

    private function planProximamente(): array
    {
        $services = $this->scoped(Service::class)->where('is_active', true)->orderBy('id')->get()
            ->filter(fn (Service $s) => Str::lower(Str::ascii(trim((string) $s->name))) === 'proximamente');

        if ($services->isEmpty()) {
            return [$this->unchanged('servicio "PRÓXIMAMENTE"', 'no hay ninguno activo')];
        }

        // Se desactiva, nunca se borra.
        return $services->map(fn (Service $service) => $this->change("servicio #{$service->id} \"{$service->name}\" · activo", 'sí', 'no', function () use ($service): void {
            $service->is_active = false;
            $service->save();
        }))->values()->all();
    }

    private function planDoctor(): array
    {
        $doctors = $this->scoped(Doctor::class)->where('is_active', true)->orderBy('id')->get()
            ->filter(fn (Doctor $d) => $d->name === 'Kevin Maldonado Carbono');

        if ($doctors->isEmpty()) {
            return [$this->unchanged('médico "Kevin Maldonado Carbono"', 'ya estaba corregido o no existe')];
        }

        return $doctors->map(fn (Doctor $doctor) => $this->change("médico #{$doctor->id} · nombre", $doctor->name, 'Dr. Kevin Maldonado Carbono', function () use ($doctor): void {
            $doctor->name = 'Dr. Kevin Maldonado Carbono';
            $doctor->save();
        }))->values()->all();
    }

    /* ------------------------------------------------------------------ Ajustes */

    /** Ajuste de la clínica; si la clave está en otro grupo también se encuentra (se prefiere $group). */
    private function setting(string $key, string $group): ?SiteSetting
    {
        return $this->scoped(SiteSetting::class)
            ->where('key', $key)
            ->orderBy('id')
            ->get()
            ->sortBy(fn (SiteSetting $s) => $s->group === $group ? 0 : 1)
            ->first();
    }

    private function updateSetting(SiteSetting $setting, string $value): array
    {
        return $this->change("{$setting->group}.{$setting->key}", $setting->value, $value, function () use ($setting, $value): void {
            // save() dispara el evento "saved" del modelo, que invalida la caché del ajuste.
            $setting->value = $value;
            $setting->save();
        }) + ['setting' => [$setting->group, $setting->key]];
    }

    /** Crea el ajuste si no existe, o lo rellena si está vacío. Si ya tiene valor, no se toca. */
    private function fillSetting(string $key, string $value, string $type, string $label): array
    {
        $setting = $this->setting($key, 'branding');

        if ($setting && trim((string) $setting->value) !== '') {
            return $this->unchanged($key, 'ya tiene valor');
        }

        if ($setting) {
            return $this->updateSetting($setting, $value);
        }

        return $this->change("branding.{$key}", null, $value, function () use ($key, $value, $type, $label): void {
            // SiteSetting::set usa la clínica actual e invalida la caché.
            SiteSetting::set('branding', $key, $value, $type, $label);
        }) + ['setting' => ['branding', $key]];
    }

    /* ------------------------------------------------------------------ Utilidades */

    private function scoped(string $model): Builder
    {
        return $model::query()->withoutGlobalScope('clinic')->where('clinic_id', $this->clinicId);
    }

    private function change(string $field, ?string $before, string $after, callable $apply): array
    {
        return ['field' => $field, 'before' => $before, 'after' => $after, 'apply' => $apply];
    }

    private function unchanged(string $field, string $reason): array
    {
        return ['field' => $field, 'reason' => $reason, 'apply' => null];
    }

    private function show(?string $value): string
    {
        return $value === null || trim($value) === '' ? '(vacío)' : '"'.Str::limit(trim($value), 90).'"';
    }

    private function groups(): ?array
    {
        $only = trim((string) $this->option('only'));
        if ($only === '') {
            return self::GROUPS;
        }

        $groups = array_values(array_unique(array_filter(array_map(fn ($g) => Str::lower(trim($g)), explode(',', $only)))));
        $unknown = array_diff($groups, self::GROUPS);

        if ($unknown !== [] || $groups === []) {
            $this->error('Grupo desconocido en --only: '.implode(', ', $unknown).'. Usa: '.implode(',', self::GROUPS).'. No se cambió nada.');

            return null;
        }

        // Se respeta el orden canónico.
        return array_values(array_intersect(self::GROUPS, $groups));
    }

    private function clinic(): ?Clinic
    {
        $id = $this->option('clinic');

        return $id !== null && $id !== ''
            ? Clinic::query()->whereKey((int) $id)->first()
            : Clinic::query()->where('is_active', true)->orderBy('id')->first();
    }

    private function groupLabel(string $group): string
    {
        return match ($group) {
            'hero' => '1. Subtítulo del inicio (hero)',
            'address' => '2. Dirección',
            'seo' => '3–4. Ciudad y descripción SEO',
            'names' => '5–6. Tildes en nombres (servicio y video)',
            'proximamente' => '7. Servicios "PRÓXIMAMENTE"',
            'doctor' => '8. Nombre del médico',
        };
    }
}
