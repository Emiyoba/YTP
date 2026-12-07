<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M4.3 (D-115 F1, F4, F6; M4_PLAN §M4.3): the credits ledger, double-entry and append-only.
 *  - credit_accounts: one per person, plus four platform accounts (credits sold, credits awarded,
 *    credits used, adjustments). A balance changes ONLY when an entry is written: the entry trigger
 *    locks the account row, computes the new balance, refuses a person's balance below zero and
 *    stores the balance after the entry;
 *  - credit_journals: one movement (purchase, award, use, refund, reversal, adjustment) with its
 *    reason, source and idempotency key; a source issues a purchase once; a journal is reversed at
 *    most once;
 *  - credit_entries: the lines of a journal, which add up to zero (checked at commit);
 *  - nothing is updated or deleted, except clearing a deleted person's link (F13).
 * Credits are not cash, cannot be withdrawn or transferred, and do not expire (F1, F4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 10);
            $table->foreignUuid('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('code', 30)->nullable()->unique();
            $table->bigInteger('balance')->default(0);
            $table->timestampsTz();
        });

        Schema::create('credit_journals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 12);
            $table->string('reason', 500);
            $table->string('source_type', 30);
            $table->string('source_id', 100);
            $table->string('idempotency_key', 120)->unique();
            $table->uuid('reverses_journal_id')->nullable()->unique();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('credit_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('journal_id')->constrained('credit_journals')->restrictOnDelete();
            $table->foreignUuid('account_id')->constrained('credit_accounts')->restrictOnDelete();
            $table->bigInteger('amount');
            $table->bigInteger('balance_after');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['account_id', 'created_at']);
            $table->index('journal_id');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE credit_accounts
                ADD CONSTRAINT credit_accounts_kind_check CHECK (kind IN ('person', 'platform')),
                ADD CONSTRAINT credit_accounts_code_check CHECK ((kind = 'platform') = (code IS NOT NULL)),
                ADD CONSTRAINT credit_accounts_platform_check CHECK (kind = 'person' OR user_id IS NULL),
                ADD CONSTRAINT credit_accounts_balance_check CHECK (kind = 'platform' OR balance >= 0);
            ALTER TABLE credit_journals
                ADD CONSTRAINT credit_journals_type_check CHECK (type IN ('purchase', 'award', 'use', 'refund', 'reversal', 'adjustment')),
                ADD CONSTRAINT credit_journals_reason_check CHECK (char_length(btrim(reason)) >= 3),
                ADD CONSTRAINT credit_journals_key_check CHECK (char_length(idempotency_key) >= 8),
                ADD CONSTRAINT credit_journals_reversal_check CHECK ((type = 'reversal') = (reverses_journal_id IS NOT NULL)),
                ADD CONSTRAINT credit_journals_reverses_foreign FOREIGN KEY (reverses_journal_id) REFERENCES credit_journals (id) ON DELETE RESTRICT;
            ALTER TABLE credit_entries
                ADD CONSTRAINT credit_entries_amount_check CHECK (amount <> 0);
            -- A source (for example a payment) issues a purchase only once.
            CREATE UNIQUE INDEX credit_journals_purchase_source_unique ON credit_journals (source_type, source_id) WHERE type = 'purchase';

            INSERT INTO credit_accounts (id, kind, code, balance, created_at, updated_at) VALUES
                (gen_random_uuid(), 'platform', 'credits_sold', 0, now(), now()),
                (gen_random_uuid(), 'platform', 'credits_awarded', 0, now(), now()),
                (gen_random_uuid(), 'platform', 'credits_used', 0, now(), now()),
                (gen_random_uuid(), 'platform', 'adjustments', 0, now(), now());

            -- Accounts: created with a zero balance; kind and code never change; the person link is set
            -- once and only cleared (account deletion); the balance changes only through an entry.
            -- Accounts are never deleted.
            CREATE OR REPLACE FUNCTION credit_accounts_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Credit accounts are never deleted.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    IF NEW.balance <> 0 OR (NEW.kind = 'person' AND NEW.user_id IS NULL) THEN
                        RAISE EXCEPTION 'A credit account starts empty and, for a person, with its owner.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF NEW.kind <> OLD.kind OR NEW.code IS DISTINCT FROM OLD.code OR NEW.created_at <> OLD.created_at
                   OR (NEW.user_id IS DISTINCT FROM OLD.user_id AND NEW.user_id IS NOT NULL) THEN
                    RAISE EXCEPTION 'A credit account cannot change owner or kind.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.balance <> OLD.balance AND current_setting('ytp.credit_entry', true) IS DISTINCT FROM 'on' THEN
                    RAISE EXCEPTION 'A credit balance changes only through a ledger entry.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER credit_accounts_guard BEFORE INSERT OR UPDATE OR DELETE ON credit_accounts
                FOR EACH ROW EXECUTE FUNCTION credit_accounts_guard();

            -- Writing an entry: lock the account, apply the amount, refuse a person's balance below zero,
            -- and store the balance after it. This is the only way a balance changes.
            CREATE OR REPLACE FUNCTION credit_entries_post() RETURNS trigger AS $$
            DECLARE
                acc record;
                new_balance bigint;
            BEGIN
                SELECT kind, balance INTO acc FROM credit_accounts WHERE id = NEW.account_id FOR UPDATE;
                new_balance := acc.balance + NEW.amount;
                IF acc.kind = 'person' AND new_balance < 0 THEN
                    RAISE EXCEPTION 'Not enough credits.' USING ERRCODE = 'check_violation';
                END IF;
                PERFORM set_config('ytp.credit_entry', 'on', true);
                UPDATE credit_accounts SET balance = new_balance, updated_at = now() WHERE id = NEW.account_id;
                PERFORM set_config('ytp.credit_entry', 'off', true);
                NEW.balance_after := new_balance;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER credit_entries_post BEFORE INSERT ON credit_entries
                FOR EACH ROW EXECUTE FUNCTION credit_entries_post();

            -- At commit: every journal has at least two lines and its lines add up to zero.
            CREATE OR REPLACE FUNCTION credit_journal_balanced() RETURNS trigger AS $$
            DECLARE
                j uuid := COALESCE(NEW.journal_id, NEW.id);
                n integer;
                total numeric;
            BEGIN
                SELECT count(*), COALESCE(sum(amount), 0) INTO n, total FROM credit_entries WHERE journal_id = j;
                IF n < 2 OR total <> 0 THEN
                    RAISE EXCEPTION 'A credit journal must have at least two lines that add up to zero.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql;

            CREATE OR REPLACE FUNCTION credit_journal_balanced_by_journal() RETURNS trigger AS $$
            DECLARE
                n integer;
                total numeric;
            BEGIN
                SELECT count(*), COALESCE(sum(amount), 0) INTO n, total FROM credit_entries WHERE journal_id = NEW.id;
                IF n < 2 OR total <> 0 THEN
                    RAISE EXCEPTION 'A credit journal must have at least two lines that add up to zero.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql;

            CREATE CONSTRAINT TRIGGER credit_entries_balanced AFTER INSERT ON credit_entries
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION credit_journal_balanced();
            CREATE CONSTRAINT TRIGGER credit_journals_balanced AFTER INSERT ON credit_journals
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION credit_journal_balanced_by_journal();

            -- A reversal reverses an earlier journal that is not itself a reversal.
            CREATE OR REPLACE FUNCTION credit_journals_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.reverses_journal_id IS NOT NULL AND EXISTS (
                        SELECT 1 FROM credit_journals WHERE id = NEW.reverses_journal_id AND type = 'reversal') THEN
                        RAISE EXCEPTION 'A reversal cannot be reversed.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF TG_OP = 'UPDATE' AND NEW.actor_id IS NULL AND (to_jsonb(NEW) - 'actor_id') = (to_jsonb(OLD) - 'actor_id') THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'Credit history cannot change.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER credit_journals_guard BEFORE INSERT OR UPDATE OR DELETE ON credit_journals
                FOR EACH ROW EXECUTE FUNCTION credit_journals_guard();

            CREATE OR REPLACE FUNCTION credit_entries_guard() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Credit history cannot change.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER credit_entries_guard BEFORE UPDATE OR DELETE ON credit_entries
                FOR EACH ROW EXECUTE FUNCTION credit_entries_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_entries');
        Schema::dropIfExists('credit_journals');
        Schema::dropIfExists('credit_accounts');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS credit_accounts_guard();
            DROP FUNCTION IF EXISTS credit_entries_post();
            DROP FUNCTION IF EXISTS credit_journal_balanced();
            DROP FUNCTION IF EXISTS credit_journal_balanced_by_journal();
            DROP FUNCTION IF EXISTS credit_journals_guard();
            DROP FUNCTION IF EXISTS credit_entries_guard();
        SQL);
    }
};
