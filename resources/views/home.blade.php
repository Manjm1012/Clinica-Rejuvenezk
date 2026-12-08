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
    body-class="landing-body"
>
    <main id="inicio">
        {{-- Banners promocionales justo debajo del encabezado (no renderiza nada si no hay banners). --}}
        @include('home.promos')
        @include('home.hero')
        @include('home.trust')
        @include('home.services')
        @include('home.before-after', ['pairs' => $page['beforeAfter']])
        @include('home.results')
        @include('home.contact')
    </main>
</x-layouts.site>
