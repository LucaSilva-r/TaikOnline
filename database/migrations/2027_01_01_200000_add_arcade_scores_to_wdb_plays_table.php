<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The score by each game's own rules, as the client sent it (not rescored). Null until it does.
        Schema::table('wdb_plays', function (Blueprint $table): void {
            $table->unsignedInteger('score_green')->nullable();
            $table->unsignedInteger('score_nijiiro')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('wdb_plays', fn (Blueprint $table) => $table->dropColumn(['score_green', 'score_nijiiro']));
    }
};
