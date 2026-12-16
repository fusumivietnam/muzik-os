<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('correction_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submitted_revision_id')->constrained('catalog_revisions')->restrictOnDelete();
            $table->string('category', 32);
            $table->jsonb('proposed_value')->nullable();
            $table->text('explanation');
            $table->text('evidence_reference')->nullable();
            $table->timestampTz('submitted_at');
            $table->index(['submitted_at', 'id']);
            $table->index(['submitted_revision_id', 'id']);
        });

        Schema::create('correction_review_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->unique()->constrained('correction_proposals')->restrictOnDelete();
            $table->smallInteger('sequence');
            $table->string('decision', 16);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->foreignId('reviewed_revision_id')->nullable()->constrained('catalog_revisions')->restrictOnDelete();
            $table->timestampTz('occurred_at');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE correction_proposals ADD CONSTRAINT correction_proposals_text CHECK (
                char_length(explanation) BETWEEN 1 AND 2000 AND explanation ~ '[^[:space:]]'
                AND (evidence_reference IS NULL OR (char_length(evidence_reference) BETWEEN 1 AND 1000 AND evidence_reference ~ '[^[:space:]]'))
            );
            CREATE OR REPLACE FUNCTION correction_value_valid(category text, value jsonb) RETURNS boolean
            LANGUAGE plpgsql IMMUTABLE AS $$
            DECLARE y integer; m integer; d integer;
            BEGIN
                IF category IN ('alias_context', 'billing_context', 'track_context', 'credit_context', 'listening_context', 'other_context') THEN
                    RETURN value IS NULL;
                END IF;
                IF value IS NULL OR octet_length(value::text) > 2048 THEN RETURN false; END IF;
                IF category IN ('display_name', 'title', 'kind', 'release_type') THEN
                    RETURN jsonb_typeof(value) = 'string'
                        AND char_length(value #>> '{}') BETWEEN 1 AND CASE WHEN category IN ('kind', 'release_type') THEN 32 ELSE 255 END
                        AND (value #>> '{}') ~ '[^[:space:]]';
                ELSIF category = 'duration_ms' THEN
                    RETURN jsonb_typeof(value) = 'number' AND value::text ~ '^[1-9][0-9]{0,9}$'
                        AND (value::text)::numeric BETWEEN 1 AND 2147483647;
                ELSIF category = 'release_date' THEN
                    IF jsonb_typeof(value) <> 'object' OR value - ARRAY['year', 'month', 'day'] <> '{}'::jsonb
                        OR NOT (value ? 'year') OR jsonb_typeof(value->'year') <> 'number'
                        OR (value->>'year') !~ '^[1-9][0-9]{0,3}$' THEN RETURN false; END IF;
                    y := (value->>'year')::integer;
                    IF value ? 'month' THEN
                        IF jsonb_typeof(value->'month') <> 'number' OR (value->>'month') !~ '^[1-9][0-9]?$' THEN RETURN false; END IF;
                        m := (value->>'month')::integer;
                        IF m NOT BETWEEN 1 AND 12 THEN RETURN false; END IF;
                    END IF;
                    IF value ? 'day' THEN
                        IF m IS NULL OR jsonb_typeof(value->'day') <> 'number' OR (value->>'day') !~ '^[1-9][0-9]?$' THEN RETURN false; END IF;
                        d := (value->>'day')::integer;
                        PERFORM make_date(y, m, d);
                    END IF;
                    RETURN true;
                END IF;
                RETURN false;
            EXCEPTION WHEN datetime_field_overflow THEN
                RETURN false;
            END;
            $$;
            ALTER TABLE correction_proposals ADD CONSTRAINT correction_proposals_value CHECK (correction_value_valid(category, proposed_value) IS TRUE);
            ALTER TABLE correction_review_events ADD CONSTRAINT correction_review_events_valid CHECK (
                sequence = 1 AND decision IN ('accepted', 'rejected')
                AND char_length(reason) BETWEEN 1 AND 2000 AND reason ~ '[^[:space:]]'
                AND (decision <> 'accepted' OR reviewed_revision_id IS NOT NULL)
            );
            CREATE TRIGGER catalog_immutable BEFORE UPDATE OR DELETE ON correction_proposals
                FOR EACH ROW EXECUTE FUNCTION catalog_prevent_history_mutation();
            CREATE TRIGGER catalog_immutable BEFORE UPDATE OR DELETE ON correction_review_events
                FOR EACH ROW EXECUTE FUNCTION catalog_prevent_history_mutation();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('correction_proposals')->exists() || DB::table('correction_review_events')->exists()) {
            throw new RuntimeException('Correction history must not be deleted by rollback.');
        }

        Schema::dropIfExists('correction_review_events');
        Schema::dropIfExists('correction_proposals');
        DB::statement('DROP FUNCTION correction_value_valid(text, jsonb)');
    }
};
