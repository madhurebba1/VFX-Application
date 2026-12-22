<?php

use App\Support\CommercialBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->char('currency', 3)->nullable();
            $table->string('payee_type')->nullable();
            $table->foreignId('payee_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->foreignId('payer_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('payee_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->string('payee_type')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->unsignedSmallInteger('snapshot_version')->default(1);
            $table->json('commercial_terms')->nullable();
        });

        CommercialBackfill::copyProposalCurrencyFromProject();
        CommercialBackfill::fillAssignmentSnapshots();
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payee_organization_id');
            $table->dropConstrainedForeignId('payer_user_id');
            $table->dropColumn(['payee_type', 'accepted_at', 'snapshot_version', 'commercial_terms']);
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payee_organization_id');
            $table->dropColumn(['currency', 'payee_type']);
        });
    }
};
