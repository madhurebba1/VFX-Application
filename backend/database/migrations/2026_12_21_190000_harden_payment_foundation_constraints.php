<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_intents', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->unique(['payer_user_id', 'assignment_id', 'idempotency_key'], 'payment_intents_payer_assignment_key_unique');
        });

        Schema::table('refunds', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->unique(['payment_id', 'idempotency_key'], 'refunds_payment_key_unique');
        });

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement("ALTER TABLE payment_intents ADD COLUMN open_assignment_key INTEGER GENERATED ALWAYS AS (CASE WHEN status = 'open' THEN assignment_id ELSE NULL END) STORED");
            DB::statement('CREATE UNIQUE INDEX payment_intents_one_open_assignment ON payment_intents (open_assignment_key)');
            DB::statement("ALTER TABLE ledger_postings ADD COLUMN capture_payment_key INTEGER GENERATED ALWAYS AS (CASE WHEN event_type = 'capture' THEN payment_id ELSE NULL END) STORED");
            DB::statement('CREATE UNIQUE INDEX ledger_postings_one_capture_per_payment ON ledger_postings (capture_payment_key)');
            DB::statement("CREATE TRIGGER ledger_postings_no_update BEFORE UPDATE ON ledger_postings BEGIN SELECT RAISE(ABORT, 'Posted ledger records cannot be changed.'); END");
            DB::statement("CREATE TRIGGER ledger_postings_no_delete BEFORE DELETE ON ledger_postings BEGIN SELECT RAISE(ABORT, 'Posted ledger records cannot be deleted.'); END");
            DB::statement("CREATE TRIGGER ledger_entries_no_update BEFORE UPDATE ON ledger_entries BEGIN SELECT RAISE(ABORT, 'Posted ledger records cannot be changed.'); END");
            DB::statement("CREATE TRIGGER ledger_entries_no_delete BEFORE DELETE ON ledger_entries BEGIN SELECT RAISE(ABORT, 'Posted ledger records cannot be deleted.'); END");

            return;
        }

        DB::statement("ALTER TABLE payment_intents ADD COLUMN open_assignment_key BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status = 'open' THEN assignment_id ELSE NULL END) STORED");
        DB::statement('CREATE UNIQUE INDEX payment_intents_one_open_assignment ON payment_intents (open_assignment_key)');
        DB::statement("ALTER TABLE ledger_postings ADD COLUMN capture_payment_key BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN event_type = 'capture' THEN payment_id ELSE NULL END) STORED");
        DB::statement('CREATE UNIQUE INDEX ledger_postings_one_capture_per_payment ON ledger_postings (capture_payment_key)');
        DB::unprepared("CREATE TRIGGER ledger_postings_no_update BEFORE UPDATE ON ledger_postings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Posted ledger records cannot be changed.'");
        DB::unprepared("CREATE TRIGGER ledger_postings_no_delete BEFORE DELETE ON ledger_postings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Posted ledger records cannot be deleted.'");
        DB::unprepared("CREATE TRIGGER ledger_entries_no_update BEFORE UPDATE ON ledger_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Posted ledger records cannot be changed.'");
        DB::unprepared("CREATE TRIGGER ledger_entries_no_delete BEFORE DELETE ON ledger_entries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Posted ledger records cannot be deleted.'");
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS ledger_entries_no_delete');
            DB::statement('DROP TRIGGER IF EXISTS ledger_entries_no_update');
            DB::statement('DROP TRIGGER IF EXISTS ledger_postings_no_delete');
            DB::statement('DROP TRIGGER IF EXISTS ledger_postings_no_update');
            DB::statement('DROP INDEX IF EXISTS ledger_postings_one_capture_per_payment');
            DB::statement('DROP INDEX IF EXISTS payment_intents_one_open_assignment');
        } else {
            DB::unprepared('DROP TRIGGER IF EXISTS ledger_entries_no_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS ledger_entries_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ledger_postings_no_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS ledger_postings_no_update');
            DB::statement('DROP INDEX ledger_postings_one_capture_per_payment ON ledger_postings');
            DB::statement('DROP INDEX payment_intents_one_open_assignment ON payment_intents');
        }

        Schema::table('ledger_postings', function (Blueprint $table) {
            $table->dropColumn('capture_payment_key');
        });
        Schema::table('payment_intents', function (Blueprint $table) {
            $table->dropColumn('open_assignment_key');
            $table->dropUnique('payment_intents_payer_assignment_key_unique');
            $table->unique('idempotency_key');
        });
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropUnique('refunds_payment_key_unique');
            $table->unique('idempotency_key');
        });
    }
};
