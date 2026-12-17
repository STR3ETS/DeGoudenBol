@props([
    'title' => null,
    'description' => null,
    'mainClass' => '',
    'noindex' => false,
    'ogImage' => null,
])
@php
    $liveJson = \App\Support\Site\LiveData::json();
    $fullTitle = $title ? $title.' | De Gouden Bol' : 'De Gouden Bol | De Nieuwe Oliebollen Test';
    $canonical = url()->current();
@endphp
<!DOCTYPE html>
<html lang="nl">
<head>
@include('site.partials.head-script')
@include('site.partials.gtm-head')
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $fullTitle }}</title>
@if ($description)
<meta name="description" content="{{ $description }}">
@endif
@if ($noindex || ! app()->isProduction())
<meta name="robots" content="noindex,nofollow">
@endif
<meta property="og:type" content="website">
<meta property="og:locale" content="nl_NL">
<meta property="og:site_name" content="De Gouden Bol">
<meta property="og:title" content="{{ $fullTitle }}">
@if ($description)
<meta property="og:description" content="{{ $description }}">
@endif
<meta property="og:url" content="{{ $canonical }}">
@if ($ogImage)
<meta property="og:image" content="{{ $ogImage }}">
@endif
<link rel="canonical" href="{{ $canonical }}">
<meta name="theme-color" content="#FAF5EA">
<link rel="icon" href="/site/assets/775fcbfdfd6952a489c532c1b61d77ec83ffc479.svg" type="image/svg+xml">
<link rel="preload" href="/site/assets/b42951014c5eca12749d87a4706caf22dc4fe081.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/site/assets/74db058fe06da79b5dbf5b33d12041ddd45de510.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/site/assets/82843df790355b2d6db762b59a8ceb2db51b6cf1.css">
{{-- Ranglijsten (17 dec 2026): de link van een rij is over de hele rij klikbaar (.rank-name a::after, inset:0), maar zonder
     position:relative op de rij lag het klikvlak van de laatste rij over de hele lijst en opende elke rij dezelfde bakker.
     Hier en niet in de geïmporteerde css, zodat een nieuwe site-import het niet wist. --}}
<style>.vl-row{position:relative}</style>
{{-- Inlogknop voor deelnemers in de header (11 nov 2026: bakkers konden het portaal niet vinden). Hier en niet in de geïmporteerde css, zodat een nieuwe site-import hem niet wist. --}}
<style>.nav-acties{display:flex;align-items:center;gap:12px}.nav-login{display:inline-flex;align-items:center;gap:8px;border:1.5px solid var(--dark);color:var(--dark);padding:8.5px 18px;border-radius:99px;font-size:.75rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;text-decoration:none;transition:all .25s}.nav-login:hover{background:var(--dark);color:var(--cream)}.nav-login-m{display:none}@media(max-width:1320px){.nav-acties .nav-login span{display:none}.nav-acties .nav-login{padding:9.5px}}@media(min-width:769px) and (max-width:1240px){.nav,.nav.scrolled{padding-left:28px;padding-right:28px}.nav-logo,.nav-acties{flex:none}.nav-links{gap:20px}.nav-links a,.nav-cta{white-space:nowrap}.nav-cta{padding:10px 18px}}@media(min-width:769px) and (max-width:1100px){.nav-links{gap:14px}.nav-links a{font-size:.72rem}.nav-cta{font-size:.68rem;padding:10px 14px}}@media(min-width:769px) and (max-width:960px){.nav-acties .nav-login{display:none}}@media(max-width:768px){.nav-acties{display:none}.nav-menu .nav-login-m{display:inline-flex;margin:18px 0 0 10px}}</style>
<script type="application/ld+json">{"@@context": "https://schema.org", "@type": "Organization", "name": "De Gouden Bol", "url": "{{ url('/') }}", "description": "De Nieuwe Oliebollen Test: een onafhankelijke, blinde zoektocht naar de beste oliebol van Nederland.", "email": "info@degoudenoliebol.nl"}</script>
<script type="application/ld+json">{"@@context": "https://schema.org", "@type": "WebSite", "name": "De Gouden Bol", "url": "{{ url('/') }}", "inLanguage": "nl"}</script>
{{ $structured ?? '' }}
{{ $head ?? '' }}
</head><body>
@include('site.partials.gtm-body')
<a class="skip" href="#main">Ga naar de inhoud</a>
@include('site.partials.loader')
@include('site.partials.header')
<main id="main"{!! $mainClass !== '' ? ' class="'.e($mainClass).'"' : '' !!}>
{{ $slot }}
</main>
@include('site.partials.footer')
@include('site.partials.widget')
<script src="/site/assets/f09daa7f7315e68a8b4af036abab52ea88446eb7.js?v=2" defer></script>
{{ $scripts ?? '' }}
@include('site.partials.cookiekeuze')
</body>
</html>
