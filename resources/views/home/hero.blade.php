@php
    $hero = $page['hero'];
    $doctorName = $doctor?->name ?: $brand['clinicName'];
@endphp
<section class="dk-hero" aria-labelledby="dk-hero-title">
    <div class="pt-hero-copy">
        <h1 id="dk-hero-title" class="dk-hero-title">{{ $hero['title'] }}</h1>
        <p class="dk-hero-subtitle">{{ $hero['subtitle'] }}</p>

        <div class="pt-actions">
            <x-pt-button :href="$brand['contactUrl']" variant="gold">{{ $hero['primaryCta'] }}</x-pt-button>
            @if ($brand['hasWhatsapp'])
                <x-pt-button :href="$brand['bookingUrl']" variant="glass" icon="whatsapp" class="pt-hero-wa" target="_blank" rel="noopener noreferrer">WhatsApp</x-pt-button>
            @endif
        </div>

        {{-- Con un solo médico no hay página de equipo: la tarjeta es informativa, sin enlace. --}}
        @php($chipTag = \App\Support\MedicalTeam::hasTeamPage() ? 'a' : 'div')
        <{{ $chipTag }} @if ($chipTag === 'a') href="{{ route('team') }}" @endif class="dk-doctor-chip">
            <span class="dk-doctor-chip-copy">
                <strong>{{ $doctorName }}</strong>
                <small>{{ $doctor?->specialty ?: 'Medicina estética facial y corporal' }}</small>
                @if (filled($doctor?->professional_registration))
                    <small class="dk-doctor-chip-reg">Registro profesional {{ $doctor->professional_registration }}</small>
                @endif
            </span>
        </{{ $chipTag }}>
    </div>

    @if ($page['heroGallery']->isNotEmpty())
        {{-- Mosaico de procedimientos: solo imágenes marcadas "Destacado" en el panel (ver HomePage::heroGallery). --}}
        <figure class="dk-hero-gallery" aria-label="Resultados de procedimientos">
            <ul class="dk-hero-mosaic dk-hero-mosaic--{{ $page['heroGallery']->count() }}" role="list">
                @foreach ($page['heroGallery'] as $tile)
                    @php($tileAlt = $tile['title'] ? 'Resultado de '.$tile['title'] : 'Resultado de un procedimiento en '.$brand['clinicName'])
                    <li class="dk-hero-tile">
                        @if ($tile['url'])
                            <a href="{{ $tile['url'] }}" class="dk-hero-tile-inner dk-hero-tile-link">
                        @else
                            <div class="dk-hero-tile-inner">
                        @endif
                            <img src="{{ $tile['image'] }}" alt="{{ $tileAlt }}" width="400" height="500" decoding="async" @if($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                            @if ($tile['title'])
                                <span class="dk-hero-tile-caption"><span>{{ $tile['title'] }}</span></span>
                            @endif
                        @if ($tile['url'])
                            </a>
                        @else
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            <figcaption class="dk-hero-gallery-note">Resultados reales; pueden variar según cada paciente.</figcaption>
        </figure>
    @else
        <div class="pt-hero-visual">
            <figure class="dk-hero-media">
                <img src="{{ asset('images/portada/doctor.webp') }}" alt="Foto de {{ $doctorName }} en su consultorio" class="dk-hero-photo" width="939" height="1675" fetchpriority="high" decoding="async">
            </figure>
            <div class="pt-float pt-float--top">
                <i class="pt-ico" aria-hidden="true"><x-site-icon name="check" /></i>
                <span><b>{{ $settings['trust_item_1'] ?? 'Valoración sin costo' }}</b>Te atiende un médico</span>
            </div>
            @if ($page['videos']->isNotEmpty())
                <a href="#videos" class="pt-float pt-float--video">
                    <i class="pt-ico" aria-hidden="true"><x-site-icon name="play" /></i>
                    <span><b>{{ $page['videos']->first()['title'] }}</b>El doctor te lo explica</span>
                </a>
            @endif
        </div>
    @endif
</section>
