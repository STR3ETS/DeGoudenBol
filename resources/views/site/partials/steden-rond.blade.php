{{-- Onder een stadspagina: de andere pagina's over dezelfde stad en de andere steden van dezelfde soort (zie App\Support\Site\Steden). --}}
@if ($rond)
<section class="sec bg-linen" id="meer-steden" aria-label="Meer oliebollen per stad"><div class="sec-inner">
    @if ($rond['zelfdeStad'] !== [])
        <span class="eyebrow">Meer over {{ $rond['naam'] }}</span>
        <h2 class="h2">Ook in <em>{{ $rond['naam'] }}</em></h2>
        <ul class="link-list" style="margin-bottom:40px">
            @foreach ($rond['zelfdeStad'] as $pagina)
                <li><a href="{{ route('landingspagina', $pagina['slug']) }}">{{ $pagina['label'] }}</a></li>
            @endforeach
        </ul>
    @endif
    @if ($rond['soort'] && $rond['soort']['steden'] !== [])
        <span class="eyebrow">Andere steden</span>
        <h2 class="h2">{{ $rond['soort']['label'] }} <em>in andere steden</em></h2>
        <ul class="link-list">
            @foreach ($rond['soort']['steden'] as $stad)
                <li><a href="{{ route('landingspagina', $stad['slug']) }}">{{ $stad['naam'] }}</a></li>
            @endforeach
        </ul>
        <p style="margin-top:24px"><a href="{{ $rond['soort']['overzicht'] }}" style="color:var(--gold);font-weight:700">{{ $rond['soort']['overzichtLabel'] }} &rarr;</a></p>
    @endif
</div></section>
@endif
