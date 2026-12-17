<?php

namespace App\Support\Site;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * De stadspagina's van de contentmachine, per soort. De machine schrijft per stad een pagina
 * "oliebollen kopen in X" en "beste oliebollen in X". Zonder overzicht en zonder links tussen die
 * pagina's koos Google bij "oliebollen kopen" en "beste oliebollen" steeds een andere stadspagina,
 * en verdween de site uit de top 100 (december 2026). Daarom per soort één overzicht, en linkt
 * elke stadspagina naar de andere steden en naar de andere pagina's over dezelfde stad.
 *
 * Een nieuwe stadspagina doet vanzelf mee: alles komt uit de slugs van MachineContent.
 */
class Steden
{
    /**
     * Voorvoegsel van de slug => hoe de soort heet en waar het overzicht staat.
     *
     * @var array<string, array{label: string, overzicht: string, overzichtLabel: string}>
     */
    public const array SOORTEN = [
        'oliebollen-kopen' => ['label' => 'Oliebollen kopen', 'overzicht' => '/oliebollen-kopen', 'overzichtLabel' => 'Alle steden'],
        'beste-oliebollen' => ['label' => 'De beste oliebollen', 'overzicht' => '/', 'overzichtLabel' => 'De beste oliebollen van Nederland'],
    ];

    /** Kleine woorden die in een plaatsnaam klein blijven: Alphen aan den Rijn, Bergen op Zoom. */
    private const array KLEIN = ['aan', 'den', 'de', 'der', 'op', 'het', 'van', 'bij', 'in', 'ter', 'ten', 'onder'];

    /** Plaatsen met een echt streepje in de naam. */
    private const array MET_STREEPJE = ['etten-leur', 'sint-michielsgestel', 'sint-oedenrode', 'hardinxveld-giessendam', 'sint-maartensdijk'];

    public function __construct(private readonly MachineContent $content) {}

    /**
     * De stadspagina's van één soort, op plaatsnaam.
     *
     * @return Collection<int, array{slug: string, stad: string, naam: string}>
     */
    public function vanSoort(string $soort): Collection
    {
        return $this->alle()->where('soort', $soort)->sortBy('naam', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Wat er onder een landingspagina komt: de andere steden van dezelfde soort en de andere
     * pagina's over dezelfde stad. Null als er niets bij hoort.
     *
     * @return array{naam: ?string, zelfdeStad: list<array{slug: string, label: string}>, soort: ?array{label: string, overzicht: string, overzichtLabel: string, steden: list<array{slug: string, naam: string}>}}|null
     */
    public function rond(string $slug): ?array
    {
        $alle = $this->alle();
        $deze = $alle->firstWhere('slug', $slug);

        if ($deze === null) {
            return null;
        }

        // De stad van een pagina buiten de soorten (zoals oliebollen-den-haag): de langste stad uit de soorten waarop de slug eindigt.
        $stad = $deze['stad'] ?? $alle->pluck('stad')->filter()->unique()
            ->filter(fn (string $s) => str_ends_with($slug, '-'.$s))
            ->sortByDesc(fn (string $s) => strlen($s))->first();
        $naam = $stad === null ? null : ($alle->first(fn ($p) => $p['stad'] === $stad && $p['soort'] !== null)['naam'] ?? self::naam($stad));

        $zelfdeStad = $stad === null ? [] : $alle
            ->filter(fn ($p) => $p['slug'] !== $slug && ($p['stad'] === $stad || ($p['soort'] === null && str_ends_with($p['slug'], '-'.$stad))))
            ->sortBy(fn ($p) => $p['soort'] === null ? 1 : 0)
            ->map(fn ($p) => ['slug' => $p['slug'], 'label' => $p['soort'] !== null ? self::SOORTEN[$p['soort']]['label'].' in '.$naam : $p['titel']])
            ->values()->all();

        $soort = null;
        if ($deze['soort'] !== null) {
            $soort = self::SOORTEN[$deze['soort']] + [
                'steden' => $this->vanSoort($deze['soort'])->reject(fn ($p) => $p['slug'] === $slug)
                    ->map(fn ($p) => ['slug' => $p['slug'], 'naam' => $p['naam']])->values()->all(),
            ];
        }

        if ($zelfdeStad === [] && ($soort === null || $soort['steden'] === [])) {
            return null;
        }

        return ['naam' => $naam, 'zelfdeStad' => $zelfdeStad, 'soort' => $soort];
    }

    /**
     * De plaatsnaam uit een slug: den-haag wordt Den Haag, s-hertogenbosch wordt 's-Hertogenbosch.
     * Staat de naam in de titel van de pagina, dan geldt die schrijfwijze (zie alle()).
     */
    public static function naam(string $stad): string
    {
        if (in_array($stad, self::MET_STREEPJE, true)) {
            return implode('-', array_map(self::hoofdletter(...), explode('-', $stad)));
        }

        if (str_starts_with($stad, 's-')) {
            return "'s-".self::naam(substr($stad, 2));
        }

        $woorden = explode('-', $stad);

        return implode(' ', array_map(fn (string $w, int $i) => $i > 0 && in_array($w, self::KLEIN, true) ? $w : self::hoofdletter($w), $woorden, array_keys($woorden)));
    }

    private static function hoofdletter(string $woord): string
    {
        return str_starts_with($woord, 'ij') ? 'IJ'.substr($woord, 2) : Str::ucfirst($woord);
    }

    /**
     * Alle landingspagina's met hun soort en stad (null buiten de soorten).
     *
     * @return Collection<int, array{slug: string, titel: string, soort: ?string, stad: ?string, naam: ?string}>
     */
    private function alle(): Collection
    {
        return $this->content->landingspaginas()->values()->map(function (array $pagina): array {
            $slug = (string) $pagina['slug'];
            $titel = (string) ($pagina['title'] ?? '');

            foreach (array_keys(self::SOORTEN) as $voorvoegsel) {
                if (str_starts_with($slug, $voorvoegsel.'-')) {
                    $stad = substr($slug, strlen($voorvoegsel) + 1);

                    return ['slug' => $slug, 'titel' => $titel, 'soort' => $voorvoegsel, 'stad' => $stad, 'naam' => self::uitTitel($stad, $titel) ?? self::naam($stad)];
                }
            }

            return ['slug' => $slug, 'titel' => $titel, 'soort' => null, 'stad' => null, 'naam' => null];
        });
    }

    /**
     * De plaatsnaam zoals hij in de titel staat ("in Den Haag"), of null als hij er niet in staat.
     * Een titel in kleine letters zegt niets over de schrijfwijze: dan ook null.
     */
    private static function uitTitel(string $stad, string $titel): ?string
    {
        $patroon = "~(?:['’])?(?<!\p{L})".implode('[\s-]+', array_map(fn (string $w) => preg_quote($w, '~'), explode('-', $stad))).'(?!\p{L})~iu';

        if (! preg_match($patroon, $titel, $m) || mb_strtolower($m[0]) === $m[0]) {
            return null;
        }

        return $m[0];
    }
}
