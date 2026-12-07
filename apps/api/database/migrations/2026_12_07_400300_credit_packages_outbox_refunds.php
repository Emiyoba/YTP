<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M4.4 (D-115 F2, F3, F5; M4_PLAN §M4.4): buying credits.
 *  - credit_packages and credit_package_prices: one fixed price per currency (ZMW, USD), versioned:
 *    a price is never edited, only ended and replaced, so a payment's snapshot always matches a
 *    price that existed. At most one current price per package and currency;
 *  - payment_outbox: written in the same transaction as a payment's success; processed by a queued
 *    job (and a sweep) that issues the credits once, so a success is never lost between two steps;
 *  - payment_refunds: refunds of payment errors only (F5: credits are non-refundable), requested by
 *    one person and approved by another, and provider reversals (chargebacks). The credits from the
 *    payment are taken back as far as the balance allows; any shortfall is recorded for staff.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_packages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 40)->unique();
            $table->string('name', 80);
            $table->integer('credits');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('credit_package_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('package_id')->constrained('credit_packages')->restrictOnDelete();
            $table->char('currency', 3);
            $table->bigInteger('amount');
            $table->timestampTz('valid_from')->useCurrent();
            $table->timestampTz('valid_until')->nullable();
            $table->foreignUuid('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['package_id', 'currency', 'valid_from']);
        });

        Schema::create('payment_outbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 200)->nullable();
            $table->string('outcome', 30)->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['processed_at', 'created_at']);
        });

        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('reason', 20);
            $table->string('note', 500);
            $table->bigInteger('amount');
            $table->char('currency', 3);
            $table->string('status', 10);
            $table->string('provider_refund_reference', 100)->nullable();
            $table->string('error_code', 40)->nullable();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->uuid('credit_reversal_journal_id')->nullable();
            $table->integer('credits_reversed')->default(0);
            $table->integer('credits_shortfall')->default(0);
            $table->timestampTz('settled_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index('payment_id');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE credit_packages
                ADD CONSTRAINT credit_packages_credits_check CHECK (credits > 0),
                ADD CONSTRAINT credit_packages_code_check CHECK (code ~ '^[a-z0-9][a-z0-9-]{1,39}$'),
                ADD CONSTRAINT credit_packages_name_check CHECK (char_length(btrim(name)) >= 2);
            ALTER TABLE credit_package_prices
                ADD CONSTRAINT credit_package_prices_currency_check CHECK (currency IN ('ZMW', 'USD')),
                ADD CONSTRAINT credit_package_prices_amount_check CHECK (amount > 0),
                ADD CONSTRAINT credit_package_prices_window_check CHECK (valid_until IS NULL OR valid_until >= valid_from);
            CREATE UNIQUE INDEX credit_package_prices_current_unique ON credit_package_prices (package_id, currency) WHERE valid_until IS NULL;
            ALTER TABLE payment_refunds
                ADD CONSTRAINT payment_refunds_kind_check CHECK (kind IN ('error_refund', 'provider_reversal')),
                ADD CONSTRAINT payment_refunds_reason_check CHECK (reason IN ('double_charge', 'not_delivered', 'unauthorised', 'chargeback')),
                ADD CONSTRAINT payment_refunds_kind_reason_check CHECK ((kind = 'provider_reversal') = (reason = 'chargeback')),
                ADD CONSTRAINT payment_refunds_status_check CHECK (status IN ('requested', 'rejected', 'pending', 'succeeded', 'failed')),
                ADD CONSTRAINT payment_refunds_amount_check CHECK (amount > 0),
                ADD CONSTRAINT payment_refunds_currency_check CHECK (currency IN ('ZMW', 'USD')),
                ADD CONSTRAINT payment_refunds_note_check CHECK (char_length(btrim(note)) >= 10),
                ADD CONSTRAINT payment_refunds_credits_check CHECK (credits_reversed >= 0 AND credits_shortfall >= 0),
                ADD CONSTRAINT payment_refunds_two_people_check CHECK (decided_by IS NULL OR requested_by IS NULL OR decided_by <> requested_by),
                ADD CONSTRAINT payment_refunds_decided_check CHECK ((status IN ('requested')) = (decided_at IS NULL)),
                ADD CONSTRAINT payment_refunds_settled_check CHECK ((status IN ('succeeded', 'failed')) = (settled_at IS NOT NULL));

            -- Prices are never edited: the only change is ending a current price (once). Never deleted.
            CREATE OR REPLACE FUNCTION credit_package_prices_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Prices are never deleted.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                -- Allowed: ending a current price, changing nothing else.
                IF OLD.valid_until IS NULL AND NEW.valid_until IS NOT NULL
                   AND (to_jsonb(NEW) - 'valid_until') = (to_jsonb(OLD) - 'valid_until') THEN
                    RETURN NEW;
                END IF;
                -- Allowed: clearing who set it, when that account is deleted.
                IF NEW.set_by IS NULL AND OLD.set_by IS NOT NULL
                   AND (to_jsonb(NEW) - 'set_by') = (to_jsonb(OLD) - 'set_by') THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'A price is never changed; end it and set a new one.' USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER credit_package_prices_guard BEFORE UPDATE OR DELETE ON credit_package_prices
                FOR EACH ROW EXECUTE FUNCTION credit_package_prices_guard();

            -- The outbox only records progress; a processed row never changes again. Never deleted.
            CREATE OR REPLACE FUNCTION payment_outbox_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Outbox rows are never deleted.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    IF NOT EXISTS (SELECT 1 FROM payments WHERE id = NEW.payment_id AND status = 'succeeded') THEN
                        RAISE EXCEPTION 'Only a successful payment is fulfilled.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF OLD.processed_at IS NOT NULL OR NEW.payment_id <> OLD.payment_id OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A processed outbox row cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER payment_outbox_guard BEFORE INSERT OR UPDATE OR DELETE ON payment_outbox
                FOR EACH ROW EXECUTE FUNCTION payment_outbox_guard();

            -- Refunds: an error refund starts requested (approval by another person); a provider
            -- reversal is recorded as it happened. Statuses move forward only; amounts, payment, kind
            -- and requester never change; never deleted.
            CREATE OR REPLACE FUNCTION payment_refunds_guard() RETURNS trigger AS $$
            DECLARE
                p record;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Refund records are never deleted.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    SELECT status, currency INTO p FROM payments WHERE id = NEW.payment_id;
                    IF p.status <> 'succeeded' OR p.currency <> NEW.currency THEN
                        RAISE EXCEPTION 'Only a successful payment can be refunded, in its currency.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF (NEW.kind = 'error_refund' AND NEW.status <> 'requested') OR (NEW.kind = 'provider_reversal' AND NEW.status <> 'succeeded') THEN
                        RAISE EXCEPTION 'An error refund starts requested; a provider reversal is recorded as done.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.amount > (SELECT amount FROM payments WHERE id = NEW.payment_id)
                        - COALESCE((SELECT sum(amount) FROM payment_refunds WHERE payment_id = NEW.payment_id AND status IN ('requested', 'pending', 'succeeded')), 0) THEN
                        RAISE EXCEPTION 'Refunds cannot be more than what is left of the payment.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (NEW.requested_by IS NULL AND OLD.requested_by IS NOT NULL OR NEW.decided_by IS NULL AND OLD.decided_by IS NOT NULL)
                   AND (to_jsonb(NEW) - 'requested_by' - 'decided_by') = (to_jsonb(OLD) - 'requested_by' - 'decided_by') THEN
                    RETURN NEW;
                END IF;
                IF NEW.payment_id <> OLD.payment_id OR NEW.kind <> OLD.kind OR NEW.reason <> OLD.reason OR NEW.note <> OLD.note
                   OR NEW.amount <> OLD.amount OR NEW.currency <> OLD.currency OR NEW.requested_by IS DISTINCT FROM OLD.requested_by
                   OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A refund request cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                -- A settled refund never changes, except that a succeeded one records once what was
                -- taken back from the credits.
                IF OLD.status IN ('rejected', 'succeeded', 'failed') THEN
                    IF OLD.status = 'succeeded' AND OLD.credit_reversal_journal_id IS NULL
                       AND OLD.credits_reversed = 0 AND OLD.credits_shortfall = 0
                       AND (to_jsonb(NEW) - 'updated_at' - 'credit_reversal_journal_id' - 'credits_reversed' - 'credits_shortfall')
                         = (to_jsonb(OLD) - 'updated_at' - 'credit_reversal_journal_id' - 'credits_reversed' - 'credits_shortfall') THEN
                        RETURN NEW;
                    END IF;
                    RAISE EXCEPTION 'A settled refund cannot change.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status <> OLD.status AND NOT (
                    (OLD.status = 'requested' AND NEW.status IN ('rejected', 'pending'))
                    OR (OLD.status = 'pending' AND NEW.status IN ('succeeded', 'failed'))) THEN
                    RAISE EXCEPTION 'A refund cannot move from % to %.', OLD.status, NEW.status USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER payment_refunds_guard BEFORE INSERT OR UPDATE OR DELETE ON payment_refunds
                FOR EACH ROW EXECUTE FUNCTION payment_refunds_guard();

            ALTER TABLE payment_events DROP CONSTRAINT payment_events_type_check;
            ALTER TABLE payment_events ADD CONSTRAINT payment_events_type_check CHECK (type IN ('initiated', 'gateway_response', 'gateway_error',
                'verification', 'callback', 'status_changed', 'flagged', 'ignored', 'fulfilled', 'refund_requested', 'refund_decided',
                'refund_settled', 'provider_reversal'));
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE payment_events DROP CONSTRAINT payment_events_type_check;
            ALTER TABLE payment_events ADD CONSTRAINT payment_events_type_check CHECK (type IN ('initiated', 'gateway_response', 'gateway_error',
                'verification', 'callback', 'status_changed', 'flagged', 'ignored'));
        SQL);
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payment_outbox');
        Schema::dropIfExists('credit_package_prices');
        Schema::dropIfExists('credit_packages');
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS credit_package_prices_guard();
            DROP FUNCTION IF EXISTS payment_outbox_guard();
            DROP FUNCTION IF EXISTS payment_refunds_guard();
        SQL);
    }
};
