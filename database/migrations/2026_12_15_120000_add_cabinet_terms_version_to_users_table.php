<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which cabinet terms text a player accepted (CabinetTokenController::TERMS_VERSION). Everyone who
     * accepted so far saw the 2026-11-10 text, unchanged until this migration.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('cabinet_terms_version', 32)->nullable()->after('cabinet_terms_accepted_at');
        });
        DB::table('users')->whereNotNull('cabinet_terms_accepted_at')->update(['cabinet_terms_version' => '2026-11-10']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('cabinet_terms_version');
        });
    }
};
