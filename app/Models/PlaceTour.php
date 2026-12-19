<?php

namespace App\Models;

use App\Enums\TourEntry;
use App\Enums\TourProvider;
use App\Enums\TourStatus;
use App\Enums\TravelSeason;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A tour of a place, once per provider and product (D84), with availability, content and description per language.
 * Its slots place it on season pages per language, each with its own position (D85).
 */
class PlaceTour extends Model
{
    use HasFactory;

    protected $attributes = [
        'entry' => 'api',
        'status_de' => 'unknown',
        'status_en' => 'unknown',
        'missed_checks_de' => 0,
        'missed_checks_en' => 0,
    ];

    protected $fillable = [
        'provider',
        'product_code',
        'entry',
        'status_de',
        'status_en',
        'content',
        'description_de',
        'description_en',
        'checked_at_de',
        'checked_at_en',
        'check_attempted_at_de',
        'check_attempted_at_en',
        'last_result_at_de',
        'last_result_at_en',
        'unavailable_since_de',
        'unavailable_since_en',
        'missed_checks_de',
        'missed_checks_en',
    ];

    protected function casts(): array
    {
        return [
            'provider' => TourProvider::class,
            'entry' => TourEntry::class,
            'status_de' => TourStatus::class,
            'status_en' => TourStatus::class,
            'content' => 'array',
            'checked_at_de' => 'datetime',
            'checked_at_en' => 'datetime',
            'check_attempted_at_de' => 'datetime',
            'check_attempted_at_en' => 'datetime',
            'last_result_at_de' => 'datetime',
            'last_result_at_en' => 'datetime',
            'unavailable_since_de' => 'datetime',
            'unavailable_since_en' => 'datetime',
            'missed_checks_de' => 'integer',
            'missed_checks_en' => 'integer',
        ];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(PlaceTourSlot::class);
    }

    /**
     * Puts the tour on the page in the language; a new slot goes to the end of that page, an existing one stays.
     */
    public function placeOn(TravelSeason $season, string $language): PlaceTourSlot
    {
        $slot = $this->slots()->firstOrCreate(
            ['season' => $season->value, 'language' => $language],
            ['position' => $this->nextPositionOn($season, $language)],
        );

        $this->unsetRelation('slots');

        return $slot;
    }

    /**
     * Takes the tour off the page in the language; the tour itself and its other slots stay.
     */
    public function removeFrom(TravelSeason $season, string $language): void
    {
        $this->slots()->where('season', $season->value)->where('language', $language)->delete();
        $this->unsetRelation('slots');
    }

    /**
     * Whether the tour is placed on the page in the language.
     */
    public function isOn(TravelSeason $season, string $language): bool
    {
        return $this->slotPosition($season, $language) !== null;
    }

    /**
     * Position on the page in the language, or null when the tour is not placed there.
     */
    public function slotPosition(TravelSeason $season, string $language): ?int
    {
        return $this->slots
            ->first(fn (PlaceTourSlot $slot): bool => $slot->season === $season && $slot->language === $language)
            ?->position;
    }

    /**
     * Pages the tour is placed on in the language, in page order.
     *
     * @return list<TravelSeason>
     */
    public function seasonsIn(string $language): array
    {
        return array_values(array_filter(
            TravelSeason::cases(),
            fn (TravelSeason $season): bool => $this->isOn($season, $language),
        ));
    }

    public function statusFor(string $language): TourStatus
    {
        return $this->{'status_'.$language};
    }

    public function unavailableSinceFor(string $language): ?Carbon
    {
        return $this->{'unavailable_since_'.$language};
    }

    /**
     * Content of the last successful check in the given language.
     *
     * @return array<string, mixed>
     */
    public function contentFor(string $language): array
    {
        return $this->content[$language] ?? [];
    }

    /**
     * Edited description of the language as sanitized HTML, or null.
     */
    public function descriptionFor(string $language): ?string
    {
        return $this->{'description_'.$language};
    }

    /**
     * Whether the tour is among the tours shown on the page in the language, as the tour renderer picks them.
     */
    public function isShown(TravelSeason $season, string $language): bool
    {
        return $this->place
            ->shownTours($season, $language)
            ->contains('id', $this->id);
    }

    private function nextPositionOn(TravelSeason $season, string $language): int
    {
        return (int) PlaceTourSlot::query()
            ->whereIn('place_tour_id', self::query()->select('id')->where('place_id', $this->place_id))
            ->where('season', $season->value)
            ->where('language', $language)
            ->max('position') + 1;
    }
}
