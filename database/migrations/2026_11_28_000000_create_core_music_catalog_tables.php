<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artists', function (Blueprint $table) {
            $table->id();
            $table->string('display_name');
            $table->string('kind', 32)->nullable();
            $table->timestamps();
        });

        Schema::create('artist_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['artist_id', 'name']);
        });

        Schema::create('releases', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('release_type', 32)->nullable();
            $table->smallInteger('release_year')->nullable();
            $table->smallInteger('release_month')->nullable();
            $table->smallInteger('release_day')->nullable();
            $table->timestamps();
        });

        Schema::create('recordings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->integer('duration_ms')->nullable();
            $table->timestamps();
        });

        Schema::create('tracks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->restrictOnDelete();
            $table->foreignId('recording_id')->constrained()->restrictOnDelete();
            $table->integer('medium_no')->default(1);
            $table->integer('position');
            $table->string('display_title')->nullable();
            $table->timestamps();
            $table->unique(['release_id', 'medium_no', 'position']);
            $table->index('recording_id');
        });

        Schema::create('artist_release', function (Blueprint $table) {
            $table->foreignId('artist_id')->constrained()->restrictOnDelete();
            $table->foreignId('release_id')->constrained()->restrictOnDelete();
            $table->integer('position');
            $table->timestamps();
            $table->primary(['artist_id', 'release_id']);
            $table->unique(['release_id', 'position']);
        });

        Schema::create('artist_recording', function (Blueprint $table) {
            $table->foreignId('artist_id')->constrained()->restrictOnDelete();
            $table->foreignId('recording_id')->constrained()->restrictOnDelete();
            $table->integer('position');
            $table->timestamps();
            $table->primary(['artist_id', 'recording_id']);
            $table->unique(['recording_id', 'position']);
        });

        DB::statement("ALTER TABLE artists ADD CONSTRAINT artists_display_name_nonblank CHECK (display_name ~ '[^[:space:]]')");
        DB::statement("ALTER TABLE artist_aliases ADD CONSTRAINT artist_aliases_name_nonblank CHECK (name ~ '[^[:space:]]')");
        DB::statement("ALTER TABLE releases ADD CONSTRAINT releases_title_nonblank CHECK (title ~ '[^[:space:]]')");
        DB::statement("ALTER TABLE recordings ADD CONSTRAINT recordings_title_nonblank CHECK (title ~ '[^[:space:]]')");
        DB::statement("ALTER TABLE tracks ADD CONSTRAINT tracks_display_title_nonblank CHECK (display_title IS NULL OR display_title ~ '[^[:space:]]')");
        DB::statement('ALTER TABLE recordings ADD CONSTRAINT recordings_duration_positive CHECK (duration_ms > 0)');
        DB::statement('ALTER TABLE tracks ADD CONSTRAINT tracks_positions_positive CHECK (medium_no > 0 AND position > 0)');
        DB::statement('ALTER TABLE artist_release ADD CONSTRAINT artist_release_position_positive CHECK (position > 0)');
        DB::statement('ALTER TABLE artist_recording ADD CONSTRAINT artist_recording_position_positive CHECK (position > 0)');
        DB::statement(<<<'SQL'
            ALTER TABLE releases ADD CONSTRAINT releases_date_valid CHECK (
                (release_year IS NULL OR release_year BETWEEN 1 AND 9999)
                AND (release_month IS NULL OR (release_year IS NOT NULL AND release_month BETWEEN 1 AND 12))
                AND CASE
                    WHEN release_day IS NULL THEN TRUE
                    WHEN release_year IS NULL OR release_month IS NULL THEN FALSE
                    WHEN release_year NOT BETWEEN 1 AND 9999 OR release_month NOT BETWEEN 1 AND 12 THEN FALSE
                    ELSE release_day BETWEEN 1 AND EXTRACT(DAY FROM (
                        make_date(release_year, release_month, 1) + INTERVAL '1 month - 1 day'
                    ))
                END
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('artist_recording');
        Schema::dropIfExists('artist_release');
        Schema::dropIfExists('tracks');
        Schema::dropIfExists('recordings');
        Schema::dropIfExists('releases');
        Schema::dropIfExists('artist_aliases');
        Schema::dropIfExists('artists');
    }
};
