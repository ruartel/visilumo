<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 5)->default('he');
            $table->string('timezone', 64)->default('Asia/Jerusalem');
            $table->char('country_code', 2)->default('IL');
            $table->string('billing_email')->nullable();
            $table->string('tax_id', 32)->nullable()->comment('Israeli company/dealer number for invoices');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('organization_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestamps();
            $table->unique(['organization_id', 'user_id']);
            $table->index(['user_id', 'role']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false)->after('password');
            $table->string('locale', 5)->default('he')->after('is_super_admin');
            $table->foreignId('current_organization_id')->nullable()->after('locale')
                ->constrained('organizations')->nullOnDelete();
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_organization_id');
            $table->dropColumn(['is_super_admin', 'locale', 'last_login_at']);
        });
        Schema::dropIfExists('organization_user');
        Schema::dropIfExists('organizations');
    }
};
