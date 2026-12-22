{{-- Portada. Los datos derivados vienen de App\View\HomePage; cada sección es un parcial en views/home/. --}}
@php
    $brand = \App\Support\SiteBrand::for($settings);
    // SEO opcional (Ajustes → branding): ciudad en el título y descripción propia.
    $homeTitle = $brand['seoCity']
        ? $brand['clinicName'].' | Medicina estética en '.$brand['seoCity']
        : $brand['clinicName'].' | Medicina estética con resultados naturales';
    $homeDescription = trim((string) ($settings['seo_description'] ?? '')) ?: $page['hero']['subtitle'];
@endphp

<x-layouts.site
    :settings="$settings"
    :title="$homeTitle"
    :description="$homeDescription"
    body-class="pt-body"
>
    <main id="inicio">
        @include('home.hero')
        @include('home.zones')
        @include('home.valuation')
        @include('home.videos')
        @include('home.before-after', ['pairs' => $page['beforeAfter']])
        {{-- Los videos ya tienen su sección: aquí solo galería y opiniones (no imprime nada si no hay). --}}
        @include('home.results', ['videos' => collect()])
        {{-- Banners promocionales del panel (no imprime nada si no hay). --}}
        @include('home.promos')
        @include('home.contact')
    </main>
</x-layouts.site>
