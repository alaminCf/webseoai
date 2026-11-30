<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('speed_optimization_executions')) {
            Schema::create('speed_optimization_executions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->foreignId('speed_test_run_id')->nullable()->constrained('speed_test_runs')->nullOnDelete();
                $table->foreignId('executed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('channel', 50); // wordpress_rest, shopify_theme, cloudflare_cdn, custom_webhook, hosted_speed_script
                $table->string('status', 30)->default('applied'); // applied, partial, failed, rolled_back
                $table->json('options_applied')->nullable();
                $table->json('changes_summary')->nullable();
                $table->json('before_snapshot')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('rolled_back_at')->nullable();
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
                $table->index(['website_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('speed_boost_configs')) {
            Schema::create('speed_boost_configs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->unique()->constrained('websites')->cascadeOnDelete();
                $table->string('public_token', 64)->unique();
                $table->boolean('enabled')->default(false);
                $table->text('lcp_preload_url')->nullable();
                $table->json('preconnect_origins')->nullable();
                $table->boolean('lazy_load_images')->default(true);
                $table->boolean('lazy_load_iframes')->default(true);
                $table->boolean('async_decode_images')->default(true);
                $table->boolean('defer_third_party_widgets')->default(false);
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('speed_boost_configs');
        Schema::dropIfExists('speed_optimization_executions');
    }
};
