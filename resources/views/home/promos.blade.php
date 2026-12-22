{{-- Banners promocionales (imágenes editables en Configuración → Banners Home).
     Cada diapositiva es una tarjeta: foto encuadrada a la izquierda y texto con botón al lado (debajo en móvil).
     El encuadre muestra la parte izquierda de la imagen (ver portada.css). Los controles van fuera del bloque de texto.
     Teclado (← →), deslizamiento y reproducción automática en resources/js/app.js. --}}
@php($banners = $page['promoBanners']->filter(fn ($banner) => ! empty($banner['image']))->values())
@if ($banners->isNotEmpty())
    <section class="banners-carousel-wrap dk-promos">
        <div class="banners-carousel" role="region" aria-roledescription="carrusel" aria-label="Banners promocionales"
             @if ($banners->count() > 1) tabindex="0" @endif>
            <div class="banners-carousel-inner">
                @foreach ($banners as $index => $banner)
                    <article class="banner-slide tone-{{ $index % 3 }}" data-slide="{{ $index }}"
                             role="group" aria-roledescription="diapositiva" aria-label="{{ $index + 1 }} de {{ $banners->count() }}: {{ $banner['title'] }}"
                             @if ($index > 0) aria-hidden="true" @endif>
                        <div class="banner-slide-media">
                            {{-- width/height dan la proporción (16:9) y evitan saltos de diseño. --}}
                            <img src="{{ $banner['image'] }}" alt="{{ $banner['title'] }}" width="1600" height="900"
                                 loading="lazy" decoding="async" onerror="this.remove()">
                        </div>
                        <div class="banner-slide-overlay">
                            <strong>{{ $banner['title'] }}</strong>
                            <p>{{ $banner['text'] }}</p>
                            <x-pt-button :href="$banner['url']">{{ $banner['cta'] }}</x-pt-button>
                        </div>
                    </article>
                @endforeach
            </div>

            @if ($banners->count() > 1)
                <div class="pt-promo-nav">
                    <button type="button" class="banner-control banner-prev" aria-label="Banner anterior"><span aria-hidden="true">‹</span></button>
                    <div class="banner-indicators">
                        @foreach ($banners as $index => $banner)
                            <button type="button" class="banner-indicator{{ $index === 0 ? ' active' : '' }}" data-index="{{ $index }}" aria-label="Ir a banner {{ $index + 1 }}" @if($index === 0) aria-current="true" @endif></button>
                        @endforeach
                    </div>
                    <button type="button" class="banner-control banner-next" aria-label="Banner siguiente"><span aria-hidden="true">›</span></button>
                </div>
            @endif
        </div>
    </section>
@endif
