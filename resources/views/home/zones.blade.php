{{-- Tratamientos por zona (App\View\TreatmentZones). La tarjeta se expande con resources/js/app.js; sin JS queda abierta la primera. --}}
<section id="servicios" class="pt-section" aria-labelledby="pt-zones-title">
    <div class="pt-head">
        <h2 id="pt-zones-title">{{ $page['texts']['zonesTitle'] }}</h2>
        <p>{{ $page['texts']['zonesLead'] }}</p>
    </div>

    @if ($page['zones']->isNotEmpty())
        <div class="pt-zones">
            @foreach ($page['zones'] as $zone)
                <article class="pt-zone {{ $loop->first ? 'is-open' : '' }}" data-zone-card>
                    <img src="{{ asset('images/portada/'.$zone['key'].'.webp') }}" alt="" width="900" height="1200" loading="lazy" decoding="async" style="object-position: {{ $zone['focus'] }}">
                    <h3><button type="button" aria-expanded="{{ $loop->first ? 'true' : 'false' }}" aria-controls="zona-{{ $zone['key'] }}">
                        <span>{{ $zone['title'] }}</span>
                        <i class="pt-ico" aria-hidden="true"><x-site-icon name="arrow" /></i>
                    </button></h3>
                    <div class="pt-zone-info" id="zona-{{ $zone['key'] }}">
                        <ul>
                            @foreach ($zone['services']->take(\App\View\TreatmentZones::HIGHLIGHTS) as $service)
                                <li><a href="{{ route('services.show', $service) }}">
                                    <strong>{{ $service->name }}</strong>
                                    @if (filled($service->short_description))
                                        <span>{{ $service->short_description }}</span>
                                    @endif
                                </a></li>
                            @endforeach
                        </ul>
                        <a class="pt-more" href="{{ route('services.index', ['zona' => $zone['key']]) }}">{{ $zone['more'] }}</a>
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    @if ($page['otherServices']->isNotEmpty())
        <div class="pt-others">
            <h3>Más tratamientos</h3>
            <div class="pt-others-grid">
                @foreach ($page['otherServices'] as $service)
                    @include('home.service-card', ['service' => $service])
                @endforeach
            </div>
        </div>
    @endif

    <p class="pt-catalog"><a class="pt-more" href="{{ route('services.index') }}">Ver catálogo completo</a></p>
</section>
