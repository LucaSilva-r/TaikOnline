<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A banner scrolls along Waddamburo's attract screens for as long as it runs, instead of showing as a notice. */
    public function up(): void
    {
        Schema::table('wdb_notices', function (Blueprint $table) {
            $table->boolean('banner')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('wdb_notices', function (Blueprint $table) {
            $table->dropColumn('banner');
        });
    }
};
