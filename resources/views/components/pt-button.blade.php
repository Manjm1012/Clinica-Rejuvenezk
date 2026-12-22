@props(['href', 'icon' => 'arrow', 'variant' => null])
{{-- Botón de la portada: texto + ícono en círculo. Variantes: gold (sobre verde) y glass. --}}
<a href="{{ $href }}" {{ $attributes->class(['pt-btn', 'pt-btn--'.$variant => $variant]) }}>
    <span>{{ $slot }}</span>
    <i class="pt-ico" aria-hidden="true"><x-site-icon :name="$icon" /></i>
</a>
