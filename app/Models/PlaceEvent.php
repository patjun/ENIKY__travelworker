<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dated event at a place, listed on the season page of its month.
 */
class PlaceEvent extends Model
{
    protected $fillable = [
        'date_start',
        'date_end',
        'title_de',
        'title_en',
    ];

    protected function casts(): array
    {
        return [
            'date_start' => 'date',
            'date_end' => 'date',
        ];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /**
     * Month the event belongs to in the data contract; it follows the start date.
     */
    public function month(): int
    {
        return $this->date_start->month;
    }
}
