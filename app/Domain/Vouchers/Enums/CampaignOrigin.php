<?php

namespace App\Domain\Vouchers\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Waarom een ondernemer een cadeaubonnenactie heeft. Bij de bevriezing krijgt iedere Top 10-ondernemer
 * er vanzelf een; daarnaast kan de organisatie een actie starten voor een deelnemer die zelf mee wil
 * doen (verzoek Gill 1 dec 2026). Die tweede soort zegt niets over de uitslag.
 */
enum CampaignOrigin: string implements HasLabel
{
    case TopTen = 'top10';
    case OptIn = 'opt_in';

    public function getLabel(): string
    {
        return match ($this) {
            self::TopTen => 'Top 10',
            self::OptIn => 'Eigen aanmelding',
        };
    }
}
