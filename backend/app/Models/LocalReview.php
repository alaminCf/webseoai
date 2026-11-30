<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalReview extends Model
{
    use HasFactory;

    protected $table = 'local_reviews';

    protected $fillable = [
        'organization_id',
        'website_id',
        'source',
        'reviewer_name',
        'rating',
        'review_text',
        'review_date',
        'sentiment',
        'topics',
        'ai_suggested_reply',
        'reply_status',
        'replied_at',
        'external_review_id',
    ];

    protected $casts = [
        'rating' => 'integer',
        'review_date' => 'date',
        'topics' => 'array',
        'replied_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
