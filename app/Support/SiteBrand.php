<?php

namespace App\Support;

use App\Models\Doctor;

/**
 * Datos de marca y contacto que usa el layout público en todas las páginas.
 */
class SiteBrand
{
    /** Descargo médico del pie; editable en Ajustes (branding.legal_disclaimer). */
    public const DEFAULT_LEGAL_DISCLAIMER = 'La información de este sitio es orientativa y no reemplaza una consulta médica. Los resultados varían según cada paciente; todo procedimiento requiere valoración médica previa, explicación de riesgos y consentimiento informado.';

    public static function for(array $settings): array
    {
        $clinic = app()->bound(CurrentClinic::class) ? app(CurrentClinic::class)->clinic() : null;
        $clinicName = $settings['clinic_name'] ?? $clinic?->name ?? 'Dr. Kevin Rejuvenezk';
        $doctor = Doctor::query()->where('is_active', true)->orderBy('sort_order')->first(['id', 'name', 'specialty', 'photo_path']);

        $whatsappRaw = trim((string) ($settings['whatsapp_url'] ?? ''));
        $whatsappDigits = preg_replace('/\D+/', '', (string) ($settings['whatsapp_number'] ?? ''));
        $hasWhatsapp = $whatsappRaw !== '' || $whatsappDigits !== '';
        $whatsappUrl = $whatsappRaw !== '' ? $whatsappRaw : ($whatsappDigits !== '' ? 'https://wa.me/'.$whatsappDigits : self::contactUrl());
        $bookingText = $settings['whatsapp_booking_text'] ?? 'Hola, quiero agendar una valoración';

        $social = collect([
            ['label' => 'Instagram', 'icon' => 'instagram', 'url' => $settings['instagram_url'] ?? null],
            ['label' => 'Facebook', 'icon' => 'facebook', 'url' => $settings['facebook_url'] ?? null],
            ['label' => 'TikTok', 'icon' => 'tiktok', 'url' => $settings['tiktok_url'] ?? null],
            ['label' => 'YouTube', 'icon' => 'youtube', 'url' => $settings['youtube_url'] ?? null],
        ])->filter(fn (array $item) => filled($item['url']))->values()->all();

        return [
            'clinicName' => $clinicName,
            'initials' => Media::initials($clinicName),
            'logoUrl' => Media::url($clinic?->logo_path),
            'doctor' => $doctor,
            'doctorPhotoUrl' => Media::url($doctor?->photo_path),
            // Línea secundaria: el médico; si se llama igual que la marca, la especialidad (no repetir el nombre).
            'tagline' => $doctor?->name && mb_strtolower($doctor->name) !== mb_strtolower($clinicName)
                ? $doctor->name
                : ($doctor?->specialty ?: 'Medicina estética'),
            'hasWhatsapp' => $hasWhatsapp,
            'whatsappUrl' => $whatsappUrl,
            'bookingUrl' => $hasWhatsapp
                ? $whatsappUrl.(str_contains($whatsappUrl, '?') ? '&' : '?').'text='.rawurlencode($bookingText)
                : self::contactUrl(),
            // Página de contacto/agenda: destino de "Agenda ahora", "Agendar" y "Contáctanos".
            'contactUrl' => self::contactUrl(),
            'social' => $social,
            'phone' => $settings['phone'] ?? '',
            'email' => $settings['email'] ?? '',
            'address' => $settings['address'] ?? '',
            // SEO y pie (claves opcionales del grupo branding; ver DEPLOYMENT.md).
            'seoCity' => static::seoCity($settings),
            // Imagen al compartir por defecto: og_image_url → logo → foto del médico.
            'shareImage' => Media::resolve($settings['og_image_url'] ?? null)
                ?? Media::url($clinic?->logo_path)
                ?? Media::url($doctor?->photo_path),
            'legalDisclaimer' => static::legalDisclaimer($settings),
        ];
    }

    /** Ciudad para SEO (branding.seo_city), o null si no está configurada. */
    public static function seoCity(array $settings): ?string
    {
        $city = trim((string) ($settings['seo_city'] ?? ''));

        return $city !== '' ? $city : null;
    }

    public static function legalDisclaimer(array $settings): string
    {
        $text = trim((string) ($settings['legal_disclaimer'] ?? ''));

        return $text !== '' ? $text : self::DEFAULT_LEGAL_DISCLAIMER;
    }

    /**
     * URL de /contacto, con el servicio preseleccionado (?servicio=slug) y las UTM de la
     * visita actual, para que la campaña siga llegando al lead aunque el formulario esté en otra página.
     */
    public static function contactUrl(?string $serviceSlug = null): string
    {
        $utm = array_filter(
            request()->only(['utm_source', 'utm_medium', 'utm_campaign']),
            fn ($value) => is_string($value) && $value !== '',
        );

        return route('contact', array_filter(['servicio' => $serviceSlug]) + $utm);
    }
}
