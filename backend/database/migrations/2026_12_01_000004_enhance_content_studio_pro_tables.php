<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('content_briefs')) {
            Schema::table('content_briefs', function (Blueprint $table) {
                if (!Schema::hasColumn('content_briefs', 'source_type')) {
                    $table->string('source_type', 50)->nullable()->after('content_type');
                }
                if (!Schema::hasColumn('content_briefs', 'source_metadata')) {
                    $table->json('source_metadata')->nullable()->after('source_type');
                }
                if (!Schema::hasColumn('content_briefs', 'serp_benchmark')) {
                    $table->json('serp_benchmark')->nullable()->after('faq_items');
                }
                if (!Schema::hasColumn('content_briefs', 'semantic_terms')) {
                    $table->json('semantic_terms')->nullable()->after('serp_benchmark');
                }
            });
        }

        if (Schema::hasTable('content_articles')) {
            Schema::table('content_articles', function (Blueprint $table) {
                if (!Schema::hasColumn('content_articles', 'target_keyword')) {
                    $table->string('target_keyword', 255)->nullable()->after('slug');
                }
                if (!Schema::hasColumn('content_articles', 'category')) {
                    $table->string('category', 120)->nullable()->after('search_intent');
                }
                if (!Schema::hasColumn('content_articles', 'tags')) {
                    $table->json('tags')->nullable()->after('category');
                }
                if (!Schema::hasColumn('content_articles', 'banner_config')) {
                    $table->json('banner_config')->nullable()->after('tags');
                }
                if (!Schema::hasColumn('content_articles', 'banner_image_data')) {
                    $table->longText('banner_image_data')->nullable()->after('banner_config');
                }
                if (!Schema::hasColumn('content_articles', 'seo_score')) {
                    $table->unsignedSmallInteger('seo_score')->nullable()->after('quality_score');
                }
                if (!Schema::hasColumn('content_articles', 'naturalness_score')) {
                    $table->unsignedSmallInteger('naturalness_score')->nullable()->after('seo_score');
                }
                if (!Schema::hasColumn('content_articles', 'seo_audit_breakdown')) {
                    $table->json('seo_audit_breakdown')->nullable()->after('quality_notes');
                }
                if (!Schema::hasColumn('content_articles', 'json_ld_schema')) {
                    $table->longText('json_ld_schema')->nullable()->after('seo_audit_breakdown');
                }
                if (!Schema::hasColumn('content_articles', 'scheduled_for')) {
                    $table->timestamp('scheduled_for')->nullable()->after('reviewed_by');
                }
                if (!Schema::hasColumn('content_articles', 'published_at')) {
                    $table->timestamp('published_at')->nullable()->after('scheduled_for');
                }
                if (!Schema::hasColumn('content_articles', 'published_url')) {
                    $table->text('published_url')->nullable()->after('published_at');
                }
                if (!Schema::hasColumn('content_articles', 'published_channel')) {
                    $table->string('published_channel', 50)->nullable()->after('published_url');
                }
                if (!Schema::hasColumn('content_articles', 'remote_post_id')) {
                    $table->string('remote_post_id', 120)->nullable()->after('published_channel');
                }
                if (!Schema::hasColumn('content_articles', 'publish_logs')) {
                    $table->json('publish_logs')->nullable()->after('remote_post_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('content_articles')) {
            Schema::table('content_articles', function (Blueprint $table) {
                $cols = [
                    'target_keyword', 'category', 'tags', 'banner_config', 'banner_image_data',
                    'seo_score', 'naturalness_score', 'seo_audit_breakdown', 'json_ld_schema',
                    'scheduled_for', 'published_at', 'published_url', 'published_channel',
                    'remote_post_id', 'publish_logs',
                ];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('content_articles', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('content_briefs')) {
            Schema::table('content_briefs', function (Blueprint $table) {
                $cols = ['source_type', 'source_metadata', 'serp_benchmark', 'semantic_terms'];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('content_briefs', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
