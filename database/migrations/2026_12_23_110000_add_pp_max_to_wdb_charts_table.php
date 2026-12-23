<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null until app:rate-waddamburo-charts rated it.
        Schema::table('wdb_charts', fn (Blueprint $table) => $table->double('pp_max')->nullable());
    }

    public function down(): void
    {
        Schema::table('wdb_charts', fn (Blueprint $table) => $table->dropColumn('pp_max'));
    }
};
