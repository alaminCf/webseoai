<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalGeogridScan extends Model
{
    use HasFactory;

    protected $table = 'local_geogrid_scans';

    protected $fillable = [
        'organization_id',
        'website_id',
        'keyword',
        'country',
        'language',
        'center_city',
        'grid_points',
        'solv_pct',
        'avg_map_rank',
        'top3_count',
        'total_points',
        'data_source',
        'scanned_at',
    ];

    protected $casts = [
        'grid_points' => 'array',
        'solv_pct' => 'float',
        'avg_map_rank' => 'float',
        'top3_count' => 'integer',
        'total_points' => 'integer',
        'scanned_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
