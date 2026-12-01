<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentArticle extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_READY_FOR_PUBLISH = 'ready_for_publish';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'organization_id',
        'website_id',
        'content_brief_id',
        'created_by',
        'title',
        'slug',
        'target_keyword',
        'meta_description',
        'canonical_url',
        'content_body',
        'word_count',
        'search_intent',
        'category',
        'tags',
        'banner_config',
        'banner_image_data',
        'quality_score',
        'seo_score',
        'naturalness_score',
        'quality_notes',
        'seo_audit_breakdown',
        'json_ld_schema',
        'status',
        'version',
        'reviewed_at',
        'reviewed_by',
        'scheduled_for',
        'published_at',
        'published_url',
        'published_channel',
        'remote_post_id',
        'publish_logs',
    ];

    protected $casts = [
        'tags' => 'array',
        'banner_config' => 'array',
        'quality_notes' => 'array',
        'seo_audit_breakdown' => 'array',
        'publish_logs' => 'array',
        'quality_score' => 'integer',
        'seo_score' => 'integer',
        'naturalness_score' => 'integer',
        'word_count' => 'integer',
        'version' => 'integer',
        'reviewed_at' => 'datetime',
        'scheduled_for' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function brief(): BelongsTo
    {
        return $this->belongsTo(ContentBrief::class, 'content_brief_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ContentRevision::class)->orderBy('version', 'desc');
    }

    /**
     * Create a historical snapshot in revisions table.
     */
    public function recordRevision(?int $userId = null, ?string $changeSummary = null): ContentRevision
    {
        return ContentRevision::create([
            'content_article_id' => $this->id,
            'user_id' => $userId,
            'version' => $this->version,
            'title' => $this->title,
            'content_body' => $this->content_body,
            'change_summary' => $changeSummary ?? "Revision v{$this->version}",
        ]);
    }
}
