<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_transfers', function (Blueprint $table) {
            $table->unsignedBigInteger('original_amount_paise')->nullable()->after('amount_paise');
            $table->timestamp('released_at')->nullable()->after('status');
        });

        $transfers = DB::table('seller_transfers')->select('id', 'payment_id', 'amount_paise', 'status')->get();

        foreach ($transfers as $transfer) {
            $reversed = (int) DB::table('transfer_reversals')
                ->where('seller_transfer_id', $transfer->id)
                ->sum('amount_paise');
            $sellerPayable = (int) DB::table('payments')
                ->where('id', $transfer->payment_id)
                ->value('seller_payable_paise');
            $original = max((int) $transfer->amount_paise + $reversed, $sellerPayable);
            $releasedAt = DB::table('payment_audit_logs')
                ->where('subject_type', 'App\\Models\\SellerTransfer')
                ->where('subject_id', $transfer->id)
                ->where('action', 'released')
                ->orderByDesc('id')
                ->value('created_at');

            if ($releasedAt === null && $transfer->status === 'released') {
                $releasedAt = now();
            }

            DB::table('seller_transfers')->where('id', $transfer->id)->update([
                'original_amount_paise' => $original,
                'released_at' => $releasedAt,
            ]);
        }

        Schema::table('transfer_reversals', function (Blueprint $table) {
            $table->unique('refund_id', 'transfer_reversals_refund_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('transfer_reversals', function (Blueprint $table) {
            $table->dropUnique('transfer_reversals_refund_id_unique');
        });

        Schema::table('seller_transfers', function (Blueprint $table) {
            $table->dropColumn(['original_amount_paise', 'released_at']);
        });
    }
};
