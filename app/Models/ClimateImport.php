<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One CDS request for a place: land (air, precipitation) or sea (water temperature) over a date range.
 */
class ClimateImport extends Model
{
    public const TARGET_LAND = 'land';

    public const TARGET_SEA = 'sea';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_DOWNLOADED = 'downloaded';

    public const STATUS_IMPORTED = 'imported';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'place_id',
        'batch_id',
        'triggered_by',
        'target',
        'dataset',
        'variables',
        'date_from',
        'date_to',
        'cds_job_id',
        'status',
        'file_path',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'variables' => 'array',
            'date_from' => 'date',
            'date_to' => 'date',
        ];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
