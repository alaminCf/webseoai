<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tech_cwv_audits')) {
            Schema::create('tech_cwv_audits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->text('url');
                $table->string('url_hash', 64);
                $table->string('strategy', 20)->default('mobile'); // mobile, desktop
                $table->string('data_source', 60)->default('pagespeed_insights_v5');
                $table->unsignedSmallInteger('performance_score')->nullable();
                $table->unsignedSmallInteger('seo_score')->nullable();
                $table->unsignedSmallInteger('accessibility_score')->nullable();
                $table->unsignedSmallInteger('best_practices_score')->nullable();
                $table->decimal('lcp_ms', 10, 2)->nullable();
                $table->decimal('inp_ms', 10, 2)->nullable();
                $table->decimal('cls_score', 6, 4)->nullable();
                $table->decimal('fcp_ms', 10, 2)->nullable();
                $table->decimal('ttfb_ms', 10, 2)->nullable();
                $table->decimal('speed_index_ms', 10, 2)->nullable();
                $table->decimal('tbt_ms', 10, 2)->nullable();
                $table->string('cwv_status', 30)->default('unavailable'); // good, needs_improvement, poor, unavailable
                $table->json('crux_field_data')->nullable();
                $table->json('opportunities')->nullable();
                $table->json('diagnostics')->nullable();
                $table->foreignId('saved_recommendation_id')->nullable()->constrained('ai_recommendations')->nullOnDelete();
                $table->timestamp('audited_at');
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
                $table->index(['website_id', 'strategy', 'audited_at']);
            });
        }

        if (!Schema::hasTable('onpage_seo_audits')) {
            Schema::create('onpage_seo_audits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->text('url');
                $table->string('target_keyword', 255);
                $table->string('country', 10)->default('US');
                $table->string('language', 10)->default('en');
                $table->decimal('onpage_score', 5, 2)->default(0);
                $table->string('grade', 10)->default('C');
                $table->text('current_title')->nullable();
                $table->text('current_meta_description')->nullable();
                $table->text('current_h1')->nullable();
                $table->unsignedInteger('word_count')->default(0);
                $table->unsignedInteger('keyword_count')->default(0);
                $table->decimal('keyword_density_pct', 5, 2)->default(0);
                $table->decimal('readability_score', 5, 2)->nullable();
                $table->unsignedSmallInteger('internal_links_count')->default(0);
                $table->unsignedSmallInteger('external_links_count')->default(0);
                $table->unsignedSmallInteger('images_count')->default(0);
                $table->unsignedSmallInteger('images_missing_alt')->default(0);
                $table->json('serp_benchmark')->nullable();
                $table->json('checklist')->nullable();
                $table->json('missing_semantic_terms')->nullable();
                $table->json('recommended_rewrites')->nullable();
                $table->string('data_source', 60)->default('live_html');
                $table->foreignId('saved_recommendation_id')->nullable()->constrained('ai_recommendations')->nullOnDelete();
                $table->foreignId('saved_brief_id')->nullable()->constrained('content_briefs')->nullOnDelete();
                $table->timestamp('analyzed_at');
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
                $table->index(['website_id', 'analyzed_at']);
            });
        }

        if (!Schema::hasTable('internal_link_suggestions')) {
            Schema::create('internal_link_suggestions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->text('source_url');
                $table->string('source_title', 255)->nullable();
                $table->text('target_url');
                $table->string('target_title', 255)->nullable();
                $table->string('pair_hash', 64);
                $table->unsignedSmallInteger('target_in_degree')->default(0);
                $table->string('suggested_anchor', 255);
                $table->decimal('relevance_score', 5, 2)->default(0);
                $table->string('priority', 10)->default('P2');
                $table->text('reason');
                $table->text('insertion_guidance')->nullable();
                $table->string('status', 30)->default('open'); // open, applied, dismissed
                $table->foreignId('saved_recommendation_id')->nullable()->constrained('ai_recommendations')->nullOnDelete();
                $table->timestamps();

                $table->unique(['website_id', 'pair_hash'], 'internal_link_unique_pair');
                $table->index(['organization_id', 'website_id']);
                $table->index(['website_id', 'status']);
            });
        }

        if (!Schema::hasTable('schema_markup_templates')) {
            Schema::create('schema_markup_templates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->text('target_url')->nullable();
                $table->string('schema_type', 60);
                $table->string('name', 180);
                $table->json('form_payload');
                $table->text('json_ld');
                $table->json('validation_result')->nullable();
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('schema_markup_templates');
        Schema::dropIfExists('internal_link_suggestions');
        Schema::dropIfExists('onpage_seo_audits');
        Schema::dropIfExists('tech_cwv_audits');
    }
};
