@php($hero = $page['hero'])
<section class="dk-hero" aria-labelledby="dk-hero-title">
    <div class="container dk-hero-grid">
        <div class="dk-hero-copy">
            <p class="kicker dk-hero-kicker">{{ $hero['kicker'] }}</p>
            <h1 id="dk-hero-title" class="dk-hero-title">{{ $hero['title'] }}</h1>
            <p class="dk-hero-subtitle">{{ $hero['subtitle'] }}</p>

            <div class="dk-hero-actions">
                <a href="{{ $brand['contactUrl'] }}" class="dk-btn-primary">{{ $hero['primaryCta'] }}</a>
                <a href="{{ $brand['bookingUrl'] }}" class="dk-hero-wa" @if($brand['hasWhatsapp']) target="_blank" rel="noopener noreferrer" @endif>
                    @if ($brand['hasWhatsapp'])
                        <span class="dk-hero-wa-icon"><x-site-icon name="whatsapp" /></span>
                        Escríbenos por WhatsApp
                    @else
                        Déjanos tus datos y te llamamos
                    @endif
                </a>
            </div>

            {{-- Con un solo médico no hay página de equipo: la tarjeta es informativa, sin enlace. --}}
            @php($chipTag = \App\Support\MedicalTeam::hasTeamPage() ? 'a' : 'div')
            <{{ $chipTag }} @if ($chipTag === 'a') href="{{ route('team') }}" @endif class="dk-doctor-chip">
                <span class="dk-doctor-chip-avatar" aria-hidden="true">
                    @if ($page['doctorPhotoUrl'])
                        <img src="{{ $page['doctorPhotoUrl'] }}" alt="" loading="lazy" decoding="async">
                    @else
                        {{ $brand['initials'] }}
                    @endif
                </span>
                <span class="dk-doctor-chip-copy">
                    <strong>{{ $doctor?->name ?: $brand['clinicName'] }}</strong>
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
            <figure class="dk-hero-media">
                @if ($page['doctorPhotoUrl'])
                    <img src="{{ $page['doctorPhotoUrl'] }}" alt="Foto de {{ $doctor?->name ?: $brand['clinicName'] }}" class="dk-hero-photo" fetchpriority="high" decoding="async">
                @elseif ($page['promoBanners']->first()['image'] ?? null)
                    <img src="{{ $page['promoBanners']->first()['image'] }}" alt="{{ $brand['clinicName'] }}" class="dk-hero-photo" fetchpriority="high" onerror="this.remove()">
                @elseif ($brand['logoUrl'])
                    <div class="dk-hero-fallback"><img src="{{ $brand['logoUrl'] }}" alt="Logo de {{ $brand['clinicName'] }}"></div>
                @else
                    <div class="dk-hero-fallback" aria-hidden="true"><span>{{ $brand['initials'] }}</span></div>
                @endif
            </figure>
        @endif
    </div>
</section>
