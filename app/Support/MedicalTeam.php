<?php

namespace App\Support;

use App\Models\Doctor;

/**
 * La página "Equipo médico" (/equipo-medico) solo tiene sentido con 2 o más médicos activos.
 * Con 0 o 1: el menú y el pie enlazan a la galería (Resultados), /equipo-medico redirige a
 * Quiénes somos (que muestra el perfil del médico), el sitemap la omite y la tarjeta del médico
 * en el hero deja de ser enlace.
 */
class MedicalTeam
{
    public const MIN_DOCTORS_FOR_PAGE = 2;

    private const REQUEST_KEY = 'medical_team.active_doctors';

    /** Médicos activos de la clínica actual; se consulta una vez por petición (menú, pie, hero...). */
    public static function activeCount(): int
    {
        $attributes = request()->attributes;

        if (! $attributes->has(self::REQUEST_KEY)) {
            $attributes->set(self::REQUEST_KEY, Doctor::query()->where('is_active', true)->count());
        }

        return (int) $attributes->get(self::REQUEST_KEY);
    }

    public static function hasTeamPage(): bool
    {
        return static::activeCount() >= self::MIN_DOCTORS_FOR_PAGE;
    }

    /** Datos estructurados schema.org de un médico (página de equipo y perfil en Quiénes somos). */
    public static function physicianSchema(Doctor $doctor, string $clinicName): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Physician',
            'name' => $doctor->name,
            'description' => $doctor->specialty,
            'image' => Media::url($doctor->photo_path),
            'worksFor' => ['@type' => 'MedicalClinic', 'name' => $clinicName],
        ]);
    }
}
