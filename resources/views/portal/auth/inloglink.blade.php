<x-layouts.portal title="Inloggen">
    <div class="mx-auto max-w-[480px]">
        <x-ui.eyebrow>Deelnemersportaal</x-ui.eyebrow>
        <h1 class="kop-pagina mb-6">Welkom <em>terug</em></h1>
        <x-ui.card>
            <p class="body-text mb-5 text-[0.85rem]">Klik op de knop om in te loggen op het deelnemersportaal van De Gouden Bol.</p>
            <form method="post" action="{{ route('portaal.magic.gebruiken') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <x-ui.button type="submit" :breed="true">Inloggen</x-ui.button>
            </form>
        </x-ui.card>
    </div>
</x-layouts.portal>
