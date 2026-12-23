<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null until a scorer that knows pp scored it.
        Schema::table('wdb_plays', fn (Blueprint $table) => $table->double('pp')->nullable());
        Schema::table('player_version_stats', fn (Blueprint $table) => $table->double('pp')->default(0));
    }

    public function down(): void
    {
        Schema::table('wdb_plays', fn (Blueprint $table) => $table->dropColumn('pp'));
        Schema::table('player_version_stats', fn (Blueprint $table) => $table->dropColumn('pp'));
    }
};
