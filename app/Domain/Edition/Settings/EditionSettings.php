<?php

namespace App\Domain\Edition\Settings;

use App\Domain\Edition\Enums\CharityBasis;
use App\Domain\Edition\Enums\FinalistFallback;
use App\Domain\Edition\Enums\LogisticsMode;
use App\Domain\Edition\Enums\ParticipationModel;
use BackedEnum;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Alles wat per editie kan verschillen en dus geen code is.
 * Defaults volgen de adviezen uit de briefing (docs/07).
 */
final readonly class EditionSettings
{
    /**
     * @param  list<string>  $publicationDays
     * @param  list<string>  $tieBreakOrder  Criteriumcodes in beslisvolgorde bij gelijke stand.
     * @param  bool  $rankingSecretUntilPublication  Briefing 29 okt: de ranglijst blijft geheim tot de hoofdpublicatie; alle batches schuiven door naar dat moment.
     * @param  int  $reportDueDays  Persoonlijk rapport uiterlijk zoveel dagen na de keuring in het portaal.
     * @param  int  $discountPercentage  Kortingsactie (filmpje delen en De Gouden Bol taggen); 0 zet de actie uit.
     * @param  int  $discountHoldDays  Zo lang houdt een aanmelding met kortingsaanvraag de plek vast.
     * @param  int  $pickupFeeCents  Ophaalservice op vrijdag, excl. btw.
     * @param  int  $changeDeadlineHours  Aanlevermoment of ophaalvrijdag wijzigen kan tot zoveel uur vooraf.
     * @param  int  $openingOfferCents  Tijdelijke openingsactie: deelnameprijs excl. btw zolang de actie loopt; 0 zet de actie uit (dan gelden standaardprijs en kortingsactie).
     * @param  int  $plainAddonCents  Extra test van de naturel oliebol bij de aanmelding, excl. btw; 0 zet de optie uit.
     * @param  list<int|string>  $visibilitySpotPricesCents  Prijs per betaalde zichtbaarheidsplek (eerste waarde is plek 1), excl. btw; leeg zet de plekken uit.
     * @param  list<int|string>  $visibilitySpotRegularPricesCents  Regulier tarief per plek, doorgestreept naast de prijs; leeg toont alleen de prijs.
     * @param  bool  $visibilitySpotsStartAtPublication  Nieuwe plekken worden pas zichtbaar vanaf de hoofdpublicatie in plaats van direct na betaling.
     * @param  int  $bundleCents  Alles-in-één deelnamepakket (test met krenten, test naturel en ophalen), excl. btw. Vervangt alle keuzes bij de aanmelding zolang het aan staat; 0 zet het uit.
     * @param  int  $bundleRegularCents  Normale prijs van dat pakket, doorgestreept naast de actieprijs; 0 toont alleen de prijs.
     * @param  int  $totalCapacity  Landelijk maximum aantal deelnemers, bovenop het maximum per provincie; 0 is geen landelijk maximum.
     * @param  int  $videoAddonCents  Filmpje van de kraam of bakkerij als betaalde extra bij de aanmelding, excl. btw; 0 zet de optie uit.
     * @param  int  $videoAddonRegularCents  Normale prijs van het filmpje, doorgestreept naast de prijs; 0 toont alleen de prijs.
     * @param  list<array{name?: string, price_cents?: int|string}>  $partnerPackages  Partnerpakketten (naam en prijs excl. btw) die de organisatie bij een aanmelding met betaallink kan meegeven; leeg zet de keuze uit. Puur commercieel; staat los van de test.
     * @param  string  $certificateSignatory  Naam die op het certificaat van deelname boven "Namens de jury" staat; leeg laat de regel open voor een handtekening.
     * @param  bool  $autoQueueSamples  Een monster staat na ontvangst en nummering vanzelf klaar voor alle actieve panelleden, zonder dat iemand een testsessie plant.
     * @param  int  $publicationApprovals  Zoveel mensen moeten een publicatie of correctiedossier goedkeuren; de indiener telt nooit mee. Standaard twee; voor 2026 één, omdat alleen Bennie en Gill in het systeem werken (dec 2026).
     * @param  bool  $paperDoubleEntry  Een door de organisatie ingevoerde scorekaart telt pas na twee gelijke invoeren door verschillende medewerkers; uit = één invoer volstaat.
     */
    public function __construct(
        public int $capacityPerProvince = 50,
        public int $provincialListLength = 10,
        public int $nationalListLength = 10,
        public int $maxFinalists = 12,
        public float $publishThreshold = 5.0,
        public int $minValidCards = 6,
        public int $maxSamplesPerSession = 8,
        public int $freshnessWindowMinutes = 180,
        public int $outlierDeviationPoints = 15,
        public int $roundingDecimals = 1,
        public array $publicationDays = ['tuesday', 'friday'],
        public string $publicationTime = '12:00',
        public ?string $quietPeriodFrom = null,
        public int $voucherCountPerWinner = 10,
        public int $voucherValueCents = 4500,
        public int $voucherMaxPerEmail = 1,
        public array $tieBreakOrder = ['smaak', 'structuur_luchtigheid', 'versheid', 'vulling_verhouding'],
        public FinalistFallback $finalistFallback = FinalistFallback::NextInLine,
        public LogisticsMode $logisticsMode = LogisticsMode::Delivery,
        public ParticipationModel $participationModel = ParticipationModel::B,
        public int $piecesPerEntry = 20,
        public string $productVariant = 'krenten_rozijnen',
        public bool $showPanelAfterEdition = true,
        public string $publicSubscoresScope = 'top10_final',
        public int $charityPercentage = 10,
        public CharityBasis $charityBasis = CharityBasis::Received,
        public bool $rankingSecretUntilPublication = true,
        public int $reportDueDays = 3,
        public int $discountPercentage = 50,
        public int $discountHoldDays = 7,
        public bool $pickupEnabled = true,
        public int $pickupFeeCents = 4500,
        public int $changeDeadlineHours = 24,
        public int $openingOfferCents = 0,
        public int $plainAddonCents = 0,
        public array $visibilitySpotPricesCents = [],
        public array $visibilitySpotRegularPricesCents = [],
        public bool $visibilitySpotsStartAtPublication = false,
        public int $bundleCents = 0,
        public int $bundleRegularCents = 0,
        public int $totalCapacity = 0,
        public int $videoAddonCents = 0,
        public int $videoAddonRegularCents = 0,
        public array $partnerPackages = [],
        public string $certificateSignatory = '',
        public bool $autoQueueSamples = false,
        public bool $paperDoubleEntry = true,
        public int $publicationApprovals = 2,
    ) {}

    /**
     * Het aantal goedkeuringen voor een publicatie of correctiedossier; nooit minder dan één.
     */
    public function requiredApprovals(): int
    {
        return max(1, $this->publicationApprovals);
    }

    /**
     * De partnerpakketten met een naam en een prijs, in de volgorde van de instelling.
     *
     * @return list<array{name: string, price_cents: int}>
     */
    public function partnerPackages(): array
    {
        $packages = [];

        foreach ($this->partnerPackages as $package) {
            $name = trim((string) ($package['name'] ?? ''));
            $price = (int) ($package['price_cents'] ?? 0);

            if ($name !== '' && $price > 0) {
                $packages[] = ['name' => $name, 'price_cents' => $price];
            }
        }

        return $packages;
    }

    /**
     * @return array{name: string, price_cents: int}|null
     */
    public function partnerPackage(?string $name): ?array
    {
        foreach ($this->partnerPackages() as $package) {
            if ($package['name'] === trim((string) $name)) {
                return $package;
            }
        }

        return null;
    }

    public function videoAddonEnabled(): bool
    {
        return $this->videoAddonCents > 0;
    }

    /**
     * De normale prijs van het filmpje, alleen als die hoger is dan wat de bakker nu betaalt.
     */
    public function videoAddonRegularPrice(): ?int
    {
        return $this->videoAddonEnabled() && $this->videoAddonRegularCents > $this->videoAddonCents ? $this->videoAddonRegularCents : null;
    }

    public function bundleEnabled(): bool
    {
        return $this->bundleCents > 0;
    }

    /**
     * Regulier tarief van een zichtbaarheidsplek in centen excl. btw, of null als er geen hoger regulier tarief is.
     */
    public function visibilitySpotRegularPrice(int $position): ?int
    {
        $regular = $this->visibilitySpotRegularPricesCents[$position - 1] ?? null;

        return $regular !== null && (int) $regular > (int) $this->visibilitySpotPrice($position) ? (int) $regular : null;
    }

    public function visibilitySpotsEnabled(): bool
    {
        return $this->visibilitySpotPricesCents !== [];
    }

    /**
     * Prijs van een zichtbaarheidsplek in centen excl. btw, of null als die plek niet bestaat.
     */
    public function visibilitySpotPrice(int $position): ?int
    {
        $price = $this->visibilitySpotPricesCents[$position - 1] ?? null;

        return $price === null ? null : (int) $price;
    }

    public function openingOfferEnabled(): bool
    {
        return $this->openingOfferCents > 0;
    }

    public function plainAddonEnabled(): bool
    {
        return $this->plainAddonCents > 0;
    }

    public function discountEnabled(): bool
    {
        return $this->discountPercentage > 0 && $this->discountPercentage < 100;
    }

    /**
     * Prijs na korting, in centen; afgerond op hele centen.
     */
    public function discountedCents(int $priceCents): int
    {
        return (int) round($priceCents * (100 - $this->discountPercentage) / 100);
    }

    /**
     * @param  array<string, mixed>  $data  Snake_case sleutels zoals opgeslagen in de database.
     */
    public static function fromArray(array $data): self
    {
        $arguments = [];

        foreach (self::parameters() as $name => ['enum' => $enum, 'nullable' => $nullable]) {
            $key = Str::snake($name);

            if (! array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];

            if ($value === null && ! $nullable) {
                continue;
            }

            if ($enum !== null && $value !== null && ! $value instanceof BackedEnum) {
                $value = $enum::from($value);
            }

            $arguments[$name] = $value;
        }

        return new self(...$arguments);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [];

        foreach (array_keys(self::parameters()) as $name) {
            $value = $this->{$name};
            $result[Str::snake($name)] = $value instanceof BackedEnum ? $value->value : $value;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $changes  Snake_case of camelCase sleutels.
     */
    public function with(array $changes): self
    {
        $normalized = [];

        foreach ($changes as $key => $value) {
            $normalized[Str::snake($key)] = $value;
        }

        return self::fromArray([...$this->toArray(), ...$normalized]);
    }

    /**
     * @return array<string, array{enum: class-string<BackedEnum>|null, nullable: bool}>
     */
    private static function parameters(): array
    {
        static $parameters = null;

        if ($parameters !== null) {
            return $parameters;
        }

        $parameters = [];

        foreach ((new ReflectionClass(self::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $class = $type instanceof ReflectionNamedType && ! $type->isBuiltin() ? $type->getName() : null;

            $parameters[$parameter->getName()] = [
                'enum' => $class !== null && is_subclass_of($class, BackedEnum::class) ? $class : null,
                'nullable' => $type === null || $type->allowsNull(),
            ];
        }

        return $parameters;
    }
}
