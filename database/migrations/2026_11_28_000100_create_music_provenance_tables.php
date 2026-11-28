<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_roles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->constrained()->restrictOnDelete();
            $table->foreignId('credit_role_id')->constrained()->restrictOnDelete();
            $table->foreignId('recording_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('release_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->index('credit_role_id');
            $table->index('recording_id');
            $table->index('release_id');
        });

        Schema::create('metadata_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('release_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('recording_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('field', 64);
            $table->jsonb('asserted_value');
            $table->timestamps();
        });

        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('kind', 32)->nullable();
            $table->string('publisher')->nullable();
            $table->text('reference_uri')->nullable();
            $table->date('reference_date')->nullable();
            $table->timestamps();
        });

        Schema::create('evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained()->restrictOnDelete();
            $table->foreignId('credit_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('metadata_claim_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('locator', 512);
            $table->string('stance', 16);
            $table->date('observed_on')->nullable();
            $table->string('credited_as')->nullable();
            $table->string('role_as_written')->nullable();
            $table->timestamps();
            $table->index('credit_id');
            $table->index('metadata_claim_id');
        });

        Schema::create('source_rights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained()->restrictOnDelete();
            $table->string('use_scope', 32);
            $table->string('decision', 16);
            $table->text('decision_reference');
            $table->timestamp('decided_at');
            $table->timestamp('valid_until')->nullable();
            $table->timestamps();
            $table->index(['source_id', 'use_scope', 'decided_at']);
        });

        DB::statement("ALTER TABLE credit_roles ADD CONSTRAINT credit_roles_code_valid CHECK (code ~ '^[a-z][a-z0-9_]*$')");
        DB::statement("ALTER TABLE credit_roles ADD CONSTRAINT credit_roles_label_nonblank CHECK (label ~ '[^[:space:]]')");
        DB::statement('ALTER TABLE credits ADD CONSTRAINT credits_one_target CHECK (num_nonnulls(recording_id, release_id) = 1)');
        DB::statement('CREATE UNIQUE INDEX credits_recording_unique ON credits (artist_id, credit_role_id, recording_id) WHERE recording_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX credits_release_unique ON credits (artist_id, credit_role_id, release_id) WHERE release_id IS NOT NULL');
        DB::statement('CREATE INDEX credits_artist_index ON credits (artist_id)');

        DB::statement('ALTER TABLE metadata_claims ADD CONSTRAINT metadata_claims_one_target CHECK (num_nonnulls(artist_id, release_id, recording_id) = 1)');
        DB::statement(<<<'SQL'
            ALTER TABLE metadata_claims ADD CONSTRAINT metadata_claims_field_valid CHECK (
                (artist_id IS NOT NULL AND field IN ('display_name', 'kind'))
                OR (release_id IS NOT NULL AND field IN ('title', 'release_type', 'release_date'))
                OR (recording_id IS NOT NULL AND field IN ('title', 'duration_ms'))
            )
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE metadata_claims ADD CONSTRAINT metadata_claims_value_valid CHECK (
                CASE
                    WHEN field = 'duration_ms' THEN
                        CASE WHEN jsonb_typeof(asserted_value) = 'number' THEN
                            (asserted_value #>> '{}')::numeric BETWEEN 1 AND 2147483647
                            AND trunc((asserted_value #>> '{}')::numeric) = (asserted_value #>> '{}')::numeric
                        ELSE FALSE END
                    WHEN field = 'release_date' THEN
                        CASE
                            WHEN jsonb_typeof(asserted_value) <> 'object' THEN FALSE
                            WHEN NOT (jsonb_exists(asserted_value, 'year')) THEN FALSE
                            WHEN (asserted_value - ARRAY['year', 'month', 'day']) <> '{}'::jsonb THEN FALSE
                            WHEN jsonb_typeof(asserted_value->'year') <> 'number' OR (asserted_value->>'year') !~ '^[0-9]{1,4}$' THEN FALSE
                            WHEN (asserted_value->>'year')::integer NOT BETWEEN 1 AND 9999 THEN FALSE
                            WHEN jsonb_exists(asserted_value, 'month') AND (
                                jsonb_typeof(asserted_value->'month') <> 'number'
                                OR (asserted_value->>'month') !~ '^[0-9]{1,2}$'
                            ) THEN FALSE
                            WHEN jsonb_exists(asserted_value, 'month') AND (asserted_value->>'month')::integer NOT BETWEEN 1 AND 12 THEN FALSE
                            WHEN NOT (jsonb_exists(asserted_value, 'day')) THEN TRUE
                            WHEN NOT (jsonb_exists(asserted_value, 'month')) THEN FALSE
                            WHEN jsonb_typeof(asserted_value->'day') <> 'number' OR (asserted_value->>'day') !~ '^[0-9]{1,2}$' THEN FALSE
                            ELSE (asserted_value->>'day')::integer BETWEEN 1 AND EXTRACT(DAY FROM (
                                make_date((asserted_value->>'year')::integer, (asserted_value->>'month')::integer, 1)
                                + INTERVAL '1 month - 1 day'
                            ))
                        END
                    ELSE jsonb_typeof(asserted_value) = 'string'
                        AND char_length(asserted_value #>> '{}') BETWEEN 1 AND 255
                        AND (asserted_value #>> '{}') ~ '[^[:space:]]'
                        AND (field NOT IN ('kind', 'release_type') OR char_length(asserted_value #>> '{}') <= 32)
                END
            )
            SQL);
        foreach (['artist_id', 'release_id', 'recording_id'] as $target) {
            DB::statement("CREATE UNIQUE INDEX metadata_claims_{$target}_unique ON metadata_claims ({$target}, field, asserted_value) WHERE {$target} IS NOT NULL");
        }

        DB::statement("ALTER TABLE sources ADD CONSTRAINT sources_title_nonblank CHECK (title ~ '[^[:space:]]')");
        DB::statement('ALTER TABLE evidence ADD CONSTRAINT evidence_one_claim CHECK (num_nonnulls(credit_id, metadata_claim_id) = 1)');
        DB::statement("ALTER TABLE evidence ADD CONSTRAINT evidence_locator_nonblank CHECK (locator ~ '[^[:space:]]')");
        DB::statement("ALTER TABLE evidence ADD CONSTRAINT evidence_stance_valid CHECK (stance IN ('supports', 'disputes', 'mentions'))");
        DB::statement('ALTER TABLE evidence ADD CONSTRAINT evidence_credit_wording CHECK (credit_id IS NOT NULL OR (credited_as IS NULL AND role_as_written IS NULL))');
        DB::statement('CREATE UNIQUE INDEX evidence_credit_unique ON evidence (source_id, credit_id, locator, stance) WHERE credit_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX evidence_metadata_unique ON evidence (source_id, metadata_claim_id, locator, stance) WHERE metadata_claim_id IS NOT NULL');
        DB::statement('CREATE INDEX evidence_source_index ON evidence (source_id)');
        DB::statement("ALTER TABLE source_rights ADD CONSTRAINT source_rights_scope_valid CHECK (use_scope IN ('reference_metadata', 'factual_extraction', 'quotation', 'artwork'))");
        DB::statement("ALTER TABLE source_rights ADD CONSTRAINT source_rights_decision_valid CHECK (decision IN ('allowed', 'denied'))");
        DB::statement("ALTER TABLE source_rights ADD CONSTRAINT source_rights_reference_nonblank CHECK (decision_reference ~ '[^[:space:]]')");
        DB::statement('ALTER TABLE source_rights ADD CONSTRAINT source_rights_validity CHECK (valid_until IS NULL OR valid_until > decided_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('source_rights');
        Schema::dropIfExists('evidence');
        Schema::dropIfExists('sources');
        Schema::dropIfExists('metadata_claims');
        Schema::dropIfExists('credits');
        Schema::dropIfExists('credit_roles');
    }
};
