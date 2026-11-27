<?php

namespace Database\Factories;

use App\Domain\Participants\Models\Entry;
use App\Domain\Ranking\Models\JudgingDraft;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JudgingDraft>
 */
class JudgingDraftFactory extends Factory
{
    protected $model = JudgingDraft::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entry_id' => Entry::factory(),
            'cards' => [],
            'tested_on' => null,
        ];
    }

    /**
     * Eén kaart van een jurylid, met de opgegeven scores per onderdeel.
     *
     * @param  array<string, int>  $scores
     */
    public function withCard(string $panelistCode, array $scores): static
    {
        return $this->state(fn (array $attributes): array => [
            'cards' => [...$attributes['cards'], $panelistCode => ['scores' => array_map('strval', $scores)]],
        ]);
    }
}
