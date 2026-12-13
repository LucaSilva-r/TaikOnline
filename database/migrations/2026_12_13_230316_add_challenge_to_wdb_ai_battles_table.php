<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('wdb_ai_challenge_songs', function (Blueprint $table): void {
            $table->string('music_id')->primary();
        });
        Schema::table('wdb_ai_battles', function (Blueprint $table) {
            $table->boolean('challenge')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('wdb_ai_battles', function (Blueprint $table) {
            $table->dropColumn('challenge');
        });
        Schema::dropIfExists('wdb_ai_challenge_songs');
    }
};
