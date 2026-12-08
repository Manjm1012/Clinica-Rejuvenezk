<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\Faq;
use App\Models\GalleryItem;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Testimonial;
use App\Support\CurrentClinic;
use App\Support\MedicalTeam;
use App\Support\PublicSettings;
use App\View\HomePage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(CurrentClinic $currentClinic): View
    {
        $data = [
            'settings' => PublicSettings::all(),
            'clinic' => $currentClinic->clinic(),
            'services' => Service::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'slug']),
            'serviceCategories' => $this->activeCategories(),
            'featuredServices' => Service::query()->where('is_active', true)->where('is_featured', true)->orderBy('sort_order')->limit(6)->get(),
            'doctor' => Doctor::query()->where('is_active', true)->orderBy('sort_order')->first(),
            'galleryItems' => $this->galleryItems(12),
            'heroGalleryItems' => $this->heroGalleryItems(),
            'testimonials' => Testimonial::query()->published()->orderByDesc('is_featured')->orderBy('sort_order')->limit(8)->get(),
        ];

        return view('home', $data + ['page' => HomePage::build($data)]);
    }

    /** Quiénes somos. Con un solo médico (sin página de equipo) incluye su perfil completo. */
    public function about(): View
    {
        $hasTeamPage = MedicalTeam::hasTeamPage();

        return view('about', [
            'settings' => PublicSettings::all(),
            'doctor' => Doctor::query()
                ->where('is_active', true)
                ->when(! $hasTeamPage, fn ($query) => $query->with('credentials'))
                ->orderBy('sort_order')
                ->first(),
            'hasTeamPage' => $hasTeamPage,
        ]);
    }

    /** Resultados: antes/después, galería y videos completos + testimonios reales. */
    public function results(): View
    {
        $items = $this->galleryItems(60);
        $settings = PublicSettings::all();

        return view('results', [
            'settings' => $settings,
            'beforeAfter' => HomePage::beforeAfter($items, 24),
            'gallery' => HomePage::gallery($items, 24),
            'videos' => HomePage::videos($items, 12),
            'testimonials' => Testimonial::query()->published()->orderByDesc('is_featured')->orderBy('sort_order')->get(),
            'page' => ['texts' => HomePage::texts($settings)],
        ]);
    }

    /** Equipo médico: todos los médicos activos con su formación. Con 0 o 1 médico, a Quiénes somos. */
    public function team(): View|RedirectResponse
    {
        if (! MedicalTeam::hasTeamPage()) {
            return redirect()->route('about', status: 301);
        }

        return view('team', [
            'settings' => PublicSettings::all(),
            'doctors' => Doctor::query()
                ->where('is_active', true)
                ->with('credentials')
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    /** Preguntas frecuentes agrupadas por tratamiento. */
    public function faq(): View
    {
        $faqs = Faq::query()
            ->where('is_active', true)
            ->with(['service' => fn ($q) => $q->select(['id', 'name', 'slug', 'is_active'])])
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (Faq $faq) => ! $faq->service || $faq->service->is_active);

        return view('faq', [
            'settings' => PublicSettings::all(),
            'groups' => $faqs->groupBy(fn (Faq $faq) => $faq->service?->name ?? 'Generales')
                ->sortBy(fn ($items, $name) => $name === 'Generales' ? '' : $name),
        ]);
    }

    /** Contacto y agenda: formulario de leads + canales tomados de los ajustes públicos. */
    public function contact(Request $request): View
    {
        $services = Service::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'slug']);
        $slug = $request->query('servicio');

        return view('contact', [
            'settings' => PublicSettings::all(),
            'services' => $services,
            // ?servicio=slug (desde una tarjeta) preselecciona el tratamiento; un valor ya enviado manda.
            'selectedServiceId' => is_string($slug) ? $services->firstWhere('slug', $slug)?->id : null,
        ]);
    }

    /** Rutas privadas que los buscadores no deben rastrear (antes en public/robots.txt). */
    private const ROBOTS_DISALLOW = ['/admin', '/medico', '/mi-cuenta', '/formulas', '/ingresar', '/registro'];

    /** robots.txt dinámico: el Sitemap usa el dominio de la petición, sin dominio fijo. */
    public function robots(): Response
    {
        $lines = ['User-agent: *'];

        foreach (self::ROBOTS_DISALLOW as $path) {
            $lines[] = 'Disallow: '.$path;
        }

        $lines[] = '';
        $lines[] = 'Sitemap: '.url('/sitemap.xml');

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        $urls = collect([
            ['loc' => route('home'), 'priority' => '1.0'],
            ['loc' => route('services.index'), 'priority' => '0.9'],
            ['loc' => route('results'), 'priority' => '0.8'],
            ...(MedicalTeam::hasTeamPage() ? [['loc' => route('team'), 'priority' => '0.8']] : []),
            ['loc' => route('about'), 'priority' => '0.7'],
            ['loc' => route('contact'), 'priority' => '0.8'],
            ['loc' => route('faq'), 'priority' => '0.6'],
            ['loc' => route('legal.data-policy'), 'priority' => '0.3'],
        ])->merge(
            Service::query()->where('is_active', true)->orderBy('sort_order')->get(['slug', 'updated_at'])
                ->map(fn (Service $service) => [
                    'loc' => route('services.show', $service),
                    'lastmod' => $service->updated_at?->toAtomString(),
                    'priority' => '0.8',
                ])
        );

        return response()
            ->view('sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    private function activeCategories()
    {
        return ServiceCategory::query()
            ->where('is_active', true)
            ->whereHas('services', fn ($query) => $query->where('is_active', true))
            ->with(['services' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Candidatas al mosaico del hero: solo lo marcado "Destacado" en el panel (fotos con
     * consentimiento que elige el médico), activas y que no sean video. Se traen algunas de más
     * porque HomePage descarta las que no tienen un archivo existente y se queda con 4.
     */
    private function heroGalleryItems()
    {
        return GalleryItem::query()
            ->where('is_active', true)
            ->where('is_featured', true)
            ->where(fn ($query) => $query->whereNull('type')->orWhere('type', '!=', 'video'))
            ->where(fn ($query) => $query->whereNotNull('image_path')
                ->orWhereNotNull('after_image_path')
                ->orWhereNotNull('before_image_path'))
            ->with('service:id,name,slug,is_active')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(12)
            ->get();
    }

    private function galleryItems(int $limit)
    {
        return GalleryItem::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNotNull('image_path')
                ->orWhereNotNull('before_image_path')
                ->orWhereNotNull('after_image_path')
                ->orWhereNotNull('video_url'))
            ->with('service:id,name')
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->limit($limit)
            ->get();
    }
}
