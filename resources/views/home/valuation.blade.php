{{-- Valoración + franja de confianza (cifras o textos de Ajustes; ver HomePage::trustItems). --}}
<section class="pt-section pt-valuation" aria-labelledby="pt-valuation-title">
    <div class="pt-layers">
        <img src="{{ asset('images/portada/valoracion.webp') }}" alt="El doctor valora el rostro de una paciente" width="900" height="1200" loading="lazy" decoding="async">
        <img src="{{ asset('images/portada/sonrisa.webp') }}" alt="Una paciente sonríe junto al doctor" width="620" height="671" loading="lazy" decoding="async">
    </div>
    <div>
        <h2 id="pt-valuation-title">{{ $page['texts']['valuationTitle'] }}</h2>
        <p>{{ $page['texts']['valuationLead'] }}</p>
        @if ($page['trustItems']->isNotEmpty())
            <ul>
                @foreach ($page['trustItems'] as $item)
                    <li>
                        <i class="pt-ico" aria-hidden="true"><x-site-icon name="check" /></i>
                        <span>@if ($item['value'])<strong>{{ $item['value'] }}</strong> @endif{{ $item['label'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-pt-button :href="$brand['contactUrl']">{{ $page['hero']['primaryCta'] }}</x-pt-button>
    </div>
</section>
