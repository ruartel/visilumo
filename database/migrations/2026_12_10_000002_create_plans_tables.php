<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('billing_type', 20);
            $table->char('currency', 3)->default('ILS');
            // All amounts are integers in minor units (agorot for ILS).
            $table->unsignedInteger('price_one_time_minor')->nullable();
            $table->unsignedInteger('price_monthly_minor')->nullable();
            $table->unsignedInteger('price_annual_minor')->nullable();
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_public')->default(true);
            $table->boolean('is_default')->default(false)->comment('Plan assigned to new organizations');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('plan_feature_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 64);
            // NULL = unlimited, 0 = disabled.
            $table->unsignedInteger('limit_value')->nullable();
            $table->timestamps();
            $table->unique(['plan_id', 'feature']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->string('billing_interval', 20)->default('none');
            $table->unsignedInteger('price_minor')->default(0)->comment('Price locked at purchase time');
            $table->char('currency', 3)->default('ILS');
            $table->string('provider', 32)->nullable();
            $table->string('provider_subscription_id')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_starts_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('canceled_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status']);
            $table->unique(['provider', 'provider_subscription_id']);
        });

        Schema::create('organization_feature_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 64);
            $table->unsignedInteger('limit_value')->nullable();
            $table->string('reason')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'feature']);
        });

        Schema::create('usage_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 64);
            $table->char('period', 7)->comment('YYYY-MM');
            $table->unsignedInteger('used')->default(0);
            $table->timestamps();
            $table->unique(['organization_id', 'feature', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_counters');
        Schema::dropIfExists('organization_feature_overrides');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_feature_limits');
        Schema::dropIfExists('plans');
    }
};
