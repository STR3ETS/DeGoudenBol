<?php

namespace App\Domain\Participants\Actions;

use App\Domain\Edition\Enums\EditionStatus;
use App\Domain\Edition\Models\Province;
use App\Domain\Participants\Models\Entry;
use App\Domain\Platform\Services\AuditLogger;
use App\Domain\Ranking\Enums\BatchStatus;
use App\Domain\Ranking\Models\PublicationItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * De provincie van een inschrijving rechtzetten (dec 2026): bij de aanmelding kozen bakkers soms de provincie
 * van hun woon- of kantooradres, terwijl de kraam elders staat. Een bakker hoort bij de provincie waar zijn
 * kraam staat. Kan zolang de lijsten niet bevroren zijn en zijn uitslag nog niet is ingediend; een uitslag
 * die al klaarstaat, gaat mee.
 */
final class ChangeEntryProvince
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws InvalidArgumentException als de lijsten al vastliggen of de uitslag al is ingediend
     */
    public function __invoke(Entry $entry, Province $province, User $by): Entry
    {
        $entry->loadMissing(['edition', 'province']);

        if ($entry->province_id === $province->getKey()) {
            return $entry;
        }

        if (in_array($entry->edition->status, [EditionStatus::Frozen, EditionStatus::Published, EditionStatus::Archived], true)) {
            throw new InvalidArgumentException('De lijsten zijn al bevroren; de provincie kan niet meer worden gewijzigd.');
        }

        $items = PublicationItem::query()->where('entry_id', $entry->getKey())->with('batch')->get();

        if ($items->contains(fn (PublicationItem $item): bool => $item->batch->status !== BatchStatus::Draft)) {
            throw new InvalidArgumentException('De uitslag van deze bakker is al ingediend of gepubliceerd; de provincie kan niet meer worden gewijzigd.');
        }

        return DB::transaction(function () use ($entry, $province, $by, $items): Entry {
            $before = $entry->province?->name;

            $entry->forceFill(['province_id' => $province->getKey()])->save();

            foreach ($items as $item) {
                $item->forceFill(['province_id' => $province->getKey()])->save();
            }

            $this->audit->record('entry.province_changed', $entry, ['from' => $before, 'to' => $province->name, 'items' => $items->count()], $by);

            return $entry->setRelation('province', $province);
        });
    }
}
