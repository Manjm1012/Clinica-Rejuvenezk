@php($clinicName = $settings['clinic_name'] ?? 'Dr. Kevin Rejuvenezk')

<x-layouts.site :settings="$settings" :title="'Tratamientos | ' . $clinicName" :description="'Catálogo de tratamientos faciales y corporales de ' . $clinicName . ': valoración médica, tecnología y resultados naturales.'">
    <main>
        @if ($zone)
        <x-page-header kicker="Tratamientos" :title="$zone['title']">
            <a href="{{ route('services.index') }}" class="pt-more">Ver todo el catálogo</a>
        </x-page-header>
        <section class="container dk-page-body">
            <div class="services-grid services-grid-catalog">
                @each('partials.catalog-card', $zone['services'], 'service')
            </div>
        </section>
        @else
        <x-page-header kicker="Catálogo de tratamientos" title="Explora todas nuestras categorías y procedimientos">
            Un recorrido completo por las soluciones faciales, corporales y médicas disponibles: {{ $serviceCategories->count() }} categorías y {{ $serviceCategories->sum(fn ($category) => $category->services->count()) }} tratamientos.
        </x-page-header>
        @endif

        @foreach ($serviceCategories as $category)
            <section id="cat-{{ $category->slug ?: $category->id }}" class="container dk-page-body">
                <div class="section-head services-catalog-head">
                    <div>
                        <p class="kicker">Categoría</p>
                        <h2>{{ $category->name }}</h2>
                    </div>
                    <p>{{ $category->description ?: 'Selección completa de procedimientos y alternativas terapéuticas dentro de esta categoría.' }}</p>
                </div>

                <div class="services-grid services-grid-catalog">
                    @each('partials.catalog-card', $category->services, 'service')
                </div>
            </section>
        @endforeach
    </main>
</x-layouts.site>