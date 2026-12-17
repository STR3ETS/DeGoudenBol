{{-- Het overzicht voor "oliebollen kopen": de steden komen uit de stadspagina's van de contentmachine (App\Support\Site\Steden). --}}
<x-layouts.site title="Oliebollen kopen in jouw stad" description="Oliebollen kopen? Kies je stad, lees waar je op let bij een goede oliebol en bekijk per provincie de Voorlijst van De Gouden Bol." main-class="page-sec">
    <section class="page-hero" aria-labelledby="h1">
        <div class="bgv bgv-sugar" aria-hidden="true" style="background-image:url(/site/assets/de9a2decc8dbca0f6e523df67380ff6cd81b1c8f.jpg)"></div>
        <div class="hero-vol" aria-hidden="true">KOPEN</div>
        <div class="page-hero-inner">
            <span class="eyebrow">Oliebollen kopen</span>
            <h1 class="h1" id="h1">Oliebollen kopen <em>in jouw stad</em></h1>
            <p class="lead">Kies je stad en lees waar je op let bij het kopen van oliebollen. Zo haal je deze jaarwisseling een goede bol in huis.</p>
        </div>
    </section>

    @if ($steden->isNotEmpty())
        <section class="sec" id="steden" aria-labelledby="steden-h"><div class="sec-inner">
            <span class="eyebrow">Per stad</span>
            <h2 class="h2" id="steden-h">Kies <em>je stad</em></h2>
            <ul class="link-list">
                @foreach ($steden as $stad)
                    <li><a href="{{ route('landingspagina', $stad['slug']) }}">Oliebollen kopen in {{ $stad['naam'] }}</a></li>
                @endforeach
            </ul>
        </div></section>
    @endif

    <section class="sec bg-linen" id="waar-let-je-op" aria-labelledby="letop-h"><div class="sec-inner">
        <span class="eyebrow">Goed kopen</span>
        <h2 class="h2" id="letop-h">Waar let je op bij <em>een goede oliebol?</em></h2>
        <ul class="list-plain" style="max-width:720px">
            <li><span><b>Vers.</b> Een oliebol is op zijn best kort na het bakken. Vraag gerust wanneer de laatste lading uit de olie kwam.</span></li>
            <li><span><b>Krokant, niet vet.</b> Een dunne, knapperige korst en een luchtige binnenkant. Voelt de bol zwaar en vet, dan is hij vaak te koel gebakken.</span></li>
            <li><span><b>Kleur en geur.</b> Mooi goudbruin, zonder donkere randen, en een frisse geur zonder oude olie.</span></li>
            <li><span><b>Op tijd bestellen.</b> Rond oudejaarsdag staan er lange rijen. Veel bakkers en kramen nemen vooraf bestellingen aan.</span></li>
            <li><span><b>Opwarmen.</b> Een bol van gisteren warm je een paar minuten op in de oven. In de magnetron wordt hij taai.</span></li>
        </ul>
    </div></section>

    <section class="sec" id="getest" aria-labelledby="getest-h"><div class="sec-inner">
        <span class="eyebrow">Blind getest</span>
        <h2 class="h2" id="getest-h">De beste oliebollen <em>per provincie</em></h2>
        <p class="body-text" style="max-width:640px;margin-bottom:28px">De Gouden Bol test oliebollen blind: het panel ziet alleen het product en een testnummer, en beoordeelt op een vast 100-puntenmodel. Per provincie verschijnt een openbare Voorlijst.</p>
        <div class="btn-row" style="justify-content:flex-start"><a href="{{ route('provincies.index') }}" class="btn-pill btn-pill-lg"><span>Bekijk de provincies</span></a><a href="{{ route('home') }}#steden" class="btn-pill-out btn-pill-out-lg">De beste oliebollen per stad</a></div>
    </div></section>
</x-layouts.site>
