<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M2 checkpoint 4.3, P4b: account-deletion guard on `users` (D-078, D-080).
 *
 * - BEFORE DELETE (per row): refused unless the transaction-local setting
 *   `ytp.account_deletion` equals the id of the row being deleted. Only
 *   App\Modules\Identity\Services\AccountDeletionService sets it.
 * - BEFORE TRUNCATE (per statement): always refused.
 *
 * LIMITS (D-078): this stops ACCIDENTAL bypasses (stray code, ad hoc tinker
 * or SQL, bulk deletes, truncation). It is NOT a security boundary: any
 * database role can set a custom setting, and a database owner or superuser
 * can disable or drop the trigger.
 *
 * Changes no data and adds no columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        // OR REPLACE: `migrate:fresh` (ytp_test only, D-073) drops tables but not functions.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION users_deletion_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'TRUNCATE' THEN
                    RAISE EXCEPTION 'Truncating users is not allowed (D-078).'
                        USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF current_setting('ytp.account_deletion', true) IS DISTINCT FROM OLD.id::text THEN
                    RAISE EXCEPTION 'Users can only be deleted through the account deletion service (D-078).'
                        USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER users_deletion_guard BEFORE DELETE ON users
                FOR EACH ROW EXECUTE FUNCTION users_deletion_guard();
            CREATE TRIGGER users_truncate_guard BEFORE TRUNCATE ON users
                FOR EACH STATEMENT EXECUTE FUNCTION users_deletion_guard();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS users_truncate_guard ON users;
            DROP TRIGGER IF EXISTS users_deletion_guard ON users;
            DROP FUNCTION IF EXISTS users_deletion_guard();
        SQL);
    }
};
