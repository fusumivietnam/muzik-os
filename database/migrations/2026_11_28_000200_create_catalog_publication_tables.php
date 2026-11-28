<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('catalog_role', 16)->nullable();
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_catalog_role_valid CHECK (catalog_role IN ('editor', 'reviewer', 'publisher', 'owner'))");

        Schema::table('source_rights', function (Blueprint $table) {
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('supersedes_id')->nullable()->constrained('source_rights')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->unique('supersedes_id');
            $table->index('recorded_by');
        });
        DB::statement("ALTER TABLE source_rights ADD CONSTRAINT source_rights_actor_reason CHECK ((recorded_by IS NULL AND reason IS NULL AND supersedes_id IS NULL) OR (recorded_by IS NOT NULL AND reason IS NOT NULL AND reason ~ '[^[:space:]]'))");

        Schema::create('catalog_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('release_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('recording_id')->nullable()->constrained()->restrictOnDelete();
            $table->integer('revision_no');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->jsonb('payload');
            $table->char('content_sha256', 64);
            $table->timestamp('created_at');
            $table->index('created_by');
        });

        Schema::create('claim_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('metadata_claim_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 16);
            $table->text('reason');
            $table->jsonb('claim_snapshot');
            $table->jsonb('evidence_snapshot');
            $table->char('evidence_digest', 64);
            $table->timestamp('decided_at');
            $table->index(['credit_id', 'decided_at']);
            $table->index(['metadata_claim_id', 'decided_at']);
            $table->index('reviewer_id');
        });

        Schema::create('catalog_revision_verifications', function (Blueprint $table) {
            $table->foreignId('revision_id')->constrained('catalog_revisions')->restrictOnDelete();
            $table->foreignId('verification_id')->constrained('claim_verifications')->restrictOnDelete();
            $table->primary(['revision_id', 'verification_id']);
            $table->index('verification_id');
        });

        Schema::create('catalog_revision_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revision_id')->constrained('catalog_revisions')->restrictOnDelete();
            $table->integer('sequence');
            $table->string('action', 16);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->timestamp('occurred_at');
            $table->unique(['revision_id', 'sequence']);
            $table->index('actor_id');
        });

        DB::statement('ALTER TABLE catalog_revisions ADD CONSTRAINT catalog_revisions_target CHECK (num_nonnulls(artist_id, release_id, recording_id) = 1 AND revision_no > 0)');
        foreach (['artist_id', 'release_id', 'recording_id'] as $target) {
            DB::statement("CREATE UNIQUE INDEX catalog_revisions_{$target}_number ON catalog_revisions ({$target}, revision_no) WHERE {$target} IS NOT NULL");
        }
        DB::statement("ALTER TABLE catalog_revisions ADD CONSTRAINT catalog_revisions_payload CHECK (jsonb_typeof(payload) = 'object' AND octet_length(payload::text) <= 65536 AND content_sha256 ~ '^[0-9a-f]{64}$')");
        DB::statement("ALTER TABLE claim_verifications ADD CONSTRAINT claim_verifications_valid CHECK (num_nonnulls(credit_id, metadata_claim_id) = 1 AND decision IN ('accepted', 'rejected') AND reason ~ '[^[:space:]]' AND jsonb_typeof(claim_snapshot) = 'object' AND jsonb_typeof(evidence_snapshot) = 'array' AND octet_length(claim_snapshot::text) <= 65536 AND octet_length(evidence_snapshot::text) <= 262144 AND evidence_digest ~ '^[0-9a-f]{64}$')");
        DB::statement("ALTER TABLE catalog_revision_events ADD CONSTRAINT catalog_revision_events_valid CHECK (sequence > 0 AND action IN ('submitted', 'accepted', 'rejected', 'published', 'withdrawn', 'superseded') AND reason ~ '[^[:space:]]')");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION catalog_prevent_history_mutation() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Catalog history is immutable' USING ERRCODE = '23514';
            END;
            $$;
            SQL);
        foreach (['catalog_revisions', 'claim_verifications', 'catalog_revision_verifications', 'catalog_revision_events', 'source_rights'] as $table) {
            DB::statement("CREATE TRIGGER catalog_immutable BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION catalog_prevent_history_mutation()");
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION catalog_guard_manifest() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                PERFORM id FROM catalog_revisions WHERE id = NEW.revision_id FOR UPDATE;
                IF EXISTS (SELECT 1 FROM catalog_revision_events WHERE revision_id = NEW.revision_id) THEN
                    RAISE EXCEPTION 'Submitted manifest is sealed' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER catalog_manifest_insert BEFORE INSERT ON catalog_revision_verifications FOR EACH ROW EXECUTE FUNCTION catalog_guard_manifest();

            CREATE OR REPLACE FUNCTION catalog_guard_event() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE previous_action text; previous_sequence integer;
            BEGIN
                PERFORM id FROM catalog_revisions WHERE id = NEW.revision_id FOR UPDATE;
                SELECT action, sequence INTO previous_action, previous_sequence FROM catalog_revision_events
                    WHERE revision_id = NEW.revision_id ORDER BY sequence DESC LIMIT 1;
                IF NEW.sequence <> COALESCE(previous_sequence, 0) + 1 OR NOT (
                    (previous_action IS NULL AND NEW.action = 'submitted')
                    OR (previous_action = 'submitted' AND NEW.action IN ('accepted', 'rejected'))
                    OR (previous_action = 'accepted' AND NEW.action = 'published')
                    OR (previous_action = 'published' AND NEW.action IN ('withdrawn', 'superseded'))
                ) IS TRUE THEN
                    RAISE EXCEPTION 'Invalid catalog transition' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER catalog_event_insert BEFORE INSERT ON catalog_revision_events FOR EACH ROW EXECUTE FUNCTION catalog_guard_event();

            CREATE OR REPLACE FUNCTION catalog_guard_right_chain() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE predecessor source_rights%ROWTYPE;
            BEGIN
                PERFORM id FROM sources WHERE id = NEW.source_id FOR UPDATE;
                IF NEW.supersedes_id IS NOT NULL THEN
                    SELECT * INTO predecessor FROM source_rights WHERE id = NEW.supersedes_id;
                    IF NOT FOUND OR predecessor.source_id <> NEW.source_id OR predecessor.use_scope <> NEW.use_scope
                        OR predecessor.decided_at > NEW.decided_at OR predecessor.id = NEW.id THEN
                        RAISE EXCEPTION 'Invalid rights predecessor' USING ERRCODE = '23514';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER catalog_right_insert BEFORE INSERT ON source_rights FOR EACH ROW EXECUTE FUNCTION catalog_guard_right_chain();
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER catalog_right_insert ON source_rights');
        DB::statement('DROP TRIGGER catalog_immutable ON source_rights');
        Schema::dropIfExists('catalog_revision_events');
        Schema::dropIfExists('catalog_revision_verifications');
        Schema::dropIfExists('claim_verifications');
        Schema::dropIfExists('catalog_revisions');
        DB::statement('DROP FUNCTION catalog_guard_right_chain()');
        DB::statement('DROP FUNCTION catalog_guard_event()');
        DB::statement('DROP FUNCTION catalog_guard_manifest()');
        DB::statement('DROP FUNCTION catalog_prevent_history_mutation()');
        DB::statement('ALTER TABLE source_rights DROP CONSTRAINT source_rights_actor_reason');
        Schema::table('source_rights', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropConstrainedForeignId('supersedes_id');
            $table->dropColumn('reason');
        });
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_catalog_role_valid');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('catalog_role');
        });
    }
};
