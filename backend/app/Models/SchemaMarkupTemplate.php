<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchemaMarkupTemplate extends Model
{
    protected $fillable = [
        'organization_id',
        'website_id',
        'target_url',
        'schema_type',
        'name',
        'form_payload',
        'json_ld',
        'validation_result',
    ];

    protected $casts = [
        'form_payload' => 'array',
        'validation_result' => 'array',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
