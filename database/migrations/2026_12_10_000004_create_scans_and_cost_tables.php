<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 32);
            $table->string('status', 20)->default('pending');
            // Hash of (business, type, normalized inputs, day) used for deduplication.
            $table->char('dedup_key', 64);
            // Non-null only while pending/running: enforces one active scan per business+type.
            $table->string('active_lock', 128)->nullable()->unique();
            $table->json('input')->nullable();
            $table->json('result')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('error')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'type', 'created_at']);
            $table->index('dedup_key');
        });

        Schema::create('api_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('scan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32);
            $table->string('operation', 64);
            $table->unsignedInteger('units')->default(1)->comment('Requests, or tokens for LLMs');
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            // Integer micro-units (1/1,000,000) of cost_currency: LLM calls cost fractions of a cent.
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->char('cost_currency', 3)->default('USD');
            $table->boolean('success')->default(true);
            $table->boolean('cached')->default(false);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['provider', 'created_at']);
            $table->index(['organization_id', 'created_at']);
        });

        Schema::create('provider_settings', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->unique();
            $table->boolean('is_enabled')->default(false);
            $table->text('credentials')->nullable()->comment('Encrypted JSON, never sent to the frontend');
            $table->json('options')->nullable();
            $table->unsignedBigInteger('daily_budget_micros')->nullable()->comment('NULL = use global budget');
            $table->timestamps();
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 100);
            $table->nullableMorphs('subject');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['organization_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('provider_settings');
        Schema::dropIfExists('api_usage_logs');
        Schema::dropIfExists('scans');
    }
};
