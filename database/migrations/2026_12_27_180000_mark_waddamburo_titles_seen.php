<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nijiiro's results show the titles a player has not been shown (wdb_seen_rewards, "0:id"). The ones earned before they
 * did are not news.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('player_cosmetics')->where('game_version', 'waddamburo')->orderBy('id')->each(function (object $row): void {
            $titles = json_decode($row->unlocked_titles ?? '[]', true) ?? [];
            if ($titles !== []) {
                $seen = [...(json_decode($row->wdb_seen_rewards ?? '[]', true) ?? []), ...array_map(fn (int|string $id): string => "0:{$id}", $titles)];
                DB::table('player_cosmetics')->where('id', $row->id)->update(['wdb_seen_rewards' => json_encode(array_values(array_unique($seen)))]);
            }
        });
    }
};
