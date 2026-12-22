<?php

namespace App\View;

use App\Models\GalleryItem;
use App\Support\Media;
use App\Support\SiteBrand;
use App\Support\Text;
use Illuminate\Support\Collection;

/**
 * Datos derivados de la portada (antes: 400 líneas de @php dentro de home.blade.php).
 * Solo transforma lo que el controlador ya consultó; no hace consultas propias.
 */
class HomePage
{
    private const DEFAULT_TITLE = 'Medicina estética con criterio médico';

    private const DEFAULT_CTA = 'Agendar valoración';

    private const DEFAULT_CLOSING = 'Cuéntanos qué te gustaría cambiar';

    private const DEFAULT_SUBTITLE = 'Valoración personalizada con médico certificado y resultados naturales, sin perder tu expresión.';

    /**
     * Textos de demostración que sembraba la versión anterior del seeder y que no deben verlos los pacientes.
     * Si siguen guardados tal cual, se reemplazan (la vista original ya hacía esto con el título).
     */
    private const DEMO_TEXTS = [
        'Medicina estética y cirugía con enfoque premium' => self::DEFAULT_TITLE,
        'Medicina estética y cirugía con enfoque médico' => self::DEFAULT_TITLE,
        // Un solo llamado en todo el sitio y cierre nuevo (rediseño de la portada).
        'Reservar valoración' => self::DEFAULT_CTA,
        'Agenda ahora' => self::DEFAULT_CTA,
        'Empieza hoy tu protocolo personalizado.' => self::DEFAULT_CLOSING,
        'Una plataforma comercializable para clínicas estéticas con sitio web, CRM y WhatsApp integrados.' => self::DEFAULT_SUBTITLE,
        'Atención presencial y seguimiento digital para una experiencia comercial ordenada.' => 'Atención presencial y seguimiento cercano después de cada tratamiento.',
    ];

    /** Texto de ajustes listo para el público: vacío -> $default; texto demo conocido -> su reemplazo. */
    public static function publicText(?string $value, string $default): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return $default;
        }

        return self::DEMO_TEXTS[$value] ?? $value;
    }

    public static function build(array $data): array
    {
        $settings = $data['settings'];
        $doctor = $data['doctor'];
        $galleryItems = $data['galleryItems'];
        $featured = $data['featuredServices']->first();

        $doctorPhotoUrl = Media::url($doctor?->photo_path);
        $featuredImage = Media::url($featured?->banner_path) ?? Media::url($featured?->image_path);
        $clinicLogoUrl = Media::url($data['clinic']?->logo_path);

        return [
            'hero' => [
                'kicker' => $settings['hero_kicker'] ?? 'Medicina estética avanzada',
                'title' => static::publicText($settings['hero_title'] ?? null, self::DEFAULT_TITLE),
                'subtitle' => Text::excerpt(static::publicText($settings['hero_subtitle'] ?? null, self::DEFAULT_SUBTITLE), 210),
                'primaryCta' => static::publicText($settings['hero_primary_cta'] ?? null, self::DEFAULT_CTA),
                'image' => $doctorPhotoUrl,
            ],
            'doctorPhotoUrl' => $doctorPhotoUrl,
            'heroGallery' => static::heroGallery($data['heroGalleryItems'] ?? collect()),
            'zones' => TreatmentZones::build($data['services']),
            'otherServices' => TreatmentZones::others($data['services'])->take(8),
            'trustItems' => static::trustItems($settings),
            'promoBanners' => static::promoBanners($settings, [$doctorPhotoUrl, $featuredImage, Media::resolve($settings['hero_banner_image'] ?? null), $clinicLogoUrl]),
            'beforeAfter' => static::beforeAfter($galleryItems, 4),
            'gallery' => static::gallery($galleryItems, 4),
            'videos' => static::videos($galleryItems, 6),
            'texts' => static::texts($settings),
        ];
    }

    /** Textos editables de la portada (Ajustes → branding), con sus valores por defecto. */
    public static function texts(array $settings): array
    {
        return [
            'zonesTitle' => $settings['zones_title'] ?? '¿Qué te gustaría mejorar?',
            'zonesLead' => $settings['zones_lead'] ?? 'Elige una zona y mira los tratamientos. En la valoración definimos cuál es adecuado para ti.',
            'valuationTitle' => $settings['valuation_title'] ?? 'Todo empieza con una valoración',
            'valuationLead' => $settings['valuation_lead'] ?? 'El doctor revisa tu rostro, escucha qué quieres cambiar y te dice con claridad qué tratamiento te conviene.',
            'videosTitle' => $settings['videos_title'] ?? 'El doctor te lo explica',
            'videosLead' => $settings['videos_lead'] ?? 'Resuelve tus dudas sobre los procedimientos más consultados antes de tu cita.',
            'testimonialsKicker' => static::testimonialsKicker($settings),
            'testimonialsTitle' => $settings['testimonials_title'] ?? 'Resultados y testimonios reales',
            'resultsTitle' => $settings['results_title'] ?? 'Imágenes que capturan el tipo de cambio que buscan nuestros pacientes.',
            'resultsLead' => $settings['results_lead'] ?? 'Tratamientos, armonización y resultados reales en una sola mirada.',
            'ctaKicker' => $settings['cta_kicker'] ?? 'Agenda tu cita',
            'ctaTitle' => static::publicText($settings['cta_title'] ?? null, self::DEFAULT_CLOSING),
            'ctaBody' => static::publicText($settings['cta_body'] ?? null, 'Atención médica estética, seguimiento ordenado y una propuesta pensada para tus objetivos reales.'),
            'ctaNote' => $settings['cta_note'] ?? 'Respuesta por WhatsApp o correo con orientación inicial y siguientes pasos.',
            'ctaWhatsappLabel' => $settings['cta_whatsapp_label'] ?? 'WhatsApp',
            'ctaEmailLabel' => $settings['cta_email_label'] ?? 'Solicitar información',
        ];
    }

    /** Cantidad de cifras configurables en la franja de confianza (branding.stat_N_value / stat_N_label). */
    public const STAT_SLOTS = 4;

    /**
     * Franja de confianza. Cifras ("+15" / "años de experiencia") solo desde Ajustes del sitio
     * (grupo branding, claves stat_N_value y stat_N_label): una cifra sin valor o sin etiqueta
     * no se muestra y no hay valores por defecto. Ya no se lee la tabla `stats`, que el seeder
     * llenaba con cifras de ejemplo. Sin cifras, textos editables (branding.trust_item_N).
     */
    public static function trustItems(array $settings): Collection
    {
        $icons = ['shield', 'doctor', 'spark', 'heart'];

        $stats = collect(range(1, self::STAT_SLOTS))
            ->map(fn (int $n) => [
                'value' => trim((string) ($settings["stat_{$n}_value"] ?? '')),
                'label' => trim((string) ($settings["stat_{$n}_label"] ?? '')),
            ])
            ->filter(fn (array $stat) => $stat['value'] !== '' && $stat['label'] !== '')
            ->values();

        if ($stats->isNotEmpty()) {
            return $stats->map(fn (array $stat, int $i) => $stat + ['icon' => $icons[$i % 4]]);
        }

        return collect([
            $settings['trust_item_1'] ?? 'Valoración sin costo',
            $settings['trust_item_2'] ?? 'Atención por médico certificado',
            $settings['trust_item_3'] ?? 'Resultados naturales',
            $settings['trust_item_4'] ?? 'Seguimiento personalizado',
        ])->filter(fn ($text) => trim((string) $text) !== '')->values()
            ->map(fn ($text, $i) => ['value' => null, 'label' => $text, 'icon' => $icons[$i % 4]]);
    }

    /** Banners promocionales (editables en Configuración → Banners Home), con imágenes de respaldo. */
    public static function promoBanners(array $settings, array $fallbackImages): Collection
    {
        $fallbacks = collect($fallbackImages)->filter()->values();

        return collect([
            ['title' => 'Resultados naturales con criterio médico', 'text' => 'Valoración personalizada y protocolos diseñados para tu rostro.', 'cta' => 'Conocer al doctor', 'url' => route('about'), 'key' => 'home_banner_1_image'],
            ['title' => 'Tratamientos seguros y progresivos', 'text' => 'Combinamos diagnóstico, precisión clínica y seguimiento cercano.', 'cta' => 'Ver tratamientos', 'url' => route('services.index'), 'key' => 'home_banner_2_image'],
            ['title' => 'Plan integral para armonizar tu belleza', 'text' => 'Una experiencia estética clara, elegante y enfocada en confianza.', 'cta' => self::DEFAULT_CTA, 'url' => SiteBrand::contactUrl(), 'key' => 'home_banner_3_image'],
        ])->map(fn (array $banner, int $i) => [
            ...$banner,
            'image' => Media::resolve($settings[$banner['key']] ?? null) ?? $fallbacks[$i] ?? $fallbacks->first(),
        ]);
    }

    /** Mínimo de imágenes para mostrar el mosaico; con menos, el hero queda como antes. */
    public const HERO_GALLERY_MIN = 2;

    public const HERO_GALLERY_MAX = 4;

    /**
     * Mosaico del hero: solo elementos destacados, activos, de imagen y con archivo existente
     * (el controlador ya filtra; aquí se repite por seguridad). Sin relleno de otros orígenes.
     * Cada elemento: image (URL), title (puede ser null) y url (servicio activo o null).
     */
    public static function heroGallery(Collection $items): Collection
    {
        $gallery = $items
            ->filter(fn (GalleryItem $item) => $item->is_active && $item->is_featured && $item->type !== 'video')
            ->map(function (GalleryItem $item) {
                $image = Media::galleryImage($item);

                if (! $image) {
                    return null;
                }

                $service = $item->service?->is_active ? $item->service : null;
                $title = trim((string) ($item->title ?: $service?->name ?: $item->service?->name));

                return [
                    'image' => $image,
                    'title' => $title !== '' ? $title : null,
                    'url' => $service ? route('services.show', $service) : null,
                ];
            })
            ->filter()
            ->take(self::HERO_GALLERY_MAX)
            ->values();

        return $gallery->count() >= self::HERO_GALLERY_MIN ? $gallery : collect();
    }

    public static function beforeAfter(Collection $items, int $limit): Collection
    {
        return $items->map(fn (GalleryItem $item) => Media::beforeAfter($item))->filter()->take($limit)->values();
    }

    public static function gallery(Collection $items, int $limit): Collection
    {
        return $items->map(function (GalleryItem $item) {
            $url = Media::galleryImage($item);

            return $url ? [
                'url' => $url,
                'title' => $item->title ?: ($item->service?->name ?? 'Resultado'),
                'label' => $item->service?->name ?: 'Caso destacado',
            ] : null;
        })->filter()->take($limit)->values();
    }

    public static function videos(Collection $items, int $limit): Collection
    {
        return $items
            ->filter(fn (GalleryItem $item) => $item->type === 'video' && filled($item->video_url))
            ->map(fn (GalleryItem $item) => Media::video($item))
            ->filter()
            ->take($limit)
            ->values();
    }

    private static function testimonialsKicker(array $settings): string
    {
        $raw = trim((string) ($settings['testimonials_kicker'] ?? ''));

        return $raw === '' || in_array(mb_strtolower($raw), ['testimonios', 'testimonio'], true) ? 'Resultados' : $raw;
    }
}
