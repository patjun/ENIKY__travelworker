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

    public const STATUS_DOWNLOADING = 'downloading';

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

    /**
     * Moves the import to the next status only if it is still in the expected one, so a job running twice does nothing.
     */
    public function transition(string $from, string $to, array $attributes = []): bool
    {
        $updated = static::query()->whereKey($this->id)->where('status', $from)->update(['status' => $to, ...$attributes, 'updated_at' => now()]);

        if ($updated === 1) {
            $this->refresh();
        }

        return $updated === 1;
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
