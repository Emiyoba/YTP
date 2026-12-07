<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M4.8 (M4_8_PLAN §2B, D-124): packages and prices screen.
 *  - credit_price_requests: a new package or a change of name, prices or putting back on sale,
 *    requested by one person and approved by another (two-person control, F7, P1). Each request
 *    records the current prices it was made against, so an approval after someone else's change is
 *    refused (no lost updates). Approval creates the package or new prices at once (P6);
 *  - credit_packages: the code and the number of credits never change once the package exists (P3),
 *    and packages are never deleted. Prices keep their M4.4 guard (never edited, never deleted).
 * The permission credits.prices.manage is in config/rbac.php (synced by RbacSeeder).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_price_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 12);
            $table->foreignUuid('package_id')->nullable()->constrained('credit_packages')->restrictOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('name', 80)->nullable();
            $table->integer('credits')->nullable();
            $table->bigInteger('zmw_amount')->nullable();
            $table->bigInteger('usd_amount')->nullable();
            $table->boolean('put_on_sale')->default(false);
            $table->string('note', 500);
            $table->string('status', 10);
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignUuid('base_zmw_price_id')->nullable()->constrained('credit_package_prices')->restrictOnDelete();
            $table->foreignUuid('base_usd_price_id')->nullable()->constrained('credit_package_prices')->restrictOnDelete();
            $table->foreignUuid('new_zmw_price_id')->nullable()->unique()->constrained('credit_package_prices')->restrictOnDelete();
            $table->foreignUuid('new_usd_price_id')->nullable()->unique()->constrained('credit_package_prices')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index('package_id');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE credit_price_requests
                ADD CONSTRAINT credit_price_requests_kind_check CHECK (kind IN ('new_package', 'change')),
                ADD CONSTRAINT credit_price_requests_status_check CHECK (status IN ('requested', 'approved', 'rejected', 'cancelled')),
                ADD CONSTRAINT credit_price_requests_note_check CHECK (char_length(btrim(note)) >= 10),
                ADD CONSTRAINT credit_price_requests_amounts_check CHECK (
                    (zmw_amount IS NULL OR zmw_amount BETWEEN 1 AND 10000000)
                    AND (usd_amount IS NULL OR usd_amount BETWEEN 1 AND 10000000)),
                ADD CONSTRAINT credit_price_requests_code_check CHECK (code IS NULL OR code ~ '^[a-z0-9][a-z0-9-]{1,39}$'),
                ADD CONSTRAINT credit_price_requests_name_check CHECK (name IS NULL OR char_length(btrim(name)) >= 2),
                -- A new package names everything and is sellable in both currencies; a change names its
                -- package, never the code or credits (P3), and changes at least one thing.
                ADD CONSTRAINT credit_price_requests_shape_check CHECK (
                    (kind = 'new_package' AND code IS NOT NULL AND name IS NOT NULL AND credits BETWEEN 1 AND 1000000
                        AND zmw_amount IS NOT NULL AND usd_amount IS NOT NULL
                        AND base_zmw_price_id IS NULL AND base_usd_price_id IS NULL)
                    OR (kind = 'change' AND package_id IS NOT NULL AND code IS NULL AND credits IS NULL
                        AND (name IS NOT NULL OR zmw_amount IS NOT NULL OR usd_amount IS NOT NULL OR put_on_sale))),
                -- Two people; cancelling is the one decision the requester makes.
                ADD CONSTRAINT credit_price_requests_two_people_check CHECK (status = 'cancelled' OR decided_by IS NULL OR requested_by IS NULL OR decided_by <> requested_by),
                ADD CONSTRAINT credit_price_requests_decided_check CHECK ((status = 'requested') = (decided_at IS NULL)),
                -- An approved request points at what it created; nothing else does.
                ADD CONSTRAINT credit_price_requests_result_check CHECK (
                    (status = 'approved' AND package_id IS NOT NULL
                        AND (zmw_amount IS NULL) = (new_zmw_price_id IS NULL)
                        AND (usd_amount IS NULL) = (new_usd_price_id IS NULL))
                    OR (status <> 'approved' AND new_zmw_price_id IS NULL AND new_usd_price_id IS NULL
                        AND (kind = 'change' OR package_id IS NULL)));

            -- A request moves once, from requested to a decision; what was asked never changes; never deleted.
            CREATE OR REPLACE FUNCTION credit_price_requests_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Price requests are never deleted.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'requested' OR NEW.requested_by IS NULL THEN
                        RAISE EXCEPTION 'A price request starts requested, by a person.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                -- Allowed: clearing a deleted account from the record.
                IF (to_jsonb(NEW) - 'requested_by' - 'decided_by') = (to_jsonb(OLD) - 'requested_by' - 'decided_by')
                   AND (NEW.requested_by IS NULL OR NEW.requested_by = OLD.requested_by)
                   AND (NEW.decided_by IS NULL OR NEW.decided_by = OLD.decided_by) THEN
                    RETURN NEW;
                END IF;
                IF OLD.status <> 'requested' OR NEW.status = 'requested'
                   OR NEW.kind <> OLD.kind OR NEW.code IS DISTINCT FROM OLD.code OR NEW.name IS DISTINCT FROM OLD.name
                   OR NEW.credits IS DISTINCT FROM OLD.credits
                   OR NEW.zmw_amount IS DISTINCT FROM OLD.zmw_amount OR NEW.usd_amount IS DISTINCT FROM OLD.usd_amount
                   OR NEW.put_on_sale <> OLD.put_on_sale OR NEW.note <> OLD.note
                   OR NEW.base_zmw_price_id IS DISTINCT FROM OLD.base_zmw_price_id
                   OR NEW.base_usd_price_id IS DISTINCT FROM OLD.base_usd_price_id
                   OR NEW.requested_by IS DISTINCT FROM OLD.requested_by OR NEW.created_at <> OLD.created_at
                   -- The package is set once: on approval of a new package.
                   OR (OLD.package_id IS NOT NULL AND NEW.package_id IS DISTINCT FROM OLD.package_id) THEN
                    RAISE EXCEPTION 'A price request is decided once and never changed.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.status = 'cancelled' AND NEW.decided_by IS DISTINCT FROM OLD.requested_by THEN
                    RAISE EXCEPTION 'Only the requester cancels a request.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER credit_price_requests_guard BEFORE INSERT OR UPDATE OR DELETE ON credit_price_requests
                FOR EACH ROW EXECUTE FUNCTION credit_price_requests_guard();

            -- P3: a package's code and number of credits never change, so "50 credits" means 50 in
            -- every payment ever made. Name and on-sale may change. Packages are never deleted.
            CREATE OR REPLACE FUNCTION credit_packages_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Packages are never deleted; take them off sale.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                IF NEW.code <> OLD.code OR NEW.credits <> OLD.credits OR NEW.created_at <> OLD.created_at THEN
                    RAISE EXCEPTION 'A package''s code and credits never change; create a new package.' USING ERRCODE = 'insufficient_privilege';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER credit_packages_guard BEFORE UPDATE OR DELETE ON credit_packages
                FOR EACH ROW EXECUTE FUNCTION credit_packages_guard();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_price_requests');
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS credit_packages_guard ON credit_packages;
            DROP FUNCTION IF EXISTS credit_packages_guard();
            DROP FUNCTION IF EXISTS credit_price_requests_guard();
        SQL);
    }
};
