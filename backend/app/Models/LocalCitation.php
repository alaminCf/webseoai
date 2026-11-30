<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalCitation extends Model
{
    use HasFactory;

    protected $table = 'local_citations';

    protected $fillable = [
        'organization_id',
        'website_id',
        'directory_name',
        'directory_url',
        'directory_tier',
        'country',
        'status',
        'listing_url',
        'found_name',
        'found_address',
        'found_phone',
        'nap_match_score',
        'mismatch_fields',
        'notes',
        'last_checked_at',
    ];

    protected $casts = [
        'nap_match_score' => 'integer',
        'mismatch_fields' => 'array',
        'last_checked_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
