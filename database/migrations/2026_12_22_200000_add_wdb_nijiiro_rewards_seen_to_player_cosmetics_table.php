<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Waddamburo: the win count up to which a game handed out Nijiiro's AI battle rewards, on any machine. */
    public function up(): void
    {
        Schema::table('player_cosmetics', function (Blueprint $table) {
            $table->unsignedInteger('wdb_nijiiro_rewards_seen')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('player_cosmetics', function (Blueprint $table) {
            $table->dropColumn('wdb_nijiiro_rewards_seen');
        });
    }
};
