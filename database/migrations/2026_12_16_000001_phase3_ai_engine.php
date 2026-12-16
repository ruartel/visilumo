<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3: AI intelligence engine, GEO monitoring, recommendations, action plans, content studio, advisor.
 *
 * Additive and reversible. Reuses existing tables where they already cover the need:
 * - provider_settings: AI provider enablement, encrypted credentials, daily budgets (no ai_providers table);
 * - api_usage_logs: AI usage (extended with model / task / tokens columns, no ai_usage_logs table);
 * - provider_requests + api_budgets: atomic AI budget reservations.
 * All timestamps are UTC. Tenant-owned tables carry organization_id with cascade delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_usage_logs', function (Blueprint $table) {
            $table->string('model', 100)->nullable()->after('operation');
            $table->string('task_type', 40)->nullable()->after('model');
            $table->unsignedBigInteger('ai_execution_id')->nullable()->after('task_type');
            $table->unsignedInteger('cached_tokens')->nullable()->after('output_tokens');
            $table->unsignedSmallInteger('web_search_calls')->nullable()->after('cached_tokens');
            $table->index(['task_type', 'created_at']);
        });

        Schema::create('ai_models', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);
            $table->string('model', 100)->comment('Provider model identifier, exactly as documented by the provider');
            $table->string('label')->nullable();
            $table->string('tier', 16)->default('standard')->comment('economy|standard|advanced');
            $table->boolean('is_enabled')->default(false);
            $table->unsignedInteger('input_micros_per_mtok')->default(0)->comment('USD micro per 1M input tokens');
            $table->unsignedInteger('cached_input_micros_per_mtok')->nullable();
            $table->unsignedInteger('output_micros_per_mtok')->default(0);
            $table->unsignedInteger('web_search_micros_per_call')->default(0);
            $table->unsignedInteger('max_input_tokens')->nullable();
            $table->unsignedInteger('max_output_tokens')->nullable();
            $table->boolean('supports_structured_output')->default(false);
            $table->boolean('supports_web_search')->default(false);
            $table->boolean('supports_temperature')->default(true);
            $table->date('prices_checked_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->unique(['provider', 'model']);
        });

        Schema::create('ai_task_routes', function (Blueprint $table) {
            $table->id();
            $table->string('task_type', 40)->unique();
            $table->string('provider', 32);
            $table->string('model', 100);
            $table->string('fallback_provider', 32)->nullable();
            $table->string('fallback_model', 100)->nullable();
            $table->unsignedInteger('max_input_tokens')->default(8000);
            $table->unsignedInteger('max_output_tokens')->default(1500);
            $table->decimal('temperature', 3, 2)->nullable();
            $table->unsignedSmallInteger('timeout_seconds')->default(60);
            $table->unsignedTinyInteger('max_retries')->default(1);
            $table->unsignedTinyInteger('max_validation_retries')->default(1);
            $table->unsignedInteger('max_cost_micros')->nullable()->comment('Hard cap per call; NULL = config default');
            $table->boolean('web_search')->default(false);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('ai_prompts', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->string('description', 1000)->nullable();
            $table->string('task_type', 40);
            $table->unsignedBigInteger('published_version_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ai_prompt_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_prompt_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 16)->default('draft')->comment('draft|published|archived');
            $table->text('system_instructions');
            $table->text('user_template');
            $table->json('allowed_variables');
            $table->json('output_schema')->nullable()->comment('Documentation copy; validation uses the code schema of the task');
            $table->string('locale', 8)->default('any');
            $table->string('assigned_model', 100)->nullable();
            $table->string('change_note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['ai_prompt_id', 'version']);
        });

        Schema::create('ai_executions', function (Blueprint $table) {
            $table->id();
            // Nullable: admin test executions with demo data belong to no organization.
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('scan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('task_type', 40);
            $table->string('provider', 32)->nullable();
            $table->string('model', 100)->nullable();
            $table->foreignId('ai_prompt_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('context_hash', 64)->nullable();
            $table->string('dedup_key', 64)->nullable();
            $table->string('status', 16)->comment('running|succeeded|failed|invalid|blocked|reused');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->boolean('used_fallback')->default(false);
            $table->boolean('web_search')->default(false);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cached_tokens')->default(0);
            $table->unsignedSmallInteger('web_search_calls')->default(0);
            $table->unsignedBigInteger('estimated_cost_micros')->default(0);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->json('validation_errors')->nullable();
            $table->json('output')->nullable()->comment('Validated structured output only');
            $table->foreignId('reused_execution_id')->nullable()->constrained('ai_executions')->nullOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
            $table->index(['dedup_key', 'status']);
            $table->index(['task_type', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('business_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('goal', 40);
            $table->unsignedTinyInteger('priority')->default(2)->comment('1 high, 2 normal, 3 low');
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'goal']);
            $table->index(['organization_id', 'business_id']);
        });

        Schema::create('business_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('budget_range', 16)->nullable()->comment('none|under_500|500_2000|2000_5000|over_5000 (ILS / month)');
            $table->string('weekly_time', 16)->nullable()->comment('under_1h|1_3h|3_8h|over_8h');
            $table->string('tech_level', 16)->nullable()->comment('none|basic|intermediate|advanced');
            $table->json('channels')->nullable();
            $table->string('target_audience', 500)->nullable();
            $table->json('main_services')->nullable();
            $table->json('growth_areas')->nullable();
            $table->timestamps();
        });

        Schema::create('business_intelligence_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->comment('pending|running|completed|partial|failed|cancelled');
            $table->string('depth', 16)->default('full')->comment('basic|full');
            $table->string('locale', 8);
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('context_hash', 64);
            $table->string('fingerprint', 64)->comment('scan + context + prompt versions + routing: dedup key');
            $table->json('context')->nullable()->comment('Compact evidence pack the analysis was built from');
            $table->json('components')->nullable()->comment('Status per component');
            $table->text('summary')->nullable();
            $table->json('sections')->nullable();
            $table->unsignedTinyInteger('data_coverage')->nullable();
            $table->foreignId('ai_execution_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32)->nullable();
            $table->string('model', 100)->nullable();
            $table->unsignedBigInteger('prompt_version_id')->nullable();
            $table->boolean('quota_consumed')->default(false);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->string('error', 64)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
            $table->index(['business_id', 'fingerprint']);
        });

        Schema::create('intelligence_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_intelligence_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('section', 32);
            $table->string('kind', 24)->comment('verified|interpretation|estimate|hypothesis|missing|recommendation');
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->json('evidence_ids')->nullable();
            $table->string('confidence', 8)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['business_intelligence_report_id', 'section'], 'intel_findings_report_section_idx');
        });

        foreach (['competitor_analyses', 'reputation_analyses'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->foreignId('business_intelligence_report_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('scan_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('ai_execution_id')->nullable()->constrained()->nullOnDelete();
                $table->string('status', 16);
                $table->string('locale', 8);
                $table->json('content')->nullable();
                $table->json('evidence_ids')->nullable();
                if ($name === 'reputation_analyses') {
                    $table->unsignedSmallInteger('sample_size')->default(0);
                    $table->unsignedInteger('total_review_count')->nullable();
                    $table->timestamp('sample_collected_at')->nullable();
                    $table->boolean('is_complete_history')->default(false);
                } else {
                    $table->unsignedSmallInteger('competitors_compared')->default(0);
                }
                $table->string('error', 64)->nullable();
                $table->timestamp('generated_at')->nullable();
                $table->timestamps();
                $table->index(['business_id', 'created_at']);
            });
        }

        Schema::create('business_opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_intelligence_report_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('category', 40);
            $table->string('title', 200);
            $table->text('description');
            $table->text('suggested_implementation')->nullable();
            $table->string('impact', 8);
            $table->string('effort', 8);
            $table->string('confidence', 8);
            $table->string('goal', 40)->nullable();
            $table->json('evidence_ids');
            $table->string('source', 8)->default('ai')->comment('rule|ai');
            $table->timestamps();
            $table->index(['business_id', 'business_intelligence_report_id'], 'biz_opps_business_report_idx');
        });

        Schema::create('recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_intelligence_report_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('first_seen_scan_id')->nullable()->constrained('scans')->nullOnDelete();
            $table->foreignId('last_seen_scan_id')->nullable()->constrained('scans')->nullOnDelete();
            $table->foreignId('ai_execution_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fingerprint', 64)->comment('Stable dedup key across scans');
            $table->string('source', 8)->comment('rule|ai');
            $table->string('category', 24);
            $table->string('priority', 8)->comment('Deterministic: critical|high|medium|low');
            $table->unsignedSmallInteger('priority_score')->default(0);
            $table->string('impact', 8);
            $table->string('effort', 8);
            $table->string('confidence', 8);
            $table->string('locale', 8);
            $table->string('title', 200);
            $table->text('problem');
            $table->text('why_it_matters')->nullable();
            $table->text('solution');
            $table->json('steps')->nullable();
            $table->string('cost_range', 16)->nullable()->comment('free|low|medium|high|unknown');
            $table->string('tech_level', 16)->nullable();
            $table->string('verification_method', 40)->nullable();
            $table->string('goal', 40)->nullable();
            $table->string('status', 16)->comment('new|recurring|resolved|dismissed|not_applicable');
            $table->unsignedSmallInteger('times_seen')->default(1);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'fingerprint']);
            $table->index(['organization_id', 'business_id', 'status']);
        });

        Schema::create('recommendation_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recommendation_id')->constrained()->cascadeOnDelete();
            $table->string('evidence_key', 120)->comment('Stable evidence id from the business context');
            $table->string('source', 32);
            $table->string('label', 255)->nullable();
            $table->json('value')->nullable();
            $table->string('availability', 16)->nullable();
            $table->foreignId('scan_result_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('scan_finding_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('collected_at')->nullable();
            $table->timestamps();
            $table->unique(['recommendation_id', 'evidence_key']);
        });

        Schema::create('action_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_intelligence_report_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('status', 16)->comment('active|superseded');
            $table->unsignedSmallInteger('horizon_days')->default(90);
            $table->string('locale', 8);
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'status']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('action_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recommendation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fingerprint', 64);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->json('steps')->nullable();
            $table->string('phase', 16)->comment('quick_win|week_1|days_30|days_60|days_90');
            $table->string('priority', 8);
            $table->string('effort', 8);
            $table->date('due_date')->nullable();
            $table->boolean('due_date_user_set')->default(false);
            $table->string('status', 16)->default('pending')->comment('pending|in_progress|completed|dismissed|deferred');
            $table->text('notes')->nullable();
            $table->json('evidence_ids')->nullable();
            $table->string('verification_method', 40)->nullable();
            $table->string('completion_source', 16)->nullable()->comment('user|verified');
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'fingerprint']);
            $table->index(['organization_id', 'business_id', 'status']);
        });

        Schema::create('task_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('result', 16)->comment('verified|not_verified|inconclusive');
            $table->json('details')->nullable();
            $table->timestamp('checked_at');
            $table->timestamps();
        });

        Schema::create('geo_queries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('query_text', 300);
            $table->string('query_type', 24);
            $table->boolean('is_branded')->default(false);
            $table->string('locale', 8);
            $table->char('country_code', 2)->default('IL');
            $table->string('location_context', 120)->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->boolean('is_active')->default(false);
            $table->string('source', 16)->default('suggested')->comment('suggested|user');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'is_active']);
        });

        Schema::create('geo_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->comment('pending|running|completed|partial|failed|cancelled');
            $table->string('trigger', 16)->default('manual');
            $table->json('providers');
            $table->unsignedTinyInteger('samples_per_query')->default(1);
            $table->unsignedSmallInteger('query_count')->default(0);
            $table->unsignedSmallInteger('planned_requests')->default(0);
            $table->unsignedSmallInteger('completed_requests')->default(0);
            $table->unsignedSmallInteger('failed_requests')->default(0);
            $table->string('comparability_key', 64)->comment('Hash of method parameters; only runs with the same key are trended');
            $table->unsignedBigInteger('estimated_cost_micros')->default(0);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->unsignedInteger('quota_consumed')->default(0);
            $table->string('active_lock', 64)->nullable()->unique();
            $table->string('batch_id', 36)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('geo_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('geo_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('geo_query_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('query_version');
            $table->string('query_text', 300);
            $table->string('query_type', 24);
            $table->boolean('is_branded')->default(false);
            $table->string('provider', 32);
            $table->string('model', 100)->nullable();
            $table->string('locale', 8);
            $table->string('location_context', 120)->nullable();
            $table->boolean('web_grounded')->default(false);
            $table->unsignedTinyInteger('sample_index')->default(1);
            $table->string('status', 16)->comment('pending|completed|failed|unavailable|blocked');
            $table->mediumText('response_text')->nullable()->comment('Kept only while retention allows');
            $table->json('citations')->nullable();
            $table->boolean('has_citations')->default(false);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->foreignId('ai_execution_id')->nullable()->constrained()->nullOnDelete();
            $table->string('error', 64)->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamp('text_expires_at')->nullable();
            $table->timestamps();
            $table->unique(['geo_run_id', 'geo_query_id', 'provider', 'sample_index'], 'geo_responses_sample_unique');
        });

        Schema::create('geo_mentions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('geo_response_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 16)->comment('business|competitor|potential_competitor');
            $table->foreignId('competitor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('entity_name', 200);
            $table->string('match_method', 24)->comment('exact_name|alias|domain|citation_domain|ai_extraction');
            $table->unsignedTinyInteger('confidence');
            $table->string('mention_type', 16)->comment('recommendation|neutral|comparison|negative|ambiguous');
            $table->string('excerpt', 500)->nullable();
            $table->string('citation_url', 2048)->nullable();
            $table->unsignedSmallInteger('order_in_response')->nullable()->comment('Order of appearance only; not a ranking');
            $table->timestamps();
            $table->index(['business_id', 'entity_type']);
        });

        Schema::create('geo_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('geo_run_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('version', 16);
            $table->string('comparability_key', 64);
            $table->string('status', 24)->comment('ok|insufficient_data');
            $table->unsignedTinyInteger('ai_visibility_score')->nullable()->comment('0-100, separate from the Digital Visibility Score');
            $table->unsignedTinyInteger('mention_rate')->nullable();
            $table->unsignedTinyInteger('recommendation_rate')->nullable();
            $table->unsignedTinyInteger('competitor_mention_rate')->nullable();
            $table->unsignedTinyInteger('citation_rate')->nullable();
            $table->unsignedTinyInteger('branded_mention_rate')->nullable();
            $table->unsignedSmallInteger('valid_observations')->default(0);
            $table->unsignedSmallInteger('branded_observations')->default(0);
            $table->unsignedSmallInteger('failed_observations')->default(0);
            $table->unsignedTinyInteger('data_coverage')->default(0);
            $table->json('by_provider')->nullable();
            $table->json('by_query')->nullable();
            $table->json('competitors')->nullable();
            $table->timestamp('computed_at');
            $table->timestamps();
            $table->index(['business_id', 'computed_at']);
        });

        Schema::create('generated_contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('generated_contents')->nullOnDelete();
            $table->foreignId('ai_execution_id')->nullable()->constrained()->nullOnDelete();
            $table->string('content_type', 32);
            $table->string('locale', 8);
            $table->json('input')->nullable();
            $table->text('content');
            $table->json('notes')->nullable()->comment('Model notes: assumptions, items the owner must verify');
            $table->string('status', 16)->default('generated')->comment('generated|draft');
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'content_type', 'created_at']);
        });

        Schema::create('advisor_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200)->nullable();
            $table->text('summary')->nullable()->comment('Rolling summary of older turns; bounded context');
            $table->unsignedSmallInteger('message_count')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'user_id']);
        });

        Schema::create('advisor_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('advisor_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16)->comment('user|assistant');
            $table->text('content');
            $table->json('evidence_ids')->nullable();
            $table->boolean('insufficient_data')->default(false);
            $table->string('status', 16)->default('ok')->comment('ok|failed');
            $table->foreignId('ai_execution_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['advisor_conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach ([
            'advisor_messages', 'advisor_conversations', 'generated_contents', 'geo_scores', 'geo_mentions',
            'geo_responses', 'geo_runs', 'geo_queries', 'task_verifications', 'tasks', 'action_plans',
            'recommendation_evidence', 'recommendations', 'business_opportunities', 'reputation_analyses',
            'competitor_analyses', 'intelligence_findings', 'business_intelligence_reports', 'business_preferences',
            'business_goals', 'ai_executions', 'ai_prompt_versions', 'ai_prompts', 'ai_task_routes', 'ai_models',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('api_usage_logs', function (Blueprint $table) {
            $table->dropIndex(['task_type', 'created_at']);
            $table->dropColumn(['model', 'task_type', 'ai_execution_id', 'cached_tokens', 'web_search_calls']);
        });
    }
};
