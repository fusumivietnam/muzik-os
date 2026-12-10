<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION catalog_listening_links_shape(value jsonb) RETURNS boolean
            LANGUAGE plpgsql IMMUTABLE STRICT AS $$
            DECLARE
                item jsonb;
                seen text[] := ARRAY[]::text[];
                key text;
            BEGIN
                IF jsonb_typeof(value) <> 'array' OR octet_length(value::text) > 1800 THEN
                    RETURN false;
                END IF;
                IF jsonb_array_length(value) NOT BETWEEN 1 AND 8 THEN
                    RETURN false;
                END IF;
                FOR item IN SELECT * FROM jsonb_array_elements(value) LOOP
                    IF jsonb_typeof(item) <> 'object' THEN
                        RETURN false;
                    END IF;
                    IF NOT (item ?& ARRAY['provider', 'url', 'provider_target_id'])
                        OR (item - ARRAY['provider', 'url', 'provider_target_id']) <> '{}'::jsonb
                        OR jsonb_typeof(item->'provider') <> 'string'
                        OR jsonb_typeof(item->'url') <> 'string'
                        OR jsonb_typeof(item->'provider_target_id') <> 'string'
                        OR item->>'provider' !~ '^[a-z][a-z0-9_]{0,31}$'
                        OR item->>'provider_target_id' !~ '^[A-Za-z0-9_-]{1,128}$'
                        OR item->>'url' !~ '^https://[A-Za-z0-9._/-]+$'
                        OR char_length(item->>'url') > 512 THEN
                        RETURN false;
                    END IF;
                    key := (item->>'provider') || ':' || (item->>'provider_target_id');
                    IF key = ANY(seen) THEN
                        RETURN false;
                    END IF;
                    seen := array_append(seen, key);
                END LOOP;
                RETURN true;
            END;
            $$;
            SQL);
        $this->dropConstraints();
        DB::statement(<<<'SQL'
            ALTER TABLE metadata_claims ADD CONSTRAINT metadata_claims_field_valid CHECK (
                (artist_id IS NOT NULL AND field IN ('display_name', 'kind'))
                OR (release_id IS NOT NULL AND field IN ('title', 'release_type', 'release_date', 'listening_links'))
                OR (recording_id IS NOT NULL AND field IN ('title', 'duration_ms', 'listening_links'))
            )
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE metadata_claims ADD CONSTRAINT metadata_claims_value_valid CHECK (
                CASE
                    WHEN field = 'listening_links' THEN catalog_listening_links_shape(asserted_value)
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
        DB::statement("ALTER TABLE source_rights ADD CONSTRAINT source_rights_scope_valid CHECK (use_scope IN ('reference_metadata', 'factual_extraction', 'quotation', 'artwork', 'external_link'))");
    }

    private function dropConstraints(): void
    {
        DB::statement('ALTER TABLE metadata_claims DROP CONSTRAINT metadata_claims_field_valid, DROP CONSTRAINT metadata_claims_value_valid');
        DB::statement('ALTER TABLE source_rights DROP CONSTRAINT source_rights_scope_valid');
    }

    public function down(): void
    {
        if (DB::table('metadata_claims')->where('field', 'listening_links')->exists()
            || DB::table('source_rights')->where('use_scope', 'external_link')->exists()) {
            throw new RuntimeException('Listening history exists; destructive rollback refused.');
        }
        $this->dropConstraints();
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
        DB::statement("ALTER TABLE source_rights ADD CONSTRAINT source_rights_scope_valid CHECK (use_scope IN ('reference_metadata', 'factual_extraction', 'quotation', 'artwork'))");
        DB::statement('DROP FUNCTION catalog_listening_links_shape(jsonb)');
    }
};
