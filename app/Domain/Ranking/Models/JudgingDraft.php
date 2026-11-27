<?php

namespace App\Domain\Ranking\Models;

use App\Domain\Participants\Models\Entry;
use App\Domain\Testing\Enums\SampleRound;
use App\Support\Models\DomainModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Concept van de keuring op het scherm Keuring (verzoek Gill en Raphael 27 nov 2026): alles wat de
 * organisatie voor een bakker heeft ingetypt en nog kan aanpassen of wissen. Pas bij "definitief maken"
 * worden er scorekaarten van; die zijn daarna onveranderlijk en het concept verdwijnt.
 *
 * Het concept hangt aan de inschrijving en kent geen testnummer: de koppeling tussen bakker en
 * monster blijft uitsluitend in de kluis. De kaarten staan per jurycode (P01). Per ronde één concept:
 * het hoofdproduct ("provincial") en, voor wie hem kocht, de naturel ("plain").
 *
 * @property SampleRound $round
 * @property array<string, array{scores?: array<string, string>, remarks?: array<string, string>, strengths?: string, opportunities?: string}> $cards
 */
#[Fillable(['entry_id', 'round', 'cards', 'tested_on', 'updated_by'])]
class JudgingDraft extends DomainModel
{
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'round' => 'provincial',
    ];

    public const int REMARK_LENGTH = 70;

    public const int NOTE_LENGTH = 260;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cards' => 'array',
            'round' => SampleRound::class,
            'tested_on' => 'immutable_date',
            'updated_by' => 'integer',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /**
     * Maakt van wat het scherm aanlevert iets dat bewaard mag worden: alleen ingevulde velden, op lengte.
     *
     * @param  array<int|string, mixed>  $cards
     * @return array<string, array{scores?: array<string, string>, remarks?: array<string, string>, strengths?: string, opportunities?: string}>
     */
    public static function clean(array $cards): array
    {
        $clean = [];

        foreach ($cards as $code => $card) {
            if (! is_array($card)) {
                continue;
            }

            $row = array_filter([
                'scores' => self::strings($card['scores'] ?? [], 6),
                'remarks' => self::strings($card['remarks'] ?? [], self::REMARK_LENGTH),
                'strengths' => self::text($card['strengths'] ?? null, self::NOTE_LENGTH),
                'opportunities' => self::text($card['opportunities'] ?? null, self::NOTE_LENGTH),
            ], fn (mixed $value): bool => $value !== [] && $value !== '');

            if ($row !== []) {
                $clean[(string) $code] = $row;
            }
        }

        return $clean;
    }

    /**
     * Het hoogste aantal ingevulde scores op één kaart; voor "5/8" in de lijst.
     *
     * @param  list<array{code: string, max: int}>  $criteria
     */
    public function filled(array $criteria): int
    {
        return (int) collect($this->cards)->map(fn (array $card): int => count(self::validScores($card, $criteria)))->max();
    }

    /**
     * Volledig: er is minstens één kaart begonnen en op iedere begonnen kaart staan alle scores.
     *
     * @param  list<array{code: string, max: int}>  $criteria
     */
    public function isComplete(array $criteria): bool
    {
        if ($this->cards === [] || $criteria === []) {
            return false;
        }

        foreach ($this->cards as $card) {
            if (count(self::validScores($card, $criteria)) !== count($criteria)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Het gemiddelde per onderdeel over de kaarten, zoals de uitslag straks ook rekent.
     *
     * @param  list<array{code: string, max: int}>  $criteria
     * @return array<string, float>|null Geen gemiddelden zolang het concept niet volledig is.
     */
    public function averages(array $criteria): ?array
    {
        if (! $this->isComplete($criteria)) {
            return null;
        }

        $cards = collect($this->cards)->map(fn (array $card): array => self::validScores($card, $criteria));
        $averages = [];

        foreach ($criteria as $criterion) {
            $averages[$criterion['code']] = round($cards->avg(fn (array $scores): int => $scores[$criterion['code']]), 4);
        }

        return $averages;
    }

    /**
     * Het rapportcijfer dat dit concept zou opleveren.
     *
     * @param  list<array{code: string, max: int}>  $criteria
     */
    public function grade(array $criteria, int $decimals = 1): ?float
    {
        $averages = $this->averages($criteria);

        if ($averages === null) {
            return null;
        }

        $factor = 10 ** $decimals;

        return floor(array_sum($averages) / 10 * $factor + 0.5 + 1e-9) / $factor;
    }

    /**
     * De opmerking per onderdeel; bij meer kaarten achter elkaar.
     *
     * @param  array<string, array<string, mixed>>  $cards
     * @return array<string, string>
     */
    public static function remarksFrom(array $cards): array
    {
        $remarks = [];

        foreach (self::clean($cards) as $card) {
            foreach ($card['remarks'] ?? [] as $code => $remark) {
                $remarks[$code] = isset($remarks[$code]) ? $remarks[$code].' · '.$remark : $remark;
            }
        }

        return $remarks;
    }

    /**
     * De toelichting van alle kaarten onder elkaar, zoals het rapport hem na definitief maken ook krijgt.
     */
    public function notes(string $field): ?string
    {
        $lines = collect($this->cards)->pluck($field)->filter(fn (mixed $note): bool => filled($note))->map(fn (string $note): string => '- '.trim($note))->unique()->values();

        return $lines->isEmpty() ? null : $lines->implode("\n");
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  list<array{code: string, max: int}>  $criteria
     * @return array<string, int> Alleen hele getallen binnen het bereik van het onderdeel.
     */
    private static function validScores(array $card, array $criteria): array
    {
        $valid = [];

        foreach ($criteria as $criterion) {
            $value = $card['scores'][$criterion['code']] ?? null;

            if (is_numeric($value) && (int) $value == $value && (int) $value >= 0 && (int) $value <= $criterion['max']) {
                $valid[$criterion['code']] = (int) $value;
            }
        }

        return $valid;
    }

    /**
     * @return array<string, string>
     */
    private static function strings(mixed $values, int $length): array
    {
        $clean = [];

        foreach (is_array($values) ? $values : [] as $key => $value) {
            $text = self::text($value, $length);

            if ($text !== '') {
                $clean[(string) $key] = $text;
            }
        }

        return $clean;
    }

    private static function text(mixed $value, int $length): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $length) : '';
    }
}
