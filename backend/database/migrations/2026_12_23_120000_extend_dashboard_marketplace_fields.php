<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_services', function (Blueprint $table) {
            $table->string('title')->nullable()->after('service_id');
            $table->string('availability')->nullable()->after('summary');
            $table->boolean('is_published')->default(true)->after('currency');
        });

        Schema::table('portfolios', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('organization_id')->constrained()->nullOnDelete();
            $table->boolean('is_published')->default(true)->after('summary');
        });

        Schema::table('organization_invitations', function (Blueprint $table) {
            $table->timestamp('declined_at')->nullable()->after('accepted_at');
            $table->timestamp('revoked_at')->nullable()->after('declined_at');
        });
    }

    public function down(): void
    {
        Schema::table('organization_invitations', function (Blueprint $table) {
            $table->dropColumn(['declined_at', 'revoked_at']);
        });

        Schema::table('portfolios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn('is_published');
        });

        Schema::table('provider_services', function (Blueprint $table) {
            $table->dropColumn(['title', 'availability', 'is_published']);
        });
    }
};
