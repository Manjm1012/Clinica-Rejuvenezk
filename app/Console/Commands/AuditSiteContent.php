<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Faq;
use App\Models\GalleryItem;
use App\Models\Lead;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\Testimonial;
use App\Support\Media;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Auditoría de contenido SOLO DE LECTURA.
 *
 * Revisa lo cargado en el panel (datos de ejemplo, nombres, servicios, galería, médico,
 * ajustes, FAQ y banners) y muestra qué falta o está mal. No escribe en la base de datos
 * ni en archivos: consulta los modelos directamente (sin SiteSetting::get/group, que usan
 * la caché) y todo se ejecuta dentro de una transacción que se revierte al final como red
 * de seguridad.
 *
 * Clínicas: sin --clinic se auditan todas las clínicas activas; con --clinic=ID solo esa
 * (aunque esté inactiva). Cada consulta se filtra por clinic_id de forma explícita.
 */
class AuditSiteContent extends Command
{
    protected $signature = 'site:audit-content
        {--clinic= : ID de la clínica a auditar (por defecto, todas las activas)}
        {--json : Salida en JSON}';

    protected $description = 'Revisa el contenido cargado y muestra qué falta o está mal (solo lectura).';

    /** Palabras frecuentes que suelen escribirse sin tilde (sin tilde => con tilde). */
    private const ACCENT_HINTS = [
        'bichectomia' => 'bichectomía', 'botulinica' => 'botulínica', 'popayan' => 'Popayán',
        'estetica' => 'estética', 'cirugia' => 'cirugía', 'acido' => 'ácido',
        'hialuronico' => 'hialurónico', 'rinomodelacion' => 'rinomodelación',
        'armonizacion' => 'armonización', 'depilacion' => 'depilación', 'valoracion' => 'valoración',
        'liposuccion' => 'liposucción', 'criolipolisis' => 'criolipólisis', 'quimico' => 'químico',
        'hidratacion' => 'hidratación', 'tecnologia' => 'tecnología', 'medico' => 'médico',
        'medica' => 'médica', 'clinica' => 'clínica', 'gluteos' => 'glúteos',
        'bioestimulacion' => 'bioestimulación', 'reduccion' => 'reducción',
        'aplicacion' => 'aplicación', 'laser' => 'láser',
    ];

    /** Palabras completas que delatan reseñas o leads de ejemplo (nombre o correo). */
    private const DEMO_WORDS = ['demo', 'test', 'ejemplo', 'example'];

    private const SUSPICIOUS_WORDS = ['proximamente', 'demo', 'test', 'lorem'];

    private const HERO_SUBTITLE_MAX = 210;

    private const SHORT_DESCRIPTION_MAX = 120;

    public function handle(): int
    {
        $clinics = $this->clinics();

        DB::beginTransaction();

        try {
            $report = $clinics->map(fn (Clinic $clinic) => [
                'id' => $clinic->id,
                'name' => $clinic->name,
                'checks' => $this->audit($clinic),
            ])->values()->all();
        } finally {
            // Red de seguridad: aunque nada escribe, cualquier cambio accidental se descarta.
            DB::rollBack();
        }

        $pending = collect($report)->sum(fn ($clinic) => collect($clinic['checks'])->where('status', 'pendiente')->count());

        if ($this->option('json')) {
            $this->line(json_encode(['clinics' => $report, 'pendientes' => $pending], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->render($report, $pending);

        // Siempre 0: es un informe, no una validación que deba romper un despliegue.
        return self::SUCCESS;
    }

    private function clinics()
    {
        $id = $this->option('clinic');

        if ($id !== null && $id !== '') {
            return Clinic::query()->whereKey((int) $id)->get();
        }

        return Clinic::query()->where('is_active', true)->orderBy('id')->get();
    }

    private function audit(Clinic $clinic): array
    {
        $settings = $this->settings($clinic->id);
        $checks = [];

        array_push($checks, ...$this->demoChecks($clinic->id));
        $checks[] = $this->nameCheck($clinic, $settings);
        array_push($checks, ...$this->serviceChecks($clinic->id));
        $checks[] = $this->accentCheck($clinic->id);
        array_push($checks, ...$this->galleryChecks($clinic->id));
        array_push($checks, ...$this->doctorChecks($clinic->id));
        array_push($checks, ...$this->settingChecks($settings));
        $checks[] = $this->faqCheck($clinic->id);
        $checks[] = $this->bannerCheck($settings);

        return $checks;
    }

    /* ------------------------------------------------------------------ 1. Datos demo */

    private function demoChecks(int $clinicId): array
    {
        // Se filtra en PHP (no con LIKE) para buscar palabras completas sin tildes ni mayúsculas:
        // "Celeste" o "Testosterona" no cuentan; "Lead de ejemplo" o "lead@example.com" sí.
        $testimonials = $this->scoped(Testimonial::class, $clinicId)
            ->select(['id', 'patient_name'])->orderBy('id')->cursor()
            ->filter(fn ($t) => $this->isDemoText($t->patient_name))
            ->pluck('id')->values()->all();

        $leads = $this->scoped(Lead::class, $clinicId)
            ->select(['id', 'name', 'email'])->orderBy('id')->cursor()
            ->filter(fn ($l) => $this->isDemoText($l->name) || $this->isDemoText($l->email))
            ->pluck('id')->values()->all();

        return [
            $this->check('Datos de ejemplo', 'demo_testimonials',
                $testimonials === [],
                $testimonials === [] ? 'Sin reseñas de ejemplo.' : count($testimonials).' reseña(s) con "demo", "test", "ejemplo" o "example" en el nombre.',
                ['ids' => $testimonials]),
            $this->check('Datos de ejemplo', 'demo_leads',
                $leads === [],
                $leads === [] ? 'Sin leads de prueba.' : count($leads).' lead(s) con "demo", "test", "ejemplo" o "example" en nombre o email.',
                ['ids' => $leads]),
        ];
    }

    /** Contiene alguna palabra de DEMO_WORDS como palabra completa (sin tildes ni mayúsculas). */
    private function isDemoText(?string $text): bool
    {
        $plain = Str::lower(Str::ascii((string) $text));

        return (bool) preg_match('/(?<![a-z0-9])('.implode('|', self::DEMO_WORDS).')(?![a-z0-9])/', $plain);
    }

    /* ------------------------------------------------------------------ 2. Nombres */

    private function nameCheck(Clinic $clinic, array $settings): array
    {
        $doctor = $this->activeDoctor($clinic->id);
        $settingName = $this->value($settings, 'clinic_name');
        $header = $settingName ?? ($clinic->name ?: 'Dr. Kevin Rejuvenezk');

        $values = [
            'clinic_name (ajustes)' => $settingName,
            'clinics.name' => $clinic->name,
            'título del encabezado' => $header,
            'médico activo' => $doctor?->name,
        ];

        // Solo se comparan los valores que parecen nombres de persona: el del médico y las
        // marcas que empiezan por "Dr."/"Dra."/"Doctor". "Clínica X" no se compara.
        $people = collect($values)
            ->filter(fn ($value, $label) => filled($value) && ($label === 'médico activo' || $this->looksLikePerson($value)))
            ->map(fn ($value) => $this->personKey($value))
            ->filter()
            ->unique();

        $conflicts = [];
        $list = $people->values()->all();
        foreach ($list as $i => $a) {
            foreach (array_slice($list, $i + 1) as $b) {
                if (! $this->samePerson($a, $b)) {
                    $conflicts[] = "{$a} ≠ {$b}";
                }
            }
        }

        return $this->check('Nombres', 'names',
            $conflicts === [],
            $conflicts === [] ? 'Los nombres son coherentes.' : 'Los nombres parecen de personas distintas: '.implode('; ', $conflicts).'.',
            ['valores' => $values]);
    }

    private function looksLikePerson(string $value): bool
    {
        return (bool) preg_match('/^\s*(dr|dra|doctor|doctora)\b\.?/i', Str::ascii($value));
    }

    /** Nombre comparable: sin tildes, minúsculas, sin "Dr."/"Dra." ni puntuación. */
    private function personKey(string $value): string
    {
        $value = Str::lower(Str::ascii($value));
        $value = preg_replace('/\b(dr|dra|doctor|doctora)\b\.?/', ' ', $value);
        $value = preg_replace('/[^a-z0-9 ]+/', ' ', $value);

        return trim(preg_replace('/\s+/', ' ', $value));
    }

    /** Misma persona si las palabras del nombre más corto están todas en el más largo. */
    private function samePerson(string $a, string $b): bool
    {
        $wa = array_unique(explode(' ', $a));
        $wb = array_unique(explode(' ', $b));
        [$short, $long] = count($wa) <= count($wb) ? [$wa, $wb] : [$wb, $wa];

        return array_diff($short, $long) === [];
    }

    /* ------------------------------------------------------------------ 3. Servicios */

    private function serviceChecks(int $clinicId): array
    {
        $services = $this->scoped(Service::class, $clinicId)
            ->where('is_active', true)->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'name', 'short_description', 'image_path']);

        $withoutImage = $services
            ->filter(fn (Service $s) => Media::resolve($s->image_path) === null)
            ->map(fn (Service $s) => ['id' => $s->id, 'name' => $s->name, 'image_path' => $s->image_path ?: null])
            ->values()->all();

        $badDescription = $services
            ->map(function (Service $s) {
                $length = mb_strlen(trim((string) $s->short_description));

                return match (true) {
                    $length === 0 => ['id' => $s->id, 'name' => $s->name, 'problema' => 'vacía'],
                    $length > self::SHORT_DESCRIPTION_MAX => ['id' => $s->id, 'name' => $s->name, 'problema' => "{$length} caracteres"],
                    default => null,
                };
            })
            ->filter()->values()->all();

        $suspicious = $services
            ->filter(fn (Service $s) => $this->suspiciousWord($s->name) !== null)
            ->map(fn (Service $s) => ['id' => $s->id, 'name' => $s->name, 'palabra' => $this->suspiciousWord($s->name)])
            ->values()->all();

        return [
            $this->check('Servicios', 'services_image',
                $withoutImage === [],
                $withoutImage === []
                    ? "Los {$services->count()} servicios activos tienen imagen."
                    : count($withoutImage).' servicio(s) activo(s) sin imagen o con el archivo inexistente.',
                ['servicios' => $withoutImage]),
            $this->check('Servicios', 'services_short_description',
                $badDescription === [],
                $badDescription === []
                    ? 'Descripciones cortas presentes y de máx. '.self::SHORT_DESCRIPTION_MAX.' caracteres.'
                    : count($badDescription).' servicio(s) con descripción corta vacía o de más de '.self::SHORT_DESCRIPTION_MAX.' caracteres.',
                ['servicios' => $badDescription]),
            $this->check('Servicios', 'services_suspicious_name',
                $suspicious === [],
                $suspicious === []
                    ? 'Ningún nombre sospechoso.'
                    : count($suspicious).' servicio(s) con nombre sospechoso (PRÓXIMAMENTE, demo, test, lorem).',
                ['servicios' => $suspicious]),
        ];
    }

    private function suspiciousWord(?string $name): ?string
    {
        $plain = Str::lower(Str::ascii((string) $name));

        foreach (self::SUSPICIOUS_WORDS as $word) {
            if (preg_match('/\b'.$word.'\b/', $plain)) {
                return $word;
            }
        }

        return null;
    }

    /* ------------------------------------------------------------------ 4. Tildes */

    private function accentCheck(int $clinicId): array
    {
        $hints = [];

        $sources = [
            'servicio' => $this->scoped(Service::class, $clinicId)->where('is_active', true)->orderBy('id')->get(['id', 'name'])
                ->map(fn ($s) => [$s->id, $s->name]),
            'galería' => $this->scoped(GalleryItem::class, $clinicId)->where('is_active', true)->whereNotNull('title')->orderBy('id')->get(['id', 'title'])
                ->map(fn ($g) => [$g->id, $g->title]),
        ];

        foreach ($sources as $type => $rows) {
            foreach ($rows as [$id, $text]) {
                $words = $this->wordsMissingAccent((string) $text);
                if ($words !== []) {
                    $hints[] = ['tipo' => $type, 'id' => $id, 'texto' => $text, 'sugerencia' => $words];
                }
            }
        }

        return $this->check('Tildes (sugerencias)', 'accents',
            $hints === [],
            $hints === [] ? 'No se detectaron palabras comunes sin tilde.' : count($hints).' texto(s) con palabras que suelen llevar tilde (solo sugerencia, no se corrige nada).',
            ['textos' => $hints]);
    }

    /** @return array<string, string> palabra encontrada => forma con tilde */
    private function wordsMissingAccent(string $text): array
    {
        $found = [];

        foreach (self::ACCENT_HINTS as $plain => $accented) {
            // Palabra completa (o su plural) escrita exactamente sin tilde.
            if (preg_match('/(?<![\p{L}])('.$plain.')(s|es)?(?![\p{L}])/iu', $text, $match)) {
                $found[$match[0]] = $accented.($match[2] ?? '');
            }
        }

        return $found;
    }

    /* ------------------------------------------------------------------ 5. Galería */

    private function galleryChecks(int $clinicId): array
    {
        $featured = $this->scoped(GalleryItem::class, $clinicId)
            ->where('is_active', true)->where('is_featured', true)
            ->where(fn (Builder $q) => $q->whereNull('type')->orWhere('type', '!=', 'video'))
            ->orderBy('sort_order')->orderBy('id')->get();

        $images = [];
        $missing = [];
        foreach ($featured as $item) {
            $url = Media::galleryImage($item);
            if ($url === null) {
                $missing[] = $item->id;

                continue;
            }
            $images[$url] ??= $item->id;
        }
        $unique = count($images);

        $featuredCheck = $this->check('Galería', 'gallery_featured',
            $unique >= 2,
            match (true) {
                $unique < 2 => "Solo {$unique} imagen(es) destacada(s) única(s); el mosaico del inicio necesita mínimo 2 (ideal 4).",
                $unique < 4 => "{$unique} imágenes destacadas únicas (mínimo 2 cumplido; ideal 4).",
                default => "{$unique} imágenes destacadas únicas.",
            },
            ['ids' => array_values($images), 'destacadas_sin_archivo' => $missing]);

        $videos = $this->scoped(GalleryItem::class, $clinicId)
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->where('type', 'video')->orWhere(fn (Builder $q) => $q->whereNotNull('video_url')->where('video_url', '!=', '')))
            ->orderBy('id')->get(['id', 'title', 'video_url']);

        $videoDetails = $videos->map(function (GalleryItem $item) {
            $raw = trim((string) $item->video_url);
            $isUrl = filter_var($raw, FILTER_VALIDATE_URL);
            $isOwn = $raw !== '' && (! $isUrl || str_contains($raw, '/storage/') || str_contains($raw, '/media/'));
            $path = $isOwn ? Media::normalize($raw) : null;

            $state = match (true) {
                $raw === '' => 'sin archivo',
                $isOwn => $path && Storage::disk('public')->exists($path) ? 'ok' : 'archivo inexistente',
                default => 'externo (no se verifica)',
            };

            return ['id' => $item->id, 'title' => $item->title, 'video' => $raw ?: null, 'estado' => $state];
        })->values()->all();

        $broken = collect($videoDetails)->whereIn('estado', ['sin archivo', 'archivo inexistente'])->count();

        $videoCheck = $this->check('Galería', 'gallery_videos',
            $broken === 0,
            match (true) {
                $videoDetails === [] => 'Sin videos activos.',
                $broken === 0 => count($videoDetails).' video(s) activo(s); los archivos existen.',
                default => "{$broken} de ".count($videoDetails).' video(s) activo(s) sin archivo.',
            },
            ['videos' => $videoDetails]);

        return [$featuredCheck, $videoCheck];
    }

    /* ------------------------------------------------------------------ 6. Médico */

    private function doctorChecks(int $clinicId): array
    {
        $doctor = $this->activeDoctor($clinicId);

        if (! $doctor) {
            return [$this->check('Médico', 'doctor', false, 'No hay médico activo.', [])];
        }

        $credentials = $this->scoped(\App\Models\DoctorCredential::class, $clinicId)->where('doctor_id', $doctor->id)->count();
        $who = ['doctor_id' => $doctor->id, 'name' => $doctor->name];

        $fields = [
            'doctor_photo' => ['Foto', Media::resolve($doctor->photo_path) !== null, $doctor->photo_path ? 'el archivo no existe' : null],
            'doctor_specialty' => ['Especialidad', filled($doctor->specialty), null],
            'doctor_bio' => ['Biografía', filled($doctor->bio), null],
            'doctor_university' => ['Universidad', filled($doctor->university), null],
            'doctor_credentials' => ['Credenciales', $credentials > 0 || filled($doctor->certifications), null],
            'doctor_registration' => ['Registro profesional', filled($doctor->professional_registration), null],
        ];

        $checks = [];
        foreach ($fields as $key => [$label, $ok, $note]) {
            $checks[] = $this->check('Médico', $key, $ok,
                "{$label}: ".($ok ? 'completo' : 'falta'.($note ? " ({$note})" : '')).'.',
                $key === 'doctor_credentials' ? $who + ['credenciales' => $credentials] : $who);
        }

        return $checks;
    }

    private function activeDoctor(int $clinicId): ?Doctor
    {
        return $this->scoped(Doctor::class, $clinicId)
            ->where('is_active', true)->orderBy('sort_order')->orderBy('id')->first();
    }

    /* ------------------------------------------------------------------ 7. Ajustes */

    private function settingChecks(array $settings): array
    {
        $checks = [];

        $subtitle = $this->value($settings, 'hero_subtitle');
        $length = $subtitle === null ? 0 : mb_strlen($subtitle);
        $checks[] = $this->check('Ajustes', 'hero_subtitle',
            $subtitle !== null && $length <= self::HERO_SUBTITLE_MAX,
            match (true) {
                $subtitle === null => 'hero_subtitle: falta (se usa el texto por defecto).',
                $length > self::HERO_SUBTITLE_MAX => "hero_subtitle: {$length} caracteres (máx. recomendado ".self::HERO_SUBTITLE_MAX.').',
                default => "hero_subtitle: {$length} caracteres.",
            },
            ['caracteres' => $length]);

        $address = $this->value($settings, 'address');
        $noAccent = $address !== null && preg_match('/(?<![\p{L}])popayan(?![\p{L}])/iu', $address);
        $checks[] = $this->check('Ajustes', 'address',
            $address !== null && ! $noAccent,
            match (true) {
                $address === null => 'address: falta.',
                (bool) $noAccent => 'address: dice "Popayan" sin tilde (Popayán).',
                default => 'address: presente.',
            },
            ['valor' => $address]);

        foreach (['phone', 'email'] as $key) {
            $value = $this->value($settings, $key);
            $checks[] = $this->check('Ajustes', $key, $value !== null, "{$key}: ".($value !== null ? 'presente.' : 'falta.'), ['valor' => $value]);
        }

        $whatsapp = $this->value($settings, 'whatsapp_number') ?? $this->value($settings, 'whatsapp_url');
        $checks[] = $this->check('Ajustes', 'whatsapp', $whatsapp !== null,
            'whatsapp_number / whatsapp_url: '.($whatsapp !== null ? 'presente.' : 'faltan ambos.'), ['valor' => $whatsapp]);

        foreach (['seo_city', 'seo_description', 'legal_disclaimer'] as $key) {
            $value = $this->value($settings, $key);
            $missing = $key === 'legal_disclaimer' ? 'falta (se usa el texto por defecto).' : 'falta.';
            $checks[] = $this->check('Ajustes', $key, $value !== null, "{$key}: ".($value !== null ? 'presente.' : $missing), ['valor' => $value]);
        }

        $og = $this->value($settings, 'og_image_url');
        $ogOk = $og !== null && Media::resolve($og) !== null;
        $checks[] = $this->check('Ajustes', 'og_image_url', $ogOk,
            'og_image_url: '.match (true) {
                $og === null => 'falta.',
                ! $ogOk => 'el archivo no existe.',
                default => 'presente.',
            }, ['valor' => $og]);

        return $checks;
    }

    /* ------------------------------------------------------------------ 8. FAQ */

    private function faqCheck(int $clinicId): array
    {
        $count = $this->scoped(Faq::class, $clinicId)->where('is_active', true)->count();

        return $this->check('Preguntas frecuentes', 'faqs', $count > 0,
            $count > 0 ? "{$count} pregunta(s) activa(s)." : 'No hay preguntas frecuentes activas.', ['total' => $count]);
    }

    /* ------------------------------------------------------------------ 9. Banners */

    private function bannerCheck(array $settings): array
    {
        $slots = [];
        foreach ([1, 2, 3] as $slot) {
            $value = $this->value($settings, "home_banner_{$slot}_image");
            $slots["home_banner_{$slot}_image"] = match (true) {
                $value === null => 'sin imagen',
                Media::resolve($value) === null => 'archivo inexistente',
                default => 'ok',
            };
        }
        $withImage = collect($slots)->filter(fn ($state) => $state === 'ok')->count();

        return $this->check('Banners del inicio', 'home_banners', $withImage > 0,
            "{$withImage} de 3 banner(s) con imagen.", ['banners' => $slots]);
    }

    /* ------------------------------------------------------------------ Utilidades */

    /** Consulta de un modelo filtrada por clínica, sin depender de la clínica "actual". */
    private function scoped(string $model, int $clinicId): Builder
    {
        return $model::query()->withoutGlobalScope('clinic')->where('clinic_id', $clinicId);
    }

    /**
     * Ajustes de la clínica leídos directamente de la tabla (sin caché). Si un ajuste no
     * existe para la clínica se usa el global (clinic_id nulo), igual que en instalaciones viejas.
     *
     * @return array<string, string|null>
     */
    private function settings(int $clinicId): array
    {
        $rows = SiteSetting::query()->withoutGlobalScope('clinic')
            ->where(fn (Builder $q) => $q->where('clinic_id', $clinicId)->orWhereNull('clinic_id'))
            ->get(['key', 'value', 'clinic_id']);

        $settings = [];
        foreach ($rows->sortBy(fn ($row) => $row->clinic_id === null ? 0 : 1) as $row) {
            $settings[$row->key] = $row->value;
        }

        return $settings;
    }

    private function value(array $settings, string $key): ?string
    {
        $value = trim((string) ($settings[$key] ?? ''));

        return $value === '' ? null : $value;
    }

    private function check(string $section, string $key, bool $ok, string $message, array $details): array
    {
        return [
            'section' => $section,
            'key' => $key,
            'status' => $ok ? 'ok' : 'pendiente',
            'message' => $message,
            'details' => $details,
        ];
    }

    private function render(array $report, int $pending): void
    {
        if ($report === []) {
            $this->warn('No hay clínicas que auditar (revisa --clinic o que exista una clínica activa).');
        }

        foreach ($report as $clinic) {
            $this->newLine();
            $this->info("Clínica #{$clinic['id']}: {$clinic['name']}");

            $section = null;
            foreach ($clinic['checks'] as $check) {
                if ($check['section'] !== $section) {
                    $section = $check['section'];
                    $this->newLine();
                    $this->line("  <options=bold>{$section}</>");
                }

                $ok = $check['status'] === 'ok';
                $this->line('   '.($ok ? '<fg=green>✔ OK</>       ' : '<fg=red>✖ PENDIENTE</>').'  '.$check['message']);

                if (! $ok) {
                    foreach ($this->detailLines($check['details']) as $line) {
                        $this->line("                  <fg=gray>{$line}</>");
                    }
                }
            }

            $clinicPending = collect($clinic['checks'])->where('status', 'pendiente')->count();
            $this->newLine();
            $this->line("  Subtotal: {$clinicPending} pendiente(s).");
        }

        $this->newLine();
        $pending === 0
            ? $this->info('0 pendientes.')
            : $this->warn("{$pending} pendientes.");
        $this->line('Informe de solo lectura: no se modificó nada.');
    }

    /** Detalle compacto de un chequeo pendiente (ids, valores, listas). */
    private function detailLines(array $details): array
    {
        $lines = [];

        foreach ($details as $label => $value) {
            if ($value === [] || $value === null) {
                continue;
            }

            if (is_array($value) && array_is_list($value) && ! is_array($value[0] ?? null)) {
                $lines[] = "{$label}: ".implode(', ', $value);
            } elseif (is_array($value) && array_is_list($value)) {
                foreach ($value as $row) {
                    $lines[] = '- '.collect($row)->map(fn ($v, $k) => $k.': '.(is_array($v) ? collect($v)->map(fn ($to, $from) => "{$from}→{$to}")->implode(', ') : ($v ?? '—')))->implode(' · ');
                }
            } elseif (is_array($value)) {
                foreach ($value as $k => $v) {
                    $lines[] = "{$k}: ".($v ?? '—');
                }
            } else {
                $lines[] = "{$label}: {$value}";
            }
        }

        return $lines;
    }
}
