<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('speed_test_runs')) {
            Schema::create('speed_test_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->text('url');
                $table->string('domain', 255);
                $table->string('platform_detected', 40)->default('custom'); // wordpress, shopify, nextjs, custom
                $table->foreignId('mobile_audit_id')->nullable()->constrained('tech_cwv_audits')->nullOnDelete();
                $table->foreignId('desktop_audit_id')->nullable()->constrained('tech_cwv_audits')->nullOnDelete();
                $table->unsignedSmallInteger('mobile_score')->nullable();
                $table->unsignedSmallInteger('desktop_score')->nullable();
                $table->string('overall_speed_grade', 10)->default('N/A');
                $table->string('cwv_mobile_status', 30)->default('unavailable');
                $table->string('cwv_desktop_status', 30)->default('unavailable');
                $table->json('resource_breakdown')->nullable();
                $table->json('offending_assets')->nullable();
                $table->json('optimization_kit')->nullable();
                $table->unsignedSmallInteger('issues_count')->default(0);
                $table->unsignedInteger('potential_savings_ms')->default(0);
                $table->unsignedInteger('potential_savings_kb')->default(0);
                $table->timestamp('tested_at');
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
                $table->index(['website_id', 'tested_at']);
            });
        }

        if (!Schema::hasTable('speed_optimization_tasks')) {
            Schema::create('speed_optimization_tasks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->foreignId('speed_test_run_id')->constrained('speed_test_runs')->cascadeOnDelete();
                $table->string('issue_key', 120);
                $table->string('category', 50)->default('lcp'); // lcp, cls, inp_js, images, caching_ttfb, css_fonts, third_party
                $table->string('device', 20)->default('both'); // both, mobile, desktop
                $table->string('severity', 20)->default('high'); // critical, high, medium, low
                $table->string('priority', 10)->default('P2'); // P1, P2, P3
                $table->string('title', 255);
                $table->text('summary');
                $table->unsignedInteger('savings_ms')->default(0);
                $table->unsignedInteger('savings_kb')->default(0);
                $table->json('affected_resources')->nullable();
                $table->json('fix_steps')->nullable();
                $table->text('fix_code_snippet')->nullable();
                $table->string('fix_code_language', 30)->nullable();
                $table->string('status', 30)->default('open'); // open, applied, verified, dismissed
                $table->foreignId('saved_recommendation_id')->nullable()->constrained('ai_recommendations')->nullOnDelete();
                $table->timestamps();

                $table->index(['organization_id', 'website_id']);
                $table->index(['speed_test_run_id', 'severity']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('speed_optimization_tasks');
        Schema::dropIfExists('speed_test_runs');
    }
};
