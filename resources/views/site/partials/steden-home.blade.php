{{-- Op de homepage: de stadspagina's "beste oliebollen in X", zodat de homepage de pagina is voor "beste oliebollen" (zie App\Support\Site\Steden). --}}
@php
    $beste = app(\App\Support\Site\Steden::class)->vanSoort('beste-oliebollen');
@endphp
@if ($beste->isNotEmpty())
<section class="sec" id="steden" aria-labelledby="steden-h"><div class="sec-inner">
    <div class="center" style="max-width:640px;margin:0 auto"><span class="eyebrow rev">Per stad</span><h2 class="h2 rev" id="steden-h">De beste oliebollen <em>per stad</em></h2>
    <p class="body-text rev" style="margin:0 auto">Waar haal je in jouw stad een goede oliebol, en waar let je op? Kies je stad.</p></div>
    <ul class="link-list rev" style="justify-content:center;max-width:880px;margin-left:auto;margin-right:auto">
        @foreach ($beste as $stad)
            <li><a href="{{ route('landingspagina', $stad['slug']) }}">De beste oliebollen in {{ $stad['naam'] }}</a></li>
        @endforeach
    </ul>
    <p class="center rev" style="margin-top:28px"><a href="{{ route('oliebollen-kopen') }}" style="color:var(--gold);font-weight:700">Oliebollen kopen in jouw stad &rarr;</a></p>
</div></section>
@endif
