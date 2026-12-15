<?php

namespace App\Models;

use App\Enums\TourEntry;
use App\Enums\TourProvider;
use App\Enums\TourStatus;
use App\Enums\TravelSeason;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A tour chosen for one season page of a place, with availability and content per language.
 */
class PlaceTour extends Model
{
    use HasFactory;

    protected $attributes = [
        'entry' => 'api',
        'position' => 0,
        'status_de' => 'unknown',
        'status_en' => 'unknown',
        'missed_checks_de' => 0,
        'missed_checks_en' => 0,
    ];

    protected $fillable = [
        'season',
        'provider',
        'product_code',
        'entry',
        'position',
        'status_de',
        'status_en',
        'content',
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
            'season' => TravelSeason::class,
            'provider' => TourProvider::class,
            'entry' => TourEntry::class,
            'position' => 'integer',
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
     * Whether the tour is among the tours shown on its season page in the given language.
     */
    public function isShown(string $language): bool
    {
        return $this->place
            ->shownTours($this->season, $language)
            ->contains('id', $this->id);
    }
}
