<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->json('alternative_names')->nullable()->after('name');
            $table->json('services')->nullable()->after('description');
            $table->json('service_areas')->nullable()->after('services');
            $table->json('social_links')->nullable()->after('service_areas');
            $table->boolean('has_physical_location')->default(true)->after('social_links');
            $table->char('country_code', 2)->default('IL')->after('has_physical_location');
            // NULL = onboarding finished; 1-5 = wizard step to resume.
            $table->unsignedTinyInteger('onboarding_step')->nullable()->after('status');
            // Listing chosen by the user in the discovery step (not proof of ownership).
            $table->string('identity_provider', 32)->nullable()->after('google_place_id');
            $table->string('identity_provider_id')->nullable()->after('identity_provider');
            $table->unsignedTinyInteger('identity_match_score')->nullable()->after('identity_provider_id');
            $table->timestamp('identity_confirmed_at')->nullable()->after('identity_match_score');
            $table->json('field_sources')->nullable()->comment('field => user|provider')->after('identity_confirmed_at');
            $table->string('ownership_status', 20)->default('unverified')->after('field_sources');
            $table->timestamp('ownership_verified_at')->nullable()->after('ownership_status');
        });

        Schema::create('business_discovery_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('provider_id');
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('website_url', 2048)->nullable();
            $table->string('category')->nullable();
            $table->decimal('rating', 2, 1)->nullable();
            $table->unsignedInteger('review_count')->nullable();
            $table->string('provenance', 16);
            $table->unsignedTinyInteger('confidence');
            $table->string('confidence_band', 16);
            $table->json('match_breakdown');
            $table->boolean('is_selected')->default(false);
            $table->timestamps();
            $table->unique(['business_id', 'provider', 'provider_id'], 'bdc_business_provider_unique');
            $table->index(['organization_id', 'created_at']);
        });

        Schema::table('competitors', function (Blueprint $table) {
            $table->string('status', 20)->default('active')->after('source')->comment('active|suggested|dismissed');
            $table->string('domain')->nullable()->after('website_url');
            $table->string('provider', 32)->nullable()->after('google_place_id');
            $table->string('provider_id')->nullable()->after('provider');
            $table->decimal('rating', 2, 1)->nullable()->after('provider_id');
            $table->unsignedInteger('review_count')->nullable()->after('rating');
            $table->unsignedTinyInteger('discovery_score')->nullable()->after('status');
            $table->json('discovery_reasons')->nullable()->after('discovery_score');
            $table->foreignId('discovered_in_scan_id')->nullable()->after('discovery_reasons')->constrained('scans')->nullOnDelete();
            $table->index(['business_id', 'status']);
        });

        Schema::table('scans', function (Blueprint $table) {
            $table->string('trigger', 16)->default('manual')->after('type');
            $table->unsignedTinyInteger('progress')->default(0)->after('status');
            $table->unsignedBigInteger('reserved_cost_micros')->default(0)->after('progress');
            $table->unsignedBigInteger('cost_micros')->default(0)->after('reserved_cost_micros');
            $table->boolean('quota_consumed')->default(false)->after('cost_micros');
            $table->json('score_breakdown')->nullable()->after('score');
            $table->string('score_model_version', 16)->nullable()->after('score_breakdown');
            $table->foreignId('previous_scan_id')->nullable()->after('business_id')->constrained('scans')->nullOnDelete();
            $table->index(['status', 'updated_at']);
        });

        Schema::create('scan_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->string('step', 32);
            $table->unsignedTinyInteger('position');
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->json('summary')->nullable();
            $table->string('reason', 64)->nullable()->comment('Machine-readable skip/failure reason');
            $table->string('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['scan_id', 'step']);
        });

        Schema::create('scan_keyword_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_keyword_id')->nullable()->constrained()->nullOnDelete();
            $table->string('keyword', 191);
            $table->string('locale', 5);
            $table->unsignedSmallInteger('position')->nullable()->comment('NULL = not found in checked results');
            $table->unsignedSmallInteger('checked_depth');
            $table->string('result_url', 2048)->nullable();
            $table->json('top_domains')->nullable();
            $table->string('provider', 32);
            $table->string('provenance', 16);
            $table->timestamp('checked_at');
            $table->timestamps();
            $table->index(['scan_id', 'keyword']);
        });

        Schema::create('website_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->string('url', 2048);
            $table->string('strategy', 10);
            $table->string('provider', 32);
            $table->string('provenance', 16);
            $table->unsignedTinyInteger('performance_score')->nullable();
            $table->unsignedTinyInteger('seo_score')->nullable();
            $table->unsignedTinyInteger('accessibility_score')->nullable();
            $table->unsignedTinyInteger('best_practices_score')->nullable();
            $table->json('metrics')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('business_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('score');
            $table->unsignedTinyInteger('coverage');
            $table->json('components');
            $table->boolean('simulated')->default(false);
            $table->string('model_version', 16);
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_scores');
        Schema::dropIfExists('website_audits');
        Schema::dropIfExists('scan_keyword_results');
        Schema::dropIfExists('scan_steps');

        Schema::table('scans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('previous_scan_id');
            $table->dropIndex(['status', 'updated_at']);
            $table->dropColumn(['trigger', 'progress', 'reserved_cost_micros', 'cost_micros', 'quota_consumed', 'score_breakdown', 'score_model_version']);
        });

        Schema::table('competitors', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discovered_in_scan_id');
            $table->dropIndex(['business_id', 'status']);
            $table->dropColumn(['status', 'domain', 'provider', 'provider_id', 'rating', 'review_count', 'discovery_score', 'discovery_reasons']);
        });

        Schema::dropIfExists('business_discovery_candidates');

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn([
                'alternative_names', 'services', 'service_areas', 'social_links', 'has_physical_location', 'country_code',
                'onboarding_step', 'identity_provider', 'identity_provider_id', 'identity_match_score', 'identity_confirmed_at',
                'field_sources', 'ownership_status', 'ownership_verified_at',
            ]);
        });
    }
};
