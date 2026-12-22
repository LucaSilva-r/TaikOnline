<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The community chart repository (every official song as a TJA), ranked: a song is one of its files, a slot one difficulty of
 * it. community edits its files, so a slot has had many charts (hashes); all of them share the slot's board.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wdb_community_songs', function (Blueprint $table) {
            $table->id();
            // Where the file is now (it is renamed with the song's identity kept); null once another file took a removed one's place.
            $table->string('path', 1024)->nullable()->unique();
            $table->string('title')->nullable();
            $table->string('subtitle')->nullable();
            $table->string('title_en')->nullable();
            $table->string('subtitle_en')->nullable();
            // The Namco song it is a chart of (wdb_songs.song_key); null: a song of its own.
            $table->string('song_key', 600)->nullable()->index();
            $table->boolean('linked_by_hand')->default(false);
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('wdb_community_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wdb_community_song_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('course');
            // The file's chart now: the slot's board goes by it.
            $table->foreignId('wdb_chart_id')->nullable()->constrained()->nullOnDelete();
            // The file's chart now has this many notes, which the game's does not: it is not ranked, wdb_chart_id is an older right one.
            $table->unsignedInteger('refused_note_count')->nullable();
            $table->timestamps();
            $table->unique(['wdb_community_song_id', 'course']);
        });
        Schema::table('wdb_charts', function (Blueprint $table) {
            $table->foreignId('community_slot_id')->nullable()->index()->constrained('wdb_community_slots')->nullOnDelete();
            $table->unsignedInteger('note_count')->nullable();
            $table->char('note_pattern', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wdb_charts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('community_slot_id');
            $table->dropColumn(['note_count', 'note_pattern']);
        });
        Schema::dropIfExists('wdb_community_slots');
        Schema::dropIfExists('wdb_community_songs');
    }
};
