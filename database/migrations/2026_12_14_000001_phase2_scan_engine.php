<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 scan engine: search evidence, native website audits, PageSpeed, competitor snapshots,
 * normalized evidence and findings, versioned scores, provider request ledger and API budgets.
 * Additive only. All timestamps are stored in UTC (config/app.php timezone).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            // Extra domains the business owns (old domain, landing pages) used for search matching.
            $table->json('domain_aliases')->nullable()->after('website_url');
            $table->string('scan_frequency', 16)->nullable()->comment('NULL|weekly|monthly')->after('last_scanned_at');
            $table->timestamp('next_scan_at')->nullable()->after('scan_frequency');
            $table->boolean('is_demo')->default(false)->after('next_scan_at');
            $table->index(['next_scan_at']);
        });

        Schema::table('business_keywords', function (Blueprint $table) {
            $table->string('intent', 20)->default('local')->after('locale');
            $table->string('location')->nullable()->after('intent');
            $table->string('device', 8)->default('mobile')->after('location');
            $table->unsignedTinyInteger('priority')->default(2)->comment('1 high, 2 normal, 3 low')->after('device');
            $table->string('source', 16)->default('user')->comment('user|suggested|import')->after('priority');
            $table->timestamp('last_scanned_at')->nullable()->after('is_active');
        });

        Schema::table('competitors', function (Blueprint $table) {
            $table->string('category')->nullable()->after('name');
            $table->boolean('monitoring_enabled')->default(true)->after('is_active');
            $table->timestamp('confirmed_at')->nullable()->after('monitoring_enabled');
            $table->timestamp('rejected_at')->nullable()->after('confirmed_at');
        });

        Schema::table('scans', function (Blueprint $table) {
            $table->string('current_step', 32)->nullable()->after('progress');
            $table->json('scope')->nullable()->comment('Resolved scan profile and plan limits')->after('input');
            $table->unsignedTinyInteger('coverage')->nullable()->after('score');
            $table->string('batch_id', 36)->nullable()->after('active_lock');
        });

        Schema::table('scan_steps', function (Blueprint $table) {
            $table->boolean('is_optional')->default(true)->after('position');
            $table->unsignedInteger('duration_ms')->nullable()->after('finished_at');
        });

        Schema::create('search_queries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_keyword_id')->nullable()->constrained()->nullOnDelete();
            $table->string('keyword', 191);
            $table->string('intent', 20);
            $table->char('country_code', 2);
            $table->string('location')->nullable();
            $table->string('language', 5);
            $table->string('device', 8);
            $table->string('engine', 16)->default('google');
            $table->unsignedSmallInteger('max_results');
            $table->string('provider', 32);
            $table->string('status', 16)->comment('completed|failed|skipped');
            $table->unsignedSmallInteger('organic_position')->nullable()->comment('NULL = not found in checked results');
            $table->unsignedSmallInteger('local_pack_position')->nullable();
            $table->unsignedSmallInteger('paid_position')->nullable();
            $table->unsignedSmallInteger('organic_count')->default(0);
            $table->unsignedSmallInteger('paid_count')->default(0);
            $table->unsignedSmallInteger('local_pack_count')->default(0);
            $table->string('provenance', 16);
            $table->string('error', 64)->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->timestamps();
            $table->unique(['scan_id', 'keyword', 'language', 'device'], 'search_queries_scan_unique');
            $table->index(['business_id', 'keyword', 'collected_at']);
        });

        Schema::create('search_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('search_query_id')->constrained()->cascadeOnDelete();
            $table->string('result_type', 16)->comment('organic|paid|local_pack');
            $table->unsignedSmallInteger('position')->comment('Position within its own result type');
            $table->string('title', 512)->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('domain')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_business')->default(false);
            $table->foreignId('competitor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('matched_by', 16)->nullable()->comment('domain|alias|name');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['search_query_id', 'result_type', 'position']);
            $table->index(['domain']);
        });

        Schema::create('website_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competitor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('url', 2048);
            $table->string('final_url', 2048)->nullable();
            $table->string('status', 16)->comment('completed|partial|failed|blocked');
            $table->unsignedSmallInteger('page_limit');
            $table->unsignedSmallInteger('pages_crawled')->default(0);
            $table->string('robots_status', 16)->nullable()->comment('found|missing|error|disallowed');
            $table->string('sitemap_status', 16)->nullable()->comment('found|missing|error');
            $table->boolean('https')->nullable();
            $table->boolean('ssl_valid')->nullable();
            $table->boolean('http_redirects_to_https')->nullable();
            $table->unsignedTinyInteger('technical_score')->nullable();
            $table->unsignedTinyInteger('onpage_score')->nullable();
            $table->unsignedTinyInteger('conversion_score')->nullable();
            $table->unsignedSmallInteger('checks_passed')->default(0);
            $table->unsignedSmallInteger('checks_total')->default(0);
            $table->json('summary')->nullable();
            $table->string('provenance', 16);
            $table->string('error', 64)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
            $table->index(['scan_id', 'competitor_id']);
        });

        Schema::create('website_audit_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_audit_id')->constrained()->cascadeOnDelete();
            $table->string('url', 2048);
            $table->string('final_url', 2048)->nullable();
            $table->unsignedTinyInteger('depth')->default(0);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('content_type', 100)->nullable();
            $table->unsignedInteger('response_ms')->nullable();
            $table->unsignedInteger('bytes')->nullable();
            $table->string('title', 512)->nullable();
            $table->string('meta_description', 1024)->nullable();
            $table->unsignedSmallInteger('h1_count')->nullable();
            $table->string('canonical_url', 2048)->nullable();
            $table->boolean('is_indexable')->nullable();
            $table->string('lang', 16)->nullable();
            $table->boolean('has_viewport')->nullable();
            $table->unsignedSmallInteger('images')->nullable();
            $table->unsignedSmallInteger('images_missing_alt')->nullable();
            $table->unsignedSmallInteger('internal_links')->nullable();
            $table->json('data')->nullable()->comment('Headings, Open Graph, structured data types, contact signals');
            $table->string('error', 64)->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();
            $table->index(['website_audit_id', 'depth']);
        });

        Schema::create('website_audit_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_audit_id')->constrained()->cascadeOnDelete();
            $table->string('check_key', 64);
            $table->string('category', 16)->comment('technical|onpage|conversion');
            $table->string('status', 16)->comment('pass|warn|fail|not_applicable|not_collected');
            $table->string('severity', 16);
            $table->json('details')->nullable();
            $table->timestamps();
            $table->unique(['website_audit_id', 'check_key']);
        });

        Schema::create('performance_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competitor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('url', 2048);
            $table->string('strategy', 10);
            $table->string('provider', 32);
            $table->string('provenance', 16);
            $table->string('status', 16)->comment('completed|failed|skipped');
            // Lab data (Lighthouse run by the provider). 0-100; NULL when not returned.
            $table->unsignedTinyInteger('performance_score')->nullable();
            $table->unsignedTinyInteger('accessibility_score')->nullable();
            $table->unsignedTinyInteger('best_practices_score')->nullable();
            $table->unsignedTinyInteger('seo_score')->nullable();
            $table->json('lab_metrics')->nullable();
            // Field data (real-user CrUX data). Kept separate from lab data; often unavailable.
            $table->json('field_metrics')->nullable();
            $table->string('field_scope', 8)->nullable()->comment('url|origin|NULL when none');
            $table->string('field_overall_category', 16)->nullable();
            $table->string('lighthouse_version', 16)->nullable();
            $table->json('config')->nullable();
            $table->string('error', 64)->nullable();
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'strategy', 'created_at']);
            $table->index(['scan_id', 'competitor_id']);
        });

        Schema::create('competitor_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competitor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->decimal('rating', 2, 1)->nullable();
            $table->unsignedInteger('review_count')->nullable();
            $table->unsignedSmallInteger('search_appearances')->nullable();
            $table->unsignedSmallInteger('keywords_checked')->nullable();
            $table->decimal('average_position', 5, 1)->nullable();
            $table->unsignedTinyInteger('performance_score')->nullable();
            $table->unsignedTinyInteger('audit_score')->nullable();
            $table->unsignedTinyInteger('completeness')->nullable();
            $table->json('availability')->nullable()->comment('metric => availability state');
            $table->string('provenance', 16);
            // Listing content from providers whose terms forbid long-term storage is cleared at this time.
            $table->timestamp('provider_data_expires_at')->nullable();
            $table->timestamp('collected_at');
            $table->timestamps();
            $table->unique(['competitor_id', 'scan_id']);
        });

        Schema::create('scan_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competitor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 32)->comment('business or competitor:{id}');
            $table->string('category', 32);
            $table->string('metric', 64);
            $table->json('value')->nullable();
            $table->string('availability', 24);
            $table->string('provenance', 16);
            $table->unsignedTinyInteger('confidence')->nullable();
            $table->string('provider', 32)->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->string('evidence_ref', 64)->nullable()->comment('table:id of the raw evidence');
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('expires_at')->nullable()->comment('Value is cleared after this time (provider terms / retention)');
            $table->timestamps();
            $table->unique(['scan_id', 'subject', 'metric']);
            $table->index(['expires_at']);
        });

        Schema::create('scan_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('rule', 64);
            $table->string('category', 32);
            $table->string('severity', 16);
            $table->string('effort', 16);
            $table->string('status', 16)->default('open')->comment('open|dismissed|resolved');
            $table->json('params')->nullable();
            $table->json('evidence')->nullable();
            $table->timestamps();
            $table->unique(['scan_id', 'rule']);
            $table->index(['business_id', 'status']);
        });

        Schema::create('business_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('overall')->nullable()->comment('NULL when no category has data');
            $table->unsignedTinyInteger('coverage');
            $table->boolean('is_partial')->comment('Coverage below the minimum: shown as provisional');
            $table->boolean('simulated')->default(false);
            $table->string('version', 16);
            $table->json('weights');
            $table->timestamp('computed_at');
            $table->timestamps();
            $table->unique('scan_id');
            $table->index(['business_id', 'computed_at']);
        });

        Schema::create('score_breakdowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_score_id')->constrained()->cascadeOnDelete();
            $table->string('category', 32);
            $table->unsignedTinyInteger('score')->nullable()->comment('NULL = no data, never 0');
            $table->unsignedTinyInteger('weight');
            $table->unsignedTinyInteger('coverage');
            $table->json('inputs');
            $table->timestamps();
            $table->unique(['business_score_id', 'category']);
        });

        Schema::table('api_usage_logs', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('organization_id')->constrained()->nullOnDelete();
            $table->foreignId('business_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->unsignedBigInteger('provider_request_id')->nullable()->after('scan_id');
            $table->string('request_type', 32)->nullable()->after('operation');
            $table->unsignedBigInteger('estimated_cost_micros')->nullable()->after('units');
            $table->unsignedSmallInteger('http_status')->nullable()->after('success');
            $table->index(['scan_id']);
        });

        Schema::create('provider_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('scan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32);
            $table->string('operation', 64);
            $table->string('request_type', 32)->nullable();
            $table->char('request_hash', 64)->comment('Hash of provider+operation+normalized parameters, never credentials');
            $table->string('status', 16)->comment('reserved|succeeded|failed|released');
            $table->unsignedBigInteger('estimated_cost_micros')->default(0);
            $table->unsignedBigInteger('actual_cost_micros')->nullable();
            $table->char('currency', 3)->default('USD');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->json('budget_ids')->nullable()->comment('api_budgets rows holding the reservation');
            // Normalized (never raw) response, kept only when the provider's terms allow caching.
            $table->json('response')->nullable();
            $table->timestamp('cache_expires_at')->nullable();
            $table->timestamps();
            $table->index(['request_hash', 'status', 'cache_expires_at']);
            $table->index(['status', 'created_at']);
            $table->index(['provider', 'created_at']);
        });

        Schema::create('api_budgets', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 40)->comment('global|provider:{key}|organization|scan');
            $table->unsignedBigInteger('scope_id')->default(0);
            $table->string('period', 8)->comment('daily|monthly|scan');
            $table->string('period_key', 16);
            $table->unsignedBigInteger('limit_micros')->nullable()->comment('Limit when last reserved; NULL = unlimited');
            $table->unsignedBigInteger('reserved_micros')->default(0);
            $table->unsignedBigInteger('spent_micros')->default(0);
            $table->unsignedInteger('requests')->default(0);
            $table->timestamps();
            $table->unique(['scope', 'scope_id', 'period', 'period_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_budgets');
        Schema::dropIfExists('provider_requests');
        Schema::table('api_usage_logs', function (Blueprint $table) {
            $table->dropIndex(['scan_id']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropConstrainedForeignId('business_id');
            $table->dropColumn(['provider_request_id', 'request_type', 'estimated_cost_micros', 'http_status']);
        });
        Schema::dropIfExists('score_breakdowns');
        Schema::dropIfExists('business_scores');
        Schema::dropIfExists('scan_findings');
        Schema::dropIfExists('scan_results');
        Schema::dropIfExists('competitor_snapshots');
        Schema::dropIfExists('performance_audits');
        Schema::dropIfExists('website_audit_findings');
        Schema::dropIfExists('website_audit_pages');
        Schema::dropIfExists('website_audits');
        Schema::dropIfExists('search_results');
        Schema::dropIfExists('search_queries');
        Schema::table('scan_steps', fn (Blueprint $table) => $table->dropColumn(['is_optional', 'duration_ms']));
        Schema::table('scans', fn (Blueprint $table) => $table->dropColumn(['current_step', 'scope', 'coverage', 'batch_id']));
        Schema::table('competitors', fn (Blueprint $table) => $table->dropColumn(['category', 'monitoring_enabled', 'confirmed_at', 'rejected_at']));
        Schema::table('business_keywords', fn (Blueprint $table) => $table->dropColumn(['intent', 'location', 'device', 'priority', 'source', 'last_scanned_at']));
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropIndex(['next_scan_at']);
            $table->dropColumn(['domain_aliases', 'scan_frequency', 'next_scan_at', 'is_demo']);
        });
    }
};
