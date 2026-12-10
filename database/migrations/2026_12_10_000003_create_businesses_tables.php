<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('category')->nullable();
            $table->text('description')->nullable();
            $table->string('website_url', 2048)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('google_place_id')->nullable();
            $table->string('locale', 5)->default('he');
            $table->string('status', 20)->default('active');
            $table->unsignedTinyInteger('latest_score')->nullable();
            $table->timestamp('last_scanned_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'status']);
        });

        Schema::create('business_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('address_line')->nullable();
            $table->string('city');
            $table->string('region')->nullable();
            $table->string('postal_code', 16)->nullable();
            $table->char('country_code', 2)->default('IL');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('google_place_id')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->index(['business_id', 'is_primary']);
        });

        Schema::create('business_keywords', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('keyword', 191);
            $table->string('locale', 5)->default('he');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['business_id', 'keyword', 'locale']);
        });

        Schema::create('competitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('website_url', 2048)->nullable();
            $table->string('google_place_id')->nullable();
            $table->string('source', 20)->default('manual')->comment('manual|discovered');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['business_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competitors');
        Schema::dropIfExists('business_keywords');
        Schema::dropIfExists('business_locations');
        Schema::dropIfExists('businesses');
    }
};
