<?php

namespace App\Models;

use App\Enums\TravelSeason;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Placement of a tour on one season page in one language, with its own position there (D84, D85).
 */
class PlaceTourSlot extends Model
{
    use HasFactory;

    protected $attributes = [
        'position' => 0,
    ];

    protected $fillable = [
        'season',
        'language',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'season' => TravelSeason::class,
            'position' => 'integer',
        ];
    }

    public function tour(): BelongsTo
    {
        return $this->belongsTo(PlaceTour::class, 'place_tour_id');
    }
}
