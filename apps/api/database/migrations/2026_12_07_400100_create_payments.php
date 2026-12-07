<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M4.2 (D-115, M4_PLAN §M4.2): the payments ledger.
 *  - payments: one request to collect money, with its current status. Amounts are whole minor units
 *    in ZMW or USD (D-012, F2). Only a pending payment moves, to a final status, and a final payment
 *    never changes. A mismatch between what the provider confirmed and what was asked for flags the
 *    payment (it stays pending and issues nothing) for staff;
 *  - payment_events: the append-only history (YTP actions, provider answers, callbacks), with each
 *    provider event recorded once;
 *  - neither table allows deletes. When an account is deleted, the person's link is cleared and the
 *    financial record is kept (F13).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 24)->unique();
            $table->string('purpose', 30);
            $table->bigInteger('amount');
            $table->char('currency', 3);
            $table->string('provider', 30);
            $table->string('provider_reference', 100)->nullable();
            $table->string('status', 10)->default('pending');
            $table->string('idempotency_key', 100);
            $table->string('error_code', 40)->nullable();
            $table->string('flag_reason', 40)->nullable();
            $table->timestampTz('flagged_at')->nullable();
            // What was bought, fixed at the time (for example the credit package and its credits, M4.4).
            $table->jsonb('details')->default('{}');
            $table->timestampTz('expires_at');
            $table->timestampTz('succeeded_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampTz('expired_at')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'purpose', 'idempotency_key']);
            $table->unique(['provider', 'provider_reference']);
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('to_status', 10)->nullable();
            $table->string('provider', 30);
            $table->string('provider_event_id', 100)->nullable();
            // Only the fields needed to reconstruct what happened: never full provider payloads.
            $table->jsonb('data')->default('{}');
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['provider', 'provider_event_id']);
            $table->index(['payment_id', 'created_at']);
        });

        DB::unprepared(<<<'SQL'
            -- Payment reference numbers. Owned by the payments table, so it goes with the table.
            CREATE SEQUENCE IF NOT EXISTS payment_reference_seq START 1;
            ALTER SEQUENCE payment_reference_seq OWNED BY payments.reference;

            ALTER TABLE payments
                ADD CONSTRAINT payments_status_check CHECK (status IN ('pending', 'succeeded', 'failed', 'cancelled', 'expired')),
                ADD CONSTRAINT payments_purpose_check CHECK (purpose IN ('credit_purchase')),
                ADD CONSTRAINT payments_amount_check CHECK (amount > 0),
                ADD CONSTRAINT payments_currency_check CHECK (currency IN ('ZMW', 'USD')),
                ADD CONSTRAINT payments_reference_check CHECK (reference ~ '^YTP-PAY-[0-9]{4}-[0-9]{6,}$'),
                ADD CONSTRAINT payments_key_check CHECK (char_length(idempotency_key) BETWEEN 8 AND 100),
                ADD CONSTRAINT payments_details_check CHECK (jsonb_typeof(details) = 'object'),
                ADD CONSTRAINT payments_flag_check CHECK ((flagged_at IS NULL) = (flag_reason IS NULL)),
                ADD CONSTRAINT payments_succeeded_check CHECK ((status = 'succeeded') = (succeeded_at IS NOT NULL)),
                ADD CONSTRAINT payments_failed_check CHECK ((status = 'failed') = (failed_at IS NOT NULL)),
                ADD CONSTRAINT payments_cancelled_check CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL)),
                ADD CONSTRAINT payments_expired_check CHECK ((status = 'expired') = (expired_at IS NOT NULL));
            ALTER TABLE payment_events
                ADD CONSTRAINT payment_events_type_check CHECK (type IN ('initiated', 'gateway_response', 'gateway_error',
                    'verification', 'callback', 'status_changed', 'flagged', 'ignored')),
                ADD CONSTRAINT payment_events_status_check CHECK (to_status IS NULL OR to_status IN ('succeeded', 'failed', 'cancelled', 'expired')),
                ADD CONSTRAINT payment_events_status_type_check CHECK ((type = 'status_changed') = (to_status IS NOT NULL)),
                ADD CONSTRAINT payment_events_data_check CHECK (jsonb_typeof(data) = 'object');

            -- A payment starts pending and unflagged. Afterwards its identity, amount and purchase never
            -- change; the provider reference is set once; only pending moves, to a final status, and a
            -- final payment never changes. The one change always allowed clears the person's link
            -- (account deletion, F13). Payments are never deleted.
            CREATE OR REPLACE FUNCTION payments_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Payments are never deleted.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'pending' OR NEW.flagged_at IS NOT NULL OR NEW.user_id IS NULL THEN
                        RAISE EXCEPTION 'A new payment starts pending, unflagged and with its owner.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                IF NEW.user_id IS NULL AND OLD.user_id IS NOT NULL
                   AND (to_jsonb(NEW) - 'user_id' - 'updated_at') = (to_jsonb(OLD) - 'user_id' - 'updated_at') THEN
                    RETURN NEW;
                END IF;
                IF NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.reference <> OLD.reference OR NEW.purpose <> OLD.purpose
                   OR NEW.amount <> OLD.amount OR NEW.currency <> OLD.currency OR NEW.provider <> OLD.provider
                   OR NEW.idempotency_key <> OLD.idempotency_key OR NEW.details <> OLD.details
                   OR NEW.expires_at <> OLD.expires_at OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A payment''s details cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF OLD.provider_reference IS NOT NULL AND NEW.provider_reference IS DISTINCT FROM OLD.provider_reference THEN
                    RAISE EXCEPTION 'A payment''s provider reference is set once.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF OLD.status <> 'pending' AND (to_jsonb(NEW) - 'updated_at') <> (to_jsonb(OLD) - 'updated_at') THEN
                    RAISE EXCEPTION 'A % payment cannot change.', OLD.status USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status <> OLD.status AND NEW.status = 'pending' THEN
                    RAISE EXCEPTION 'A payment cannot move back to pending.' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.flagged_at IS NOT NULL AND (NEW.flagged_at IS DISTINCT FROM OLD.flagged_at OR NEW.flag_reason IS DISTINCT FROM OLD.flag_reason) THEN
                    RAISE EXCEPTION 'A payment''s flag cannot be changed or removed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER payments_guard BEFORE INSERT OR UPDATE OR DELETE ON payments
                FOR EACH ROW EXECUTE FUNCTION payments_guard();

            -- History is append-only. The one update allowed clears the actor (a deleted account).
            CREATE OR REPLACE FUNCTION payment_events_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.actor_id IS NULL
                   AND (to_jsonb(NEW) - 'actor_id') = (to_jsonb(OLD) - 'actor_id') THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'Payment history cannot change.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER payment_events_guard BEFORE UPDATE OR DELETE ON payment_events
                FOR EACH ROW EXECUTE FUNCTION payment_events_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS payments_guard();
            DROP FUNCTION IF EXISTS payment_events_guard();
            DROP SEQUENCE IF EXISTS payment_reference_seq;
        SQL);
    }
};
