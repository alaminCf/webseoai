<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('local_business_profiles')) {
            Schema::create('local_business_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->unique()->constrained('websites')->cascadeOnDelete();
                $table->string('business_name', 255);
                $table->string('schema_type', 100)->default('LocalBusiness');
                $table->string('primary_category', 180)->nullable();
                $table->json('secondary_categories')->nullable();
                $table->string('street_address', 255)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('state_region', 120)->nullable();
                $table->string('postal_code', 40)->nullable();
                $table->string('country', 10)->default('US');
                $table->string('phone', 60)->nullable();
                $table->string('email', 180)->nullable();
                $table->string('website_url', 255)->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->json('service_areas')->nullable();
                $table->json('opening_hours')->nullable();
                $table->json('services_offered')->nullable();
                $table->string('price_range', 40)->nullable();
                $table->text('description')->nullable();
                $table->string('gbp_place_id', 255)->nullable();
                $table->text('gbp_maps_url')->nullable();
                $table->decimal('gbp_rating', 3, 2)->nullable();
                $table->unsignedInteger('gbp_review_count')->nullable();
                $table->boolean('gbp_verified')->default(false);
                $table->json('same_as_urls')->nullable();
                $table->decimal('local_health_score', 5, 2)->nullable();
                $table->json('audit_checklist')->nullable();
                $table->json('live_schema_audit')->nullable();
                $table->timestamp('last_audited_at')->nullable();
                $table->timestamp('last_gbp_sync_at')->nullable();
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
            });
        }

        if (!Schema::hasTable('local_competitors')) {
            Schema::create('local_competitors', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->string('business_name', 255);
                $table->string('domain', 255)->nullable();
                $table->text('website_url')->nullable();
                $table->string('primary_category', 180)->nullable();
                $table->json('secondary_categories')->nullable();
                $table->string('address', 255)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('phone', 60)->nullable();
                $table->string('gbp_place_id', 255)->nullable();
                $table->text('gbp_maps_url')->nullable();
                $table->decimal('rating', 3, 2)->nullable();
                $table->unsignedInteger('review_count')->nullable();
                $table->unsignedSmallInteger('local_pack_appearances')->default(0);
                $table->decimal('avg_map_position', 5, 2)->nullable();
                $table->boolean('has_local_schema')->nullable();
                $table->boolean('has_embedded_map')->nullable();
                $table->boolean('has_nap_on_site')->nullable();
                $table->unsignedSmallInteger('service_pages_count')->nullable();
                $table->unsignedSmallInteger('citation_count_estimate')->nullable();
                $table->json('strengths')->nullable();
                $table->json('weaknesses')->nullable();
                $table->string('data_source', 80)->default('serper_places');
                $table->timestamp('last_analyzed_at')->nullable();
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
                $table->index(['website_id', 'business_name']);
            });
        }

        if (!Schema::hasTable('local_seo_gaps')) {
            Schema::create('local_seo_gaps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->foreignId('local_competitor_id')->nullable()->constrained('local_competitors')->nullOnDelete();
                $table->string('gap_key', 120);
                $table->string('gap_category', 60); // map_pack_visibility, reviews, categories, citations_nap, local_schema, local_landing_pages, onpage_local_signals, gbp_optimization
                $table->string('severity', 30)->default('high'); // critical, high, medium, low
                $table->string('priority', 10)->default('P2'); // P1, P2, P3, P4
                $table->string('title', 255);
                $table->text('your_current_state');
                $table->text('competitor_benchmark');
                $table->json('evidence')->nullable();
                $table->text('how_to_solve');
                $table->json('step_by_step_plan')->nullable();
                $table->string('expected_impact', 255)->nullable();
                $table->string('effort', 30)->default('medium'); // low, medium, high
                $table->string('status', 30)->default('open'); // open, in_progress, resolved, dismissed
                $table->foreignId('saved_recommendation_id')->nullable()->constrained('ai_recommendations')->nullOnDelete();
                $table->foreignId('saved_brief_id')->nullable()->constrained('content_briefs')->nullOnDelete();
                $table->timestamp('detected_at')->nullable();
                $table->timestamps();

                $table->unique(['website_id', 'gap_key'], 'local_seo_gap_unique_key');
                $table->index(['organization_id', 'website_id']);
                $table->index(['website_id', 'status']);
                $table->index(['website_id', 'severity']);
            });
        }

        if (!Schema::hasTable('local_citations')) {
            Schema::create('local_citations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->string('directory_name', 150);
                $table->string('directory_url', 255)->nullable();
                $table->string('directory_tier', 40)->default('tier1'); // tier1, tier2, industry, local
                $table->string('country', 10)->default('US');
                $table->string('status', 30)->default('missing'); // listed, missing, mismatch, pending
                $table->text('listing_url')->nullable();
                $table->string('found_name', 255)->nullable();
                $table->string('found_address', 255)->nullable();
                $table->string('found_phone', 60)->nullable();
                $table->unsignedSmallInteger('nap_match_score')->nullable();
                $table->json('mismatch_fields')->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('last_checked_at')->nullable();
                $table->timestamps();

                $table->unique(['website_id', 'directory_name'], 'local_citation_unique_dir');
                $table->index(['organization_id', 'website_id']);
            });
        }

        if (!Schema::hasTable('local_geogrid_scans')) {
            Schema::create('local_geogrid_scans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->string('keyword', 255);
                $table->string('country', 10)->default('US');
                $table->string('language', 10)->default('en');
                $table->string('center_city', 120)->nullable();
                $table->json('grid_points');
                $table->decimal('solv_pct', 5, 2)->default(0);
                $table->decimal('avg_map_rank', 5, 2)->nullable();
                $table->unsignedSmallInteger('top3_count')->default(0);
                $table->unsignedSmallInteger('total_points')->default(0);
                $table->string('data_source', 80)->default('serper_places');
                $table->timestamp('scanned_at');
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
                $table->index(['website_id', 'scanned_at']);
            });
        }

        if (!Schema::hasTable('local_reviews')) {
            Schema::create('local_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->string('source', 40)->default('google'); // google, facebook, yelp, trustpilot, manual
                $table->string('reviewer_name', 180)->default('Customer');
                $table->unsignedTinyInteger('rating')->default(5);
                $table->text('review_text')->nullable();
                $table->date('review_date')->nullable();
                $table->string('sentiment', 30)->default('positive'); // positive, neutral, negative
                $table->json('topics')->nullable();
                $table->text('ai_suggested_reply')->nullable();
                $table->string('reply_status', 30)->default('pending'); // pending, drafted, replied
                $table->timestamp('replied_at')->nullable();
                $table->string('external_review_id', 180)->nullable();
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
                $table->index(['website_id', 'reply_status']);
            });
        }

        if (!Schema::hasTable('local_landing_pages')) {
            Schema::create('local_landing_pages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->string('service_name', 180);
                $table->string('target_area', 180);
                $table->string('target_keyword', 255);
                $table->string('suggested_slug', 255);
                $table->string('suggested_title', 255);
                $table->text('existing_page_url')->nullable();
                $table->string('coverage_status', 30)->default('missing'); // missing, weak, covered
                $table->string('priority', 10)->default('P2');
                $table->text('local_angle_notes')->nullable();
                $table->foreignId('saved_brief_id')->nullable()->constrained('content_briefs')->nullOnDelete();
                $table->timestamps();

                $table->unique(['website_id', 'suggested_slug'], 'local_lp_unique_slug');
                $table->index(['organization_id', 'website_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('local_landing_pages');
        Schema::dropIfExists('local_reviews');
        Schema::dropIfExists('local_geogrid_scans');
        Schema::dropIfExists('local_citations');
        Schema::dropIfExists('local_seo_gaps');
        Schema::dropIfExists('local_competitors');
        Schema::dropIfExists('local_business_profiles');
    }
};
