@php
    use App\Domain\Testing\Enums\SampleRound;
    use App\Filament\Pages\Judging;
    use App\Support\DutchTime;
    use App\Support\Portal\PersonalReport;

    $rows = $this->rows;
    $progress = $this->progress();
    $entry = $this->current();
    $state = $this->workState();
    $round = $this->round();
    $naturel = $entry !== null && $round === SampleRound::Plain;
    $ranksOnly = $entry !== null && $this->ranksOnly();
    $products = $this->products();
    $productKey = array_key_exists($this->product, $products) ? $this->product : 'krenten';
    $rapport = $entry ? $this->finalReport() : null;
    $concept = $entry ? $this->draft() : null;
    $product = $naturel ? ['product' => 'naturel'] : [];
    $bollen = match ($round) {
        SampleRound::Plain => 'naturel oliebollen',
        SampleRound::TieBreak => 'oliebollen voor de beslisronde',
        SampleRound::Final => 'oliebollen voor de finale',
        default => 'oliebollen',
    };
    $binnenKnop = match ($round) {
        SampleRound::Plain => 'Naturel oliebollen zijn binnen',
        SampleRound::TieBreak => 'Beslisronde: oliebollen zijn binnen',
        SampleRound::Final => 'Finale: oliebollen zijn binnen',
        default => 'Oliebollen zijn binnen',
    };
    $klaar = $this->readyDrafts()->count();
    $teMailen = $this->unsentReports()->count();
    $uitkomst = $ranksOnly ? $this->roundOutcome() : null;
    $beslis = $entry ? $this->tieBreak() : null;
    $criteria = $this->criteria();
    $maximum = array_sum(array_column($criteria, 'max'));
    $report = $entry ? $this->report() : null;
    $grade = fn (?float $value): string => $value === null ? '–' : number_format($value, 1, ',', '.');
    $veld = 'w-full rounded-xl border border-espresso/15 bg-white px-3 py-2 text-[0.9rem] text-espresso';
    $segment = fn (bool $active): string => 'flex-1 rounded-full px-3 py-1.5 text-[0.75rem] font-bold '.($active ? 'bg-espresso text-white' : 'text-gedempt');
    $bewaard = $this->savedAt === '' ? 'Opslaan gaat vanzelf.' : 'Vanzelf bewaard om '.$this->savedAt.'.';
    $definitief = 'Definitief maken? Daarna kun je de cijfers niet meer aanpassen.';
@endphp
<x-filament-panels::page>
    <div class="dgb-dash flex flex-col gap-5">

        {{-- De vier stappen, altijd in beeld --}}
        <ol class="dgb-card flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-3 text-[0.82rem] text-espresso">
            @foreach (['Binnenmelden', 'Cijfers invullen', 'Rapport bekijken', 'Definitief maken en mailen'] as $index => $stap)
                <li class="flex items-center gap-2"><span class="grid h-6 w-6 place-items-center rounded-full bg-goud text-[0.72rem] font-extrabold text-espresso">{{ $index + 1 }}</span><span class="font-bold">{{ $stap }}</span></li>
            @endforeach
        </ol>

        {{-- Nummer 1 per provincie, op de cijfers van nu --}}
        <details class="dgb-card px-5 py-3">
            <summary class="cursor-pointer text-[0.9rem] font-extrabold text-espresso">Nummer 1 per provincie (op de cijfers van nu)</summary>
            <p class="mt-2 text-[0.78rem] text-gedempt">Telt mee: definitieve cijfers en helemaal ingevulde concepten van de krentenbol. De provincie is die waar de bakker in staat; klopt die niet, klik dan op de bakker en kies "Provincie wijzigen".</p>
            <ul class="mt-3 grid gap-x-6 gap-y-1.5 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->leaders() as $leader)
                    <li class="flex flex-wrap items-baseline gap-x-2 text-[0.85rem]">
                        <span class="w-28 shrink-0 font-bold text-espresso">{{ $leader['province'] }}</span>
                        @forelse ($leader['leaders'] as $bakker)
                            <button type="button" class="text-left text-espresso underline decoration-espresso/20 hover:decoration-goud" wire:click="select('{{ $bakker['ulid'] }}')">{{ $this->blind ? $bakker['code'] : $bakker['name'] }} <span class="text-gedempt">({{ $grade($bakker['grade']) }})</span></button>
                        @empty
                            <span class="text-gedempt">{{ $leader['count'] === 0 ? 'nog niemand' : '–' }}</span>
                        @endforelse
                        @if (count($leader['leaders']) > 1)
                            <span class="dgb-pill bg-status-waarschuwing-bg text-goud-tekst">gelijk: beslisronde</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>

        <div class="grid items-start gap-5 lg:grid-cols-[21rem_minmax(0,1fr)]">

            {{-- Links: de bakkers --}}
            <aside class="dgb-card flex flex-col gap-3 p-4">
                <p class="text-[0.95rem] font-extrabold text-espresso">{{ $progress['done'] }} van {{ $progress['total'] }} beoordeeld</p>

                @if ($klaar > 0)
                    <div class="flex flex-col gap-2 rounded-2xl bg-status-waarschuwing-bg p-3">
                        <p class="text-[0.8rem] text-espresso"><strong>{{ $klaar }} {{ $klaar === 1 ? 'keuring is' : 'keuringen zijn' }} helemaal ingevuld</strong> maar nog niet definitief.</p>
                        <button type="button" class="dgb-chip dgb-chip--goud self-start" wire:click="finalizeAll" wire:confirm="Alle {{ $klaar }} ingevulde keuringen (krentenbol en naturel) definitief maken? Daarna kun je die cijfers niet meer aanpassen. Er wordt niets gemaild." wire:loading.attr="disabled">Alles definitief maken</button>
                        <p wire:loading wire:target="finalizeAll" class="text-[0.75rem] text-gedempt">Bezig… dit kan even duren.</p>
                    </div>
                @endif

                @if ($teMailen > 0)
                    <div class="flex flex-col gap-2 rounded-2xl bg-status-info-bg p-3">
                        <p class="text-[0.8rem] text-espresso"><strong>{{ $teMailen }} {{ $teMailen === 1 ? 'rapport is' : 'rapporten zijn' }} klaar</strong> maar nog niet naar de bakker gemaild.</p>
                        <button type="button" class="dgb-chip dgb-chip--goud self-start" wire:click="mailAllReports" wire:confirm="Alle {{ $teMailen }} rapporten (krentenbol en naturel) naar de bakkers mailen? Heb je ze gecontroleerd? Een gemaild rapport kun je niet terughalen." wire:loading.attr="disabled">Alle rapporten mailen</button>
                        <p wire:loading wire:target="mailAllReports" class="text-[0.75rem] text-gedempt">Bezig… dit kan even duren.</p>
                    </div>
                @endif

                @if ($this->hasRankingRounds())
                    <div class="flex rounded-full bg-zand p-1" role="group" aria-label="Welke bakkers">
                        <button type="button" class="{{ $segment($this->filter === 'alle') }}" wire:click="showOnly('alle')" aria-pressed="{{ $this->filter === 'alle' ? 'true' : 'false' }}">Alle bakkers</button>
                        <button type="button" class="{{ $segment($this->filter === 'finale') }}" wire:click="showOnly('finale')" aria-pressed="{{ $this->filter === 'finale' ? 'true' : 'false' }}">Finale en beslisronde</button>
                    </div>
                @endif

                <input type="search" wire:model.live.debounce.300ms="search" class="{{ $veld }}" placeholder="Zoek op code of provincie" aria-label="Zoeken">

                <div class="flex rounded-full bg-zand p-1" role="group" aria-label="Sorteren">
                    <button type="button" class="{{ $segment($this->sort === 'code') }}" wire:click="sortBy('code')" aria-pressed="{{ $this->sort === 'code' ? 'true' : 'false' }}">Op code</button>
                    <button type="button" class="{{ $segment($this->sort === 'cijfer') }}" wire:click="sortBy('cijfer')" aria-pressed="{{ $this->sort === 'cijfer' ? 'true' : 'false' }}">Op cijfer</button>
                </div>

                <label class="flex cursor-pointer items-center gap-2 text-[0.82rem] text-espresso">
                    <input type="checkbox" wire:model.live="blind" class="h-4 w-4 accent-goud">
                    <span>Blind keuren (namen verbergen)</span>
                </label>

                <div class="-mx-1 flex max-h-[34rem] flex-col gap-1 overflow-y-auto px-1">
                    @forelse ($rows as $row)
                        <button type="button" wire:key="bakker-{{ $row['ulid'] }}" wire:click="select('{{ $row['ulid'] }}')"
                            class="flex items-center gap-3 rounded-2xl border px-3 py-2.5 text-left {{ $row['ulid'] === $this->selected ? 'border-goud bg-status-waarschuwing-bg' : 'border-transparent hover:bg-zand' }}"
                            @if ($row['ulid'] === $this->selected) aria-current="true" @endif>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-[0.88rem] font-bold text-espresso">{{ $this->displayName($row['name'], $row['code']) }}</span>
                                <span class="block truncate text-[0.72rem] text-gedempt">{{ $this->blind ? $row['province'] : $row['code'].' · '.($row['city'] !== '' ? $row['city'].' · ' : '').$row['province'] }}</span>
                            </span>
                            <span class="flex shrink-0 flex-col items-end gap-1">
                            @if ($row['state'] === 'klaar')
                                <span class="dgb-pill bg-status-succes-bg text-status-succes">{{ $grade($row['grade']) }}</span>
                            @elseif ($row['state'] === 'open' && $row['concept'] !== null)
                                <span class="dgb-pill bg-status-waarschuwing-bg text-goud-tekst">{{ $grade($row['concept']) }} concept</span>
                            @elseif ($row['state'] === 'open' && $row['filled'] > 0)
                                <span class="dgb-pill bg-status-info-bg text-status-info">{{ $row['filled'] }}/{{ count($criteria) }}</span>
                            @elseif ($row['state'] === 'open')
                                <span class="dgb-pill bg-status-info-bg text-status-info">Invullen</span>
                            @else
                                <span class="dgb-pill bg-zand text-gedempt">Nog niet binnen</span>
                            @endif
                            @if ($row['plain'] !== null)
                                <span class="dgb-pill {{ $row['plain']['grade'] !== null ? 'bg-status-succes-bg text-status-succes' : 'bg-zand text-gedempt' }}" title="Extra test: naturel oliebol">N {{ match (true) {
                                    $row['plain']['grade'] !== null => $grade($row['plain']['grade']),
                                    $row['plain']['concept'] !== null => $grade($row['plain']['concept']).' concept',
                                    $row['plain']['filled'] > 0 => $row['plain']['filled'].'/'.count($criteria),
                                    default => 'open',
                                } }}</span>
                            @endif
                            @if ($row['tiebreak'] !== null)
                                <span class="dgb-pill {{ $row['tiebreak'] === 'klaar' ? 'bg-status-succes-bg text-status-succes' : 'bg-status-waarschuwing-bg text-goud-tekst' }}" title="Beslisronde: gelijke stand">B {{ $row['tiebreak'] === 'klaar' ? 'klaar' : 'open' }}</span>
                            @endif
                            @if ($row['final'] !== null)
                                <span class="dgb-pill {{ $row['final']['grade'] !== null ? 'bg-status-succes-bg text-status-succes' : 'bg-status-waarschuwing-bg text-goud-tekst' }}" title="Finale: provinciewinnaar">F {{ $row['final']['grade'] !== null ? $grade($row['final']['grade']) : 'open' }}</span>
                            @endif
                            </span>
                        </button>
                    @empty
                        <div class="dgb-empty">
                            <p class="text-[0.85rem] font-bold text-espresso">Geen bakkers gevonden</p>
                            <p class="text-[0.75rem] text-gedempt">Hier staan de bakkers die betaald hebben.</p>
                        </div>
                    @endforelse
                </div>
            </aside>

            {{-- Rechts: de gekozen bakker --}}
            <section class="flex min-w-0 flex-col gap-4">
                @if ($entry === null)
                    <div class="dgb-card dgb-empty">
                        <p class="text-[0.95rem] font-bold text-espresso">Kies links een bakker</p>
                    </div>
                @else
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-[0.7rem] font-extrabold tracking-[0.14em] text-goud-tekst uppercase">Deelnemer {{ Judging::code($entry) }}</p>
                            <h2 class="font-kop text-[1.9rem] leading-tight font-semibold text-espresso">{{ $this->displayName($entry->public_name, Judging::code($entry)) }}</h2>
                            <div x-data="{ open: false }" class="mt-1 flex flex-wrap items-center gap-2 text-[0.82rem] text-gedempt">
                                <span>Provincie: <strong class="text-espresso">{{ $entry->province?->name }}</strong>@unless ($this->blind)@if ($entry->company?->primaryLocation?->city) · adres in {{ $entry->company->primaryLocation->city }}@endif @endunless</span>
                                <button type="button" class="text-goud-tekst underline" x-on:click="open = ! open" x-show="! open">Provincie wijzigen</button>
                                <span x-show="open" x-cloak class="flex flex-wrap items-center gap-2">
                                    <select wire:model="provinceChoice" class="rounded-xl border border-espresso/15 bg-white px-3 py-1.5 text-[0.85rem] text-espresso" aria-label="Provincie van de kraam">
                                        @foreach ($this->provinceOptions() as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" class="dgb-chip dgb-chip--goud" wire:click="changeProvince" wire:confirm="De bakker verplaatsen naar de gekozen provincie? Kies de provincie waar zijn kraam staat." x-on:click="open = false">Opslaan</button>
                                    <button type="button" class="dgb-chip" x-on:click="open = false">Annuleren</button>
                                </span>
                            </div>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" class="dgb-chip" wire:click="step(-1)">← Vorige</button>
                            <button type="button" class="dgb-chip dgb-chip--goud" wire:click="step(1)">Volgende bakker →</button>
                        </div>
                    </div>

                    @if (count($products) > 1)
                        <div class="dgb-card flex flex-wrap items-center gap-3 px-4 py-3">
                            <p class="text-[0.85rem] font-bold text-espresso">Deze bakker heeft {{ [2 => 'twee', 3 => 'drie', 4 => 'vier'][count($products)] ?? count($products) }} keuringen:</p>
                            <div class="flex flex-wrap rounded-full bg-zand p-1" role="group" aria-label="Keuring">
                                @foreach ($products as $key => $label)
                                    <button type="button" class="rounded-full px-4 py-1.5 text-[0.82rem] font-bold {{ $productKey === $key ? 'bg-espresso text-white' : 'text-gedempt' }}" wire:click="chooseProduct('{{ $key }}')" aria-pressed="{{ $productKey === $key ? 'true' : 'false' }}">{{ $label }}</button>
                                @endforeach
                            </div>
                            <p class="min-w-0 flex-1 text-[0.8rem] text-gedempt">
                                @if ($round === SampleRound::TieBreak)
                                    <strong class="text-espresso">Beslisronde:</strong> gelijke stand op plaats {{ $beslis?->position }} in {{ $entry->province?->name }}. Proef opnieuw; deze cijfers bepalen alleen de volgorde. Hier hoort geen rapport bij.
                                @elseif ($round === SampleRound::Final)
                                    <strong class="text-espresso">Finale:</strong> provinciewinnaar. Een nieuwe, blinde beoordeling; de provinciale score telt niet mee. De hoogste cijfers vormen de top van Nederland. Hier hoort geen rapport bij.
                                @else
                                    Elke keuring heeft eigen cijfers. Je werkt nu aan de <strong class="text-espresso">{{ mb_strtolower($products[$productKey]) }}</strong>.
                                @endif
                            </p>
                        </div>
                    @endif

                    <div class="flex flex-wrap gap-1 rounded-full bg-white p-1 shadow-sm" role="tablist">
                        @foreach (Judging::TABS as $key => $label)
                            <button type="button" role="tab" wire:click="openTab('{{ $key }}')" aria-selected="{{ $this->tab === $key ? 'true' : 'false' }}"
                                class="rounded-full px-5 py-2 text-[0.85rem] font-bold {{ $this->tab === $key ? 'bg-goud text-espresso' : 'text-gedempt hover:text-espresso' }}">{{ $label }}</button>
                        @endforeach
                    </div>

                    {{-- Tab 1: beoordelen --}}
                    @if ($this->tab === 'beoordelen')
                        @if ($state === 'wacht')
                            <div class="dgb-card flex flex-col items-start gap-3 p-6">
                                <p class="text-[1.05rem] font-extrabold text-espresso">De {{ $bollen }} zijn nog niet binnen</p>
                                <p class="text-[0.88rem] text-gedempt">Zijn ze er? Klik dan hieronder. Daarna vul je de cijfers in.</p>
                                <button type="button" class="dgb-chip dgb-chip--goud" wire:click="receive" wire:loading.attr="disabled">{{ $binnenKnop }}</button>
                            </div>
                        @elseif ($state === 'klaar' && $ranksOnly)
                            <div class="dgb-card flex flex-wrap items-end gap-6 p-6">
                                @if ($uitkomst['grade'] ?? null)
                                    <div><p class="text-[0.7rem] font-extrabold tracking-[0.14em] text-gedempt uppercase">Cijfer</p><p class="font-kop text-[3rem] leading-none font-bold text-espresso">{{ $grade($uitkomst['grade']) }}</p></div>
                                @endif
                                @if ($uitkomst['points'] ?? null)
                                    <div><p class="text-[0.7rem] font-extrabold tracking-[0.14em] text-gedempt uppercase">Totaal</p><p class="text-[1.3rem] font-bold text-espresso">{{ PersonalReport::number($uitkomst['points']) }} <span class="text-[0.85rem] font-normal text-gedempt">van {{ $maximum }}</span></p></div>
                                @endif
                                <p class="min-w-0 flex-1 text-[0.85rem] text-espresso">{{ $round === SampleRound::TieBreak ? 'De beslisronde ligt vast. Zodra iedereen uit deze gelijke stand geproefd is, staat de volgorde vast.' : 'De finale ligt vast. Het cijfer telt mee voor de landelijke lijst.' }}</p>
                            </div>
                        @elseif ($state === 'klaar')
                            <div class="dgb-card p-6">
                                <div class="flex flex-wrap items-end gap-6">
                                    <div><p class="text-[0.7rem] font-extrabold tracking-[0.14em] text-gedempt uppercase">Rapportcijfer</p><p class="font-kop text-[3rem] leading-none font-bold text-espresso">{{ $grade($report?->grade) }}</p></div>
                                    <div><p class="text-[0.7rem] font-extrabold tracking-[0.14em] text-gedempt uppercase">Totaal</p><p class="text-[1.3rem] font-bold text-espresso">{{ PersonalReport::number($report?->totalPoints) }} <span class="text-[0.85rem] font-normal text-gedempt">van {{ $maximum }}</span></p></div>
                                    <p class="min-w-0 flex-1 text-[0.8rem] text-gedempt">De cijfers liggen vast. De teksten hieronder kun je nog aanpassen; ze staan op het rapport.</p>
                                </div>
                                <div class="mt-5 divide-y divide-espresso/5">
                                    @foreach ($report?->criteria ?? [] as $criterion)
                                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5">
                                            <span class="min-w-[11rem] flex-1 text-[0.9rem] font-bold text-espresso">{{ $criterion['name'] }}</span>
                                            <span class="w-24 text-[0.9rem] text-gedempt"><strong class="text-espresso">{{ PersonalReport::number($criterion['score']) }}</strong> / {{ $criterion['max'] }}</span>
                                            @if ($this->mayViewReports())
                                                <input type="text" maxlength="70" placeholder="Opmerking (optioneel)" aria-label="Opmerking bij {{ $criterion['name'] }}"
                                                    wire:model.live.blur="texts.remarks.{{ $criterion['code'] }}" class="{{ $veld }} min-w-[12rem] flex-[2]">
                                            @elseif (filled($criterion['remark']))
                                                <span class="min-w-[12rem] flex-[2] text-[0.85rem] text-gedempt">{{ $criterion['remark'] }}</span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            @if ($this->mayViewReports())
                                <div class="grid gap-4 md:grid-cols-2">
                                    <label class="dgb-card flex flex-col gap-2 p-5"><span class="text-[0.72rem] font-extrabold tracking-[0.12em] text-goud-tekst uppercase">★ Wat al goud is</span><textarea rows="4" maxlength="2000" wire:model.live.blur="texts.strengths" class="{{ $veld }}"></textarea></label>
                                    <label class="dgb-card flex flex-col gap-2 p-5"><span class="text-[0.72rem] font-extrabold tracking-[0.12em] text-goud-tekst uppercase">◆ Op weg naar goud</span><textarea rows="4" maxlength="2000" wire:model.live.blur="texts.opportunities" class="{{ $veld }}"></textarea></label>
                                </div>
                            @endif
                            <div class="flex flex-wrap items-center gap-3">
                                <button type="button" class="dgb-chip dgb-chip--goud" wire:click="openTab('rapport')">Naar het rapport →</button>
                                <p class="text-[0.8rem] text-gedempt" aria-live="polite">{{ $bewaard }}</p>
                            </div>
                        @elseif ($this->sample() === null)
                            <div class="dgb-card dgb-empty">
                                <p class="text-[0.95rem] font-bold text-espresso">Dit monster heeft nog geen testnummer</p>
                                <p class="text-[0.8rem] text-gedempt">Geef het een nummer bij Testdagen &gt; Ontvangst &amp; registratie.</p>
                            </div>
                        @elseif ($this->pending()->isEmpty() && ! $this->hasCards())
                            <div class="dgb-card dgb-empty">
                                <p class="text-[0.95rem] font-bold text-espresso">Er is nog geen jurylid voor dit monster</p>
                                <p class="text-[0.8rem] text-gedempt">Maak een jurylid aan bij Testdagen &gt; Panelleden. Daarna kun je hier de cijfers invullen.</p>
                            </div>
                        @else
                            <div class="flex flex-col gap-4">
                                @forelse ($this->pending() as $assignment)
                                    @php
                                        $code = $assignment->panelist->display_code;
                                        $kaart = $this->cards[$code] ?? [];
                                        $ingevuld = collect($criteria)->filter(fn (array $criterion): bool => is_numeric($kaart['scores'][$criterion['code']] ?? null));
                                        $totaal = (int) $ingevuld->sum(fn (array $criterion): int => (int) $kaart['scores'][$criterion['code']]);
                                    @endphp
                                    <div wire:key="kaart-{{ $entry->ulid }}-{{ $productKey }}-{{ $code }}" class="flex flex-col gap-4"
                                        x-data="{ totaal: {{ $totaal }}, ingevuld: {{ $ingevuld->count() }}, reken() { const v = [...$el.querySelectorAll('[data-score]')].map(i => i.value.trim()).filter(x => x !== ''); this.ingevuld = v.length; this.totaal = v.reduce((s, x) => s + (parseInt(x, 10) || 0), 0); }, cijfer() { return this.ingevuld === {{ count($criteria) }} ? (this.totaal / {{ max($maximum, 1) / 10 }}).toFixed(1).replace('.', ',') : '–'; } }">
                                        @if ($this->pending()->count() > 1)
                                            <p class="text-[0.95rem] font-extrabold text-espresso">Jurylid {{ $code }}</p>
                                        @endif

                                        <div class="grid gap-3 sm:grid-cols-3">
                                            <div class="dgb-card px-5 py-4"><p class="text-[0.68rem] font-extrabold tracking-[0.14em] text-gedempt uppercase">Totaal</p><p class="text-[1.6rem] font-bold text-espresso"><span x-text="totaal">{{ $totaal }}</span> <span class="text-[0.8rem] font-normal text-gedempt">van {{ $maximum }}</span></p></div>
                                            <div class="dgb-card bg-status-waarschuwing-bg px-5 py-4"><p class="text-[0.68rem] font-extrabold tracking-[0.14em] text-goud-tekst uppercase">Rapportcijfer</p><p class="text-[1.6rem] font-bold text-espresso"><span x-text="cijfer()">–</span> <span class="text-[0.8rem] font-normal text-gedempt">/ 10</span></p></div>
                                            <div class="dgb-card px-5 py-4"><p class="text-[0.68rem] font-extrabold tracking-[0.14em] text-gedempt uppercase">Ingevuld</p><p class="text-[1.6rem] font-bold text-espresso"><span x-text="ingevuld">{{ $ingevuld->count() }}</span>/{{ count($criteria) }}</p></div>
                                        </div>

                                        <div class="dgb-card divide-y divide-espresso/5 px-5">
                                            @foreach ($criteria as $criterion)
                                                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                                                    <label for="score-{{ $code }}-{{ $criterion['code'] }}" class="min-w-[11rem] flex-1"><span class="block text-[0.95rem] font-bold text-espresso">{{ $criterion['name'] }}</span><span class="block text-[0.75rem] text-gedempt">maximaal {{ $criterion['max'] }} punten</span></label>
                                                    <span class="flex items-center gap-2">
                                                        <input id="score-{{ $code }}-{{ $criterion['code'] }}" data-score type="number" inputmode="numeric" min="0" max="{{ $criterion['max'] }}" step="1" autocomplete="off"
                                                            wire:model.live.blur="cards.{{ $code }}.scores.{{ $criterion['code'] }}" x-on:input="reken()"
                                                            class="w-24 rounded-xl border border-espresso/15 bg-white px-3 py-2 text-right text-[1.1rem] font-bold text-espresso tabular-nums">
                                                        <span class="w-10 text-[0.85rem] text-gedempt">/ {{ $criterion['max'] }}</span>
                                                    </span>
                                                    @unless ($ranksOnly)
                                                        <input type="text" maxlength="70" placeholder="Opmerking (optioneel)" aria-label="Opmerking bij {{ $criterion['name'] }}"
                                                            wire:model.live.blur="cards.{{ $code }}.remarks.{{ $criterion['code'] }}" class="{{ $veld }} min-w-[12rem] flex-[2]">
                                                    @endunless
                                                </div>
                                            @endforeach
                                        </div>

                                        @unless ($ranksOnly)
                                            <div class="grid gap-4 md:grid-cols-2">
                                                <label class="dgb-card flex flex-col gap-2 p-5"><span class="text-[0.72rem] font-extrabold tracking-[0.12em] text-goud-tekst uppercase">★ Wat al goud is</span><textarea rows="3" maxlength="260" wire:model.live.blur="cards.{{ $code }}.strengths" class="{{ $veld }}"></textarea></label>
                                                <label class="dgb-card flex flex-col gap-2 p-5"><span class="text-[0.72rem] font-extrabold tracking-[0.12em] text-goud-tekst uppercase">◆ Op weg naar goud</span><textarea rows="3" maxlength="260" wire:model.live.blur="cards.{{ $code }}.opportunities" class="{{ $veld }}"></textarea></label>
                                            </div>
                                        @endunless
                                    </div>
                                @empty
                                    <div class="dgb-card p-5 text-[0.88rem] text-espresso">Alle kaarten voor dit monster staan er al in. Klik op "Definitief maken" om het cijfer vast te leggen.</div>
                                @endforelse

                                <div class="dgb-card flex flex-wrap items-end gap-4 p-5">
                                    <label class="grid gap-1 text-[0.72rem] font-bold tracking-[0.04em] text-gedempt uppercase">Gekeurd op
                                        <input type="date" wire:model.live.blur="testedOn" max="{{ DutchTime::display(now())->toDateString() }}" class="{{ $veld }} font-normal tracking-normal normal-case" required>
                                    </label>
                                    <div class="min-w-0 flex-1 text-[0.8rem] text-gedempt">
                                        <p class="font-bold text-espresso" aria-live="polite">{{ $bewaard }}</p>
                                        <p>Monster {{ $this->sample()->label() }}. Je kunt alles aanpassen tot je op "Definitief maken" klikt.</p>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        @if ($concept !== null)
                                            <button type="button" class="dgb-chip" wire:click="discardDraft" wire:confirm="Alles wissen wat je voor deze bakker hebt ingevuld?" wire:loading.attr="disabled">Invoer wissen</button>
                                        @endif
                                        @unless ($ranksOnly)
                                            <button type="button" class="dgb-chip" wire:click="openTab('rapport')">Rapport bekijken →</button>
                                        @endunless
                                        <button type="button" class="dgb-chip dgb-chip--goud" wire:click="makeFinal" wire:confirm="{{ $definitief }}" wire:loading.attr="disabled">Definitief maken</button>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endif

                    @if ($ranksOnly && $this->tab !== 'beoordelen')
                        <div class="dgb-card dgb-empty">
                            <p class="text-[0.95rem] font-bold text-espresso">Bij de {{ $round === SampleRound::TieBreak ? 'beslisronde' : 'finale' }} hoort geen rapport, certificaat of mail</p>
                            <p class="text-[0.8rem] text-gedempt">Kies hierboven "Krentenbol" voor het rapport en het certificaat van deze bakker.</p>
                        </div>
                    @endif

                    {{-- Tab 2: rapport --}}
                    @if ($this->tab === 'rapport' && ! $ranksOnly)
                        @if ($rapport === null && $this->conceptReady())
                            <div class="dgb-card flex flex-wrap items-center gap-3 p-4">
                                <p class="min-w-0 flex-1 text-[0.88rem] text-espresso"><strong>Dit is het concept.</strong> Klopt het? Maak het dan definitief. Klopt er iets niet? Pas het aan bij Beoordelen.</p>
                                <button type="button" class="dgb-chip" wire:click="openTab('beoordelen')">← Aanpassen</button>
                                <button type="button" class="dgb-chip dgb-chip--goud" wire:click="makeFinal" wire:confirm="{{ $definitief }}" wire:loading.attr="disabled">Definitief maken</button>
                            </div>
                            <iframe src="{{ route('documenten.rapport-concept', ['entry' => $entry->ulid, ...$product]) }}" title="Conceptrapport" class="h-[62rem] w-full rounded-3xl border border-espresso/10 bg-white" loading="lazy"></iframe>
                        @elseif ($rapport === null)
                            <div class="dgb-card dgb-empty"><p class="text-[0.95rem] font-bold text-espresso">Nog geen rapport</p><p class="text-[0.8rem] text-gedempt">Het rapport staat hier zodra alle cijfers zijn ingevuld.</p></div>
                        @elseif (! $this->mayViewReports())
                            <div class="dgb-card dgb-empty"><p class="text-[0.95rem] font-bold text-espresso">Je mag het rapport niet openen</p><p class="text-[0.8rem] text-gedempt">Dat kan met de rol Scorecontrole, Communicatie of Publicatie.</p></div>
                        @else
                            @php
                                $reportFrame = route('documenten.rapporten', ['ids' => $rapport->getKey(), 'ingesloten' => 1]);
                                $reportUrl = $this->blind ? $reportFrame : route('documenten.rapporten', ['ids' => $rapport->getKey()]);
                            @endphp
                            <div class="flex flex-wrap items-center gap-3">
                                <a href="{{ $reportUrl }}" target="_blank" rel="noopener" class="dgb-chip dgb-chip--goud">Printen of opslaan als pdf</a>
                                <button type="button" class="dgb-chip" wire:click="openTab('mail')">Naar mailen →</button>
                            </div>
                            <iframe src="{{ $reportFrame }}" title="Rapport" class="h-[62rem] w-full rounded-3xl border border-espresso/10 bg-white" loading="lazy"></iframe>
                        @endif
                    @endif

                    {{-- Tab 3: certificaat --}}
                    @if ($this->tab === 'certificaat' && ! $ranksOnly)
                        @if ($this->blind)
                            <div class="dgb-card dgb-empty"><p class="text-[0.95rem] font-bold text-espresso">Op het certificaat staat de naam van de bakker</p><p class="text-[0.8rem] text-gedempt">Zet links "Blind keuren" uit om het te bekijken.</p></div>
                        @elseif (! $this->hasCertificate())
                            <div class="dgb-card dgb-empty"><p class="text-[0.95rem] font-bold text-espresso">Nog geen certificaat</p></div>
                        @else
                            @php $certificateUrl = route('documenten.certificaten', ['ids' => $entry->getKey()]); @endphp
                            <div><a href="{{ $certificateUrl }}" target="_blank" rel="noopener" class="dgb-chip dgb-chip--goud">Printen of opslaan als pdf</a></div>
                            <iframe src="{{ $certificateUrl }}&amp;ingesloten=1" title="Certificaat" class="h-[62rem] w-full rounded-3xl border border-espresso/10 bg-white" loading="lazy"></iframe>
                        @endif
                    @endif

                    {{-- Tab 4: e-mail --}}
                    @if ($this->tab === 'mail' && ! $ranksOnly)
                        <div class="dgb-card flex flex-col items-start gap-3 p-6">
                            @if ($rapport === null && $this->conceptReady() && $this->mayViewReports())
                                <p class="text-[1.05rem] font-extrabold text-espresso">Definitief maken en mailen</p>
                                <p class="text-[0.88rem] text-gedempt">Het cijfer wordt vastgelegd en de bakker krijgt één mail met de link naar zijn rapport. Het rapport staat dan ook in zijn portaal. De ranglijst blijft geheim.</p>
                                <button type="button" class="dgb-chip dgb-chip--goud" wire:click="finalizeAndMail" wire:confirm="Definitief maken en het rapport naar de bakker mailen? Daarna kun je de cijfers niet meer aanpassen." wire:loading.attr="disabled">Definitief maken en mailen</button>
                            @elseif ($rapport === null)
                                <p class="text-[1.05rem] font-extrabold text-espresso">Nog niets om te mailen</p>
                                <p class="text-[0.88rem] text-gedempt">Vul eerst alle cijfers in bij Beoordelen.</p>
                            @elseif ($rapport->isPublished())
                                <span class="dgb-pill bg-status-succes-bg text-status-succes">Gemaild op {{ DutchTime::format($rapport->published_at, 'D MMMM, HH:mm') }}</span>
                                <p class="text-[0.88rem] text-espresso">De bakker heeft een mail met de link naar zijn rapport. Het staat in zijn portaal; daar kan hij het als pdf opslaan.</p>
                            @elseif (! $this->mayViewReports())
                                <p class="text-[1.05rem] font-extrabold text-espresso">Je mag het rapport niet mailen</p>
                                <p class="text-[0.88rem] text-gedempt">Dat kan met de rol Scorecontrole, Communicatie of Publicatie.</p>
                            @else
                                <p class="text-[1.05rem] font-extrabold text-espresso">Mail het rapport naar de bakker</p>
                                <p class="text-[0.88rem] text-gedempt">De bakker krijgt één mail met de link naar zijn rapport. Het rapport staat dan ook in zijn portaal. De ranglijst blijft geheim.</p>
                                <button type="button" class="dgb-chip dgb-chip--goud" wire:click="mailReport" wire:confirm="Het rapport nu naar de bakker mailen?" wire:loading.attr="disabled">Rapport mailen</button>
                            @endif
                        </div>

                        {{-- Wat er in de mail staat --}}
                        @if ($this->blind)
                            <div class="dgb-card dgb-empty"><p class="text-[0.95rem] font-bold text-espresso">In de mail staat de naam van de bakker</p><p class="text-[0.8rem] text-gedempt">Zet links "Blind keuren" uit om de mail te bekijken.</p></div>
                        @else
                            <p class="text-[0.95rem] font-extrabold text-espresso">Dit staat in de mail</p>
                            <iframe src="{{ route('documenten.rapport-mail', ['entry' => $entry->ulid, ...$product]) }}" title="De mail aan de bakker" class="h-[58rem] w-full rounded-3xl border border-espresso/10 bg-white" loading="lazy"></iframe>
                        @endif
                    @endif
                @endif
            </section>
        </div>
    </div>
</x-filament-panels::page>
