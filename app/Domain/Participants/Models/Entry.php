<?php

namespace App\Domain\Participants\Models;

use App\Domain\Commerce\Models\Order;
use App\Domain\Commerce\Models\Package;
use App\Domain\Commerce\Models\VisibilitySpot;
use App\Domain\Edition\Models\Edition;
use App\Domain\Edition\Models\Province;
use App\Domain\Intake\Enums\PickupStatus;
use App\Domain\Intake\Models\PickupRequest;
use App\Domain\Marketing\Models\Recognition;
use App\Domain\Participants\Enums\DeliveryMethod;
use App\Domain\Participants\Enums\DiscountStatus;
use App\Domain\Participants\Enums\EntryRate;
use App\Domain\Participants\Enums\EntryStatus;
use App\Domain\Ranking\Models\ConfidentialReport;
use App\Domain\Ranking\Models\Finalist;
use App\Domain\Ranking\Models\JudgingDraft;
use App\Domain\Ranking\Models\PublicationItem;
use App\Domain\Testing\Enums\SampleRound;
use App\Models\User;
use App\Support\Models\DomainModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\Storage;

/**
 * Inschrijving van een bedrijf voor één editie. Eén per bedrijf per editie.
 * Het testnummer staat hier nooit; die koppeling leeft alleen in de kluis.
 *
 * @property EntryStatus $status
 */
#[Fillable([
    'edition_id',
    'company_id',
    'province_id',
    'package_id',
    'rate',
    'plain_addon',
    'pickup_prepaid',
    'video_addon',
    'partner_package',
    'pickup_preference',
    'discount_status',
    'discount_proof_url',
    'discount_proof_path',
    'discount_submitted_at',
    'discount_reviewed_at',
    'discount_reviewed_by',
    'discount_note',
    'terms_acceptance_id',
    'status',
    'public_name',
    'tagline',
    'allergens',
    'product_notes',
    'reservation_expires_at',
    'registered_at',
    'confirmed_at',
    'withdrawn_at',
    'delivery_slot_id',
    'delivery_method',
    'scheduled_at',
    'delivery_code',
    'linked_at',
    'published_at',
])]
class Entry extends DomainModel
{
    use HasFactory, HasUlids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'rate' => 'standard',
        'plain_addon' => false,
        'pickup_prepaid' => false,
        'video_addon' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EntryStatus::class,
            'rate' => EntryRate::class,
            'plain_addon' => 'boolean',
            'pickup_prepaid' => 'boolean',
            'video_addon' => 'boolean',
            'pickup_preference' => 'array',
            'discount_status' => DiscountStatus::class,
            'discount_submitted_at' => 'immutable_datetime',
            'discount_reviewed_at' => 'immutable_datetime',
            'delivery_method' => DeliveryMethod::class,
            'allergens' => 'array',
            'reservation_expires_at' => 'immutable_datetime',
            'registered_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'scheduled_at' => 'immutable_datetime',
            'planning_reminders' => 'integer',
            'planning_reminded_at' => 'immutable_datetime',
            'linked_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function deliverySlot(): BelongsTo
    {
        return $this->belongsTo(DeliverySlot::class);
    }

    public function termsAcceptance(): BelongsTo
    {
        return $this->belongsTo(TermsAcceptance::class);
    }

    public function order(): MorphOne
    {
        return $this->morphOne(Order::class, 'orderable')->latestOfMany();
    }

    public function publicationItems(): HasMany
    {
        return $this->hasMany(PublicationItem::class);
    }

    public function recognitions(): HasMany
    {
        return $this->hasMany(Recognition::class);
    }

    public function objections(): HasMany
    {
        return $this->hasMany(Objection::class);
    }

    /**
     * Het rapport van het hoofdproduct. De naturel heeft een eigen rapport: plainReport().
     */
    public function confidentialReport(): HasOne
    {
        return $this->hasOne(ConfidentialReport::class)->where('round', SampleRound::Provincial->value);
    }

    /**
     * Het rapport van de extra naturel-test, zodra die uitslag definitief is.
     */
    public function plainReport(): HasOne
    {
        return $this->hasOne(ConfidentialReport::class)->where('round', SampleRound::Plain->value);
    }

    public function reportFor(SampleRound $round): ?ConfidentialReport
    {
        return $round === SampleRound::Plain ? $this->plainReport : $this->confidentialReport;
    }

    /**
     * Wat op het scherm Keuring al is ingetypt maar nog niet definitief is.
     */
    public function judgingDraft(): HasOne
    {
        return $this->hasOne(JudgingDraft::class)->where('round', SampleRound::Provincial->value);
    }

    /**
     * Het concept van de extra naturel-test.
     */
    public function plainDraft(): HasOne
    {
        return $this->hasOne(JudgingDraft::class)->where('round', SampleRound::Plain->value);
    }

    public function draftFor(SampleRound $round): ?JudgingDraft
    {
        return $round === SampleRound::Plain ? $this->plainDraft : $this->judgingDraft;
    }

    public function finalist(): HasOne
    {
        return $this->hasOne(Finalist::class)->latestOfMany();
    }

    public function visibilitySpot(): HasOne
    {
        return $this->hasOne(VisibilitySpot::class);
    }

    public function pickupRequest(): HasOne
    {
        return $this->hasOne(PickupRequest::class);
    }

    public function discountReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_reviewed_by');
    }

    /**
     * Product en variant zoals op het rapport, uit de editie-instelling (bijvoorbeeld krenten_rozijnen).
     */
    public function productLabel(): string
    {
        $variant = $this->edition?->settings->productVariant;

        return match ($variant) {
            null, '' => 'Oliebol',
            'krenten_rozijnen' => 'Oliebol met krenten en rozijnen',
            'naturel' => 'Oliebol naturel',
            default => 'Oliebol ('.str_replace('_', ' ', $variant).')',
        };
    }

    /**
     * Het product van een ronde zoals het op rapport en in de mail staat.
     */
    public function productLabelFor(SampleRound $round): string
    {
        return $round === SampleRound::Plain ? 'Oliebol naturel' : $this->productLabel();
    }

    public function wantsDiscount(): bool
    {
        return $this->rate === EntryRate::Discount;
    }

    /**
     * Mag de deelnemer nu afrekenen? Niet zolang een kortingsaanvraag nog beslist moet worden.
     */
    public function canPay(): bool
    {
        if (! $this->isPendingPayment() || $this->isReservationExpired()) {
            return false;
        }

        return ! ($this->wantsDiscount() && $this->discount_status?->blocksPayment());
    }

    /**
     * Betaald, maar nog geen aanlevermoment en geen actieve ophaalservice: de bakker moet nog kiezen.
     */
    public function needsPlanning(): bool
    {
        return $this->status === EntryStatus::Registered
            && $this->delivery_slot_id === null
            && ! ($this->pickupRequest?->status?->isActive() ?? false);
    }

    /**
     * Zelfde regel als needsPlanning(), als query.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAwaitingPlanning(Builder $query): Builder
    {
        return $query->where('status', EntryStatus::Registered)
            ->whereNull('delivery_slot_id')
            ->whereDoesntHave('pickupRequest', fn (Builder $pickup) => $pickup->whereIn('status', array_values(array_map(
                fn (PickupStatus $status) => $status->value,
                array_filter(PickupStatus::cases(), fn (PickupStatus $status) => $status->isActive()),
            ))));
    }

    /**
     * Kan de deelnemer (opnieuw) bewijs voor de kortingsactie aanleveren?
     */
    public function canSubmitDiscountProof(): bool
    {
        return $this->isPendingPayment()
            && ! $this->isReservationExpired()
            && $this->wantsDiscount()
            && in_array($this->discount_status, [DiscountStatus::AwaitingProof, DiscountStatus::Submitted, DiscountStatus::Rejected], true);
    }

    public function discountProofUrl(): ?string
    {
        return $this->discount_proof_path ? Storage::disk('local')->temporaryUrl($this->discount_proof_path, now()->addMinutes(30)) : null;
    }

    /**
     * Laatst gepubliceerde uitslag (openbaar of vertrouwelijk). Verwacht `publicationItems.batch` geladen.
     */
    public function publishedItem(): ?PublicationItem
    {
        return $this->publicationItems
            ->filter(fn (PublicationItem $item) => $item->batch?->isPublished())
            ->sortByDesc(fn (PublicationItem $item) => [$item->batch->published_at?->timestamp ?? 0, $item->getKey()])
            ->first();
    }

    /**
     * Openbaar cijfer, of null zolang er niets openbaar is.
     */
    public function publicTotal(): ?float
    {
        $item = $this->publishedItem();

        return $item?->isPublic() && $this->status->isPubliclyVisible() ? $item->total() : null;
    }

    /**
     * Inschrijvingen die een plek bezetten: alles behalve geannuleerd/teruggetrokken,
     * en een onbetaalde reservering alleen zolang die niet is verlopen.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOccupyingPlace(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereIn('status', array_map(
                fn (EntryStatus $status) => $status->value,
                array_filter(EntryStatus::occupying(), fn (EntryStatus $status) => $status !== EntryStatus::PendingPayment),
            ))->orWhere(function (Builder $query): void {
                $query->where('status', EntryStatus::PendingPayment)
                    ->where('reservation_expires_at', '>', now());
            });
        });
    }

    /**
     * Bevestigde deelnemers: betaald en niet geannuleerd of teruggetrokken.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(
            fn (EntryStatus $status) => $status->value,
            array_filter(EntryStatus::occupying(), fn (EntryStatus $status) => $status !== EntryStatus::PendingPayment),
        ));
    }

    public function isPendingPayment(): bool
    {
        return $this->status === EntryStatus::PendingPayment;
    }

    public function isReservationExpired(): bool
    {
        return $this->isPendingPayment()
            && $this->reservation_expires_at !== null
            && $this->reservation_expires_at->isPast();
    }
}
