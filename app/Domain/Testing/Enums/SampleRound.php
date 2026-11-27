<?php

namespace App\Domain\Testing\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Ronde waarin een monster getest wordt. Bepaalt het nummerformaat.
 *
 * "Plain" is de extra test van de naturel oliebol (verzoek Gill 27 nov 2026): een tweede monster van
 * dezelfde bakker met een eigen testnummer en een eigen rapport. Het telt niet mee voor de ranglijst.
 */
enum SampleRound: string implements HasLabel
{
    case Provincial = 'provincial';
    case Final = 'final';
    case TieBreak = 'tie_break';
    case Plain = 'plain';

    public function getLabel(): string
    {
        return match ($this) {
            self::Provincial => 'Provinciale ronde',
            self::Final => 'Landelijke finale',
            self::TieBreak => 'Beslisronde',
            self::Plain => 'Naturel (extra test)',
        };
    }

    /**
     * 0001 voor de provinciale ronde, F01 voor de finale, B01 voor een beslisronde, N001 voor de naturel.
     */
    public function formatNumber(int $sequence): string
    {
        return match ($this) {
            self::Provincial => sprintf('%04d', $sequence),
            self::Final => sprintf('F%02d', $sequence),
            self::TieBreak => sprintf('B%02d', $sequence),
            self::Plain => sprintf('N%03d', $sequence),
        };
    }
}
