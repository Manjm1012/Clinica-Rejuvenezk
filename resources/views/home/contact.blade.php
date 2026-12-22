{{-- Cierre de la portada. El formulario vive en /contacto (no se duplica aquí). --}}
@php($texts = $page['texts'])
<section id="contacto" class="pt-closing" aria-labelledby="pt-closing-title">
    <div>
        <h2 id="pt-closing-title">{{ $texts['ctaTitle'] }}</h2>
        <p>{{ $brand['address'] ?: $texts['ctaBody'] }}</p>
        <div class="pt-actions">
            <x-pt-button :href="$brand['contactUrl']" variant="gold">{{ $page['hero']['primaryCta'] }}</x-pt-button>
            @if ($brand['hasWhatsapp'])
                <x-pt-button :href="$brand['bookingUrl']" variant="glass" icon="whatsapp" target="_blank" rel="noopener noreferrer">{{ $texts['ctaWhatsappLabel'] }}</x-pt-button>
            @endif
        </div>
    </div>
    <img src="{{ asset('images/portada/espejo.webp') }}" alt="Una paciente sonríe frente al espejo junto al doctor" width="1085" height="1450" loading="lazy" decoding="async">
</section>
