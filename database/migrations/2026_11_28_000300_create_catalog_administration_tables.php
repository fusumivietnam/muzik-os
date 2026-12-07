<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->unique(['id', 'release_id']);
        });
        Schema::create('relationship_claims', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 24);
            $table->foreignId('artist_alias_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('billed_artist_id')->nullable()->constrained('artists')->restrictOnDelete();
            $table->foreignId('release_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('recording_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('track_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('asserted_alias')->nullable();
            $table->integer('asserted_position')->nullable();
            $table->integer('asserted_medium_no')->nullable();
            $table->foreignId('asserted_recording_id')->nullable()->constrained('recordings')->restrictOnDelete();
            $table->string('asserted_display_title')->nullable();
            $table->timestamps();
            $table->foreign(['track_id', 'release_id'])->references(['id', 'release_id'])->on('tracks')->restrictOnDelete();
            $table->foreign(['billed_artist_id', 'release_id'])->references(['artist_id', 'release_id'])->on('artist_release')->restrictOnDelete();
            $table->foreign(['billed_artist_id', 'recording_id'])->references(['artist_id', 'recording_id'])->on('artist_recording')->restrictOnDelete();
            foreach (['artist_alias_id', 'billed_artist_id', 'release_id', 'recording_id', 'track_id', 'asserted_recording_id'] as $column) {
                $table->index($column);
            }
        });
        DB::statement(<<<'SQL'
            ALTER TABLE relationship_claims ADD CONSTRAINT relationship_claims_shape CHECK ((
                (kind = 'alias' AND artist_alias_id IS NOT NULL AND asserted_alias ~ '[^[:space:]]'
                    AND num_nonnulls(billed_artist_id, release_id, recording_id, track_id, asserted_position, asserted_medium_no, asserted_recording_id, asserted_display_title) = 0)
                OR (kind = 'release_billing' AND billed_artist_id IS NOT NULL AND release_id IS NOT NULL AND asserted_position > 0
                    AND num_nonnulls(artist_alias_id, recording_id, track_id, asserted_alias, asserted_medium_no, asserted_recording_id, asserted_display_title) = 0)
                OR (kind = 'recording_billing' AND billed_artist_id IS NOT NULL AND recording_id IS NOT NULL AND asserted_position > 0
                    AND num_nonnulls(artist_alias_id, release_id, track_id, asserted_alias, asserted_medium_no, asserted_recording_id, asserted_display_title) = 0)
                OR (kind = 'track_placement' AND track_id IS NOT NULL AND release_id IS NOT NULL AND asserted_recording_id IS NOT NULL
                    AND asserted_position > 0 AND asserted_medium_no > 0 AND (asserted_display_title IS NULL OR asserted_display_title ~ '[^[:space:]]')
                    AND num_nonnulls(artist_alias_id, billed_artist_id, recording_id, asserted_alias) = 0)
            ) IS TRUE)
            SQL);
        DB::statement('CREATE UNIQUE INDEX relationship_claims_exact ON relationship_claims (kind, artist_alias_id, billed_artist_id, release_id, recording_id, track_id, asserted_alias, asserted_position, asserted_medium_no, asserted_recording_id, asserted_display_title) NULLS NOT DISTINCT');
        Schema::create('catalog_mutation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('release_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('recording_id')->nullable()->constrained()->restrictOnDelete();
            $table->bigInteger('sequence');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 32);
            $table->text('reason');
            $table->jsonb('before_snapshot');
            $table->jsonb('after_snapshot');
            $table->timestamp('occurred_at');
            $table->index('actor_id');
        });
        DB::statement("ALTER TABLE catalog_mutation_events ADD CONSTRAINT catalog_mutation_events_valid CHECK (num_nonnulls(artist_id, release_id, recording_id) = 1 AND sequence > 0 AND action IN ('create', 'update', 'alias_add', 'billing_add', 'billing_reorder', 'track_add', 'track_update', 'track_reorder', 'claim_add', 'evidence_add', 'credit_add') AND reason ~ '[^[:space:]]' AND char_length(reason) <= 4000 AND jsonb_typeof(before_snapshot) = 'object' AND jsonb_typeof(after_snapshot) = 'object' AND octet_length(before_snapshot::text) <= 65536 AND octet_length(after_snapshot::text) <= 65536)");
        foreach (['artist_id', 'release_id', 'recording_id'] as $target) {
            DB::statement("CREATE UNIQUE INDEX catalog_mutation_events_{$target}_sequence ON catalog_mutation_events ({$target}, sequence) WHERE {$target} IS NOT NULL");
        }
        foreach (['evidence', 'claim_verifications'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('relationship_claim_id')->nullable()->constrained()->restrictOnDelete();
                $table->index('relationship_claim_id');
            });
        }
        DB::statement('ALTER TABLE evidence DROP CONSTRAINT evidence_one_claim, ADD CONSTRAINT evidence_one_claim CHECK (num_nonnulls(credit_id, metadata_claim_id, relationship_claim_id) = 1)');
        DB::statement('CREATE UNIQUE INDEX evidence_relationship_unique ON evidence (source_id, relationship_claim_id, locator, stance) WHERE relationship_claim_id IS NOT NULL');
        $this->verificationConstraint(true);
        DB::statement('CREATE INDEX claim_verifications_relationship_date ON claim_verifications (relationship_claim_id, decided_at)');
        foreach (['relationship_claims', 'catalog_mutation_events'] as $name) {
            DB::statement("CREATE TRIGGER catalog_immutable BEFORE UPDATE OR DELETE ON {$name} FOR EACH ROW EXECUTE FUNCTION catalog_prevent_history_mutation()");
        }
    }

    private function verificationConstraint(bool $expanded): void
    {
        $targets = $expanded ? 'credit_id, metadata_claim_id, relationship_claim_id' : 'credit_id, metadata_claim_id';
        DB::statement("ALTER TABLE claim_verifications DROP CONSTRAINT claim_verifications_valid, ADD CONSTRAINT claim_verifications_valid CHECK (num_nonnulls({$targets}) = 1 AND decision IN ('accepted', 'rejected') AND reason ~ '[^[:space:]]' AND jsonb_typeof(claim_snapshot) = 'object' AND jsonb_typeof(evidence_snapshot) = 'array' AND octet_length(claim_snapshot::text) <= 65536 AND octet_length(evidence_snapshot::text) <= 262144 AND evidence_digest ~ '^[0-9a-f]{64}$')");
    }

    public function down(): void
    {
        $this->verificationConstraint(false);
        DB::statement('ALTER TABLE evidence DROP CONSTRAINT evidence_one_claim, ADD CONSTRAINT evidence_one_claim CHECK (num_nonnulls(credit_id, metadata_claim_id) = 1)');
        foreach (['evidence', 'claim_verifications'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('relationship_claim_id');
            });
        }
        Schema::dropIfExists('catalog_mutation_events');
        Schema::dropIfExists('relationship_claims');
        Schema::table('tracks', function (Blueprint $table) {
            $table->dropUnique(['id', 'release_id']);
        });
    }
};
