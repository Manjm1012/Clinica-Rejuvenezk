<?php

namespace App\View;

use App\Models\Service;
use Illuminate\Support\Collection;

/**
 * Tratamientos agrupados por lo que el paciente quiere mejorar (portada y /servicios?zona=...).
 * Es solo presentación: no cambia las categorías del panel. El orden de los slugs decide cuáles
 * se destacan. Un servicio que no esté en ninguna zona sale en "Más tratamientos" (ver others()).
 */
class TreatmentZones
{
    /** Tratamientos que muestra cada tarjeta de la portada. */
    public const HIGHLIGHTS = 2;

    /** La clave es también el nombre de la foto: public/images/portada/{clave}.webp */
    public const ZONES = [
        'labios' => [
            'title' => 'Labios',
            'more' => 'Ver todos los de labios',
            'focus' => '50% 45%',
            'slugs' => ['hidratacion-de-labios', 'lifting-labio-superior'],
        ],
        'contorno' => [
            'title' => 'Contorno y perfil',
            'more' => 'Ver todos los de contorno',
            'focus' => '78% 40%',
            'slugs' => ['rinomodelacion', 'mentoplastia-relleno', 'menton-proyeccion', 'perfilamiento-facial', 'perfilamiento-mandibular',
                'bioplastia-de-pomulos', 'relleno-de-pomulos', 'acido-hialuronico', 'lipofilling', 'grasa-autologa'],
        ],
        'piel' => [
            'title' => 'Piel y firmeza',
            'more' => 'Ver todos los de piel',
            'focus' => '52% 30%',
            'slugs' => ['sculptra', 'pdrn-adn-de-salmon', 'pdnr-de-salmon', 'radiesse', 'harmonyca', 'ellanse', 'exosomas', 'nctf',
                'nctf-mesoterapia', 'peptonas', 'peptonas-mesoterapia', 'sueroterapia', 'toxina-botulinica'],
        ],
        'cirugia' => [
            'title' => 'Cirugía',
            'more' => 'Ver todas las cirugías',
            'focus' => '50% 25%',
            'slugs' => ['blefaroplastia', 'bichectomia', 'lipopapada', 'lifting-de-cejas', 'alectomia', 'lobuloplastia'],
        ],
    ];

    /** Zonas con al menos un servicio, cada una con key, title, more, focus y services. */
    public static function build(Collection $services): Collection
    {
        return collect(self::ZONES)
            ->map(fn (array $zone, string $key) => ['key' => $key, 'services' => static::only($services, $key)] + $zone)
            ->filter(fn (array $zone) => $zone['services']->isNotEmpty())
            ->values();
    }

    /** Servicios de una zona, en el orden de su lista. */
    public static function only(Collection $services, string $key): Collection
    {
        $order = array_flip(self::ZONES[$key]['slugs'] ?? []);

        return $services
            ->filter(fn (Service $service) => isset($order[$service->slug]))
            ->sortBy(fn (Service $service) => $order[$service->slug])
            ->values();
    }

    /** Servicios que no están en ninguna zona. */
    public static function others(Collection $services): Collection
    {
        $known = collect(self::ZONES)->pluck('slugs')->flatten();

        return $services->reject(fn (Service $service) => $known->contains($service->slug))->values();
    }
}
