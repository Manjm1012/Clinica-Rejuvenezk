{{-- Tarjeta del catálogo de tratamientos. Recibe $service. --}}
<article class="landing-service-card">
    @include('partials.service-media', ['service' => $service])
    <div class="service-card-copy">
        <h3>{{ $service->name }}</h3>
        <p>{{ $service->short_description ?: 'Tratamiento personalizado con enfoque médico, seguridad y resultados naturales.' }}</p>
        <div class="service-links">
            <a href="{{ route('services.show', $service) }}">Ver detalle</a>
            <a href="{{ $service->whatsapp_url }}" target="_blank" rel="noopener noreferrer">WhatsApp</a>
        </div>
    </div>
</article>
