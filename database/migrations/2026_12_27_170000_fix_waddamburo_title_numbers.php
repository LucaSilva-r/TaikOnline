<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Titles earned in Waddamburo from number 361 on were recorded under the wrong number: green_title_conditions.json
 * numbered them by their place among the named titles, and Green skips numbers from 361 on. Each player gets the titles
 * they really earned; the wrong ones stay, as what they gave may be worn. Only WaddamburoTitles writes these rows' titles.
 *
 * Copy the corrected green_title_conditions.json, green_reward_table.json and green_shop_pool.json to the server first.
 */
return new class extends Migration
{
    /** Old number from => what to add to it (lab research/ghidra/scripts/reward_title_bits.py). */
    public const SHIFTS = [361 => 1, 404 => 2, 419 => 4, 423 => 7, 426 => 25, 428 => 30, 446 => 36, 448 => 39, 449 => 41, 453 => 45,
        454 => 46, 456 => 50, 458 => 52, 469 => 55, 478 => 57, 484 => 58, 495 => 60, 506 => 72, 577 => 144];

    public static function number(int $old): int
    {
        $add = 0;
        foreach (self::SHIFTS as $from => $shift) {
            $add = $old >= $from ? $shift : $add;
        }

        return $old + $add;
    }

    public function up(): void
    {
        DB::table('player_cosmetics')->where('game_version', 'waddamburo')->orderBy('id')->each(function (object $row): void {
            $titles = array_map('intval', json_decode($row->unlocked_titles ?? '[]', true) ?? []);
            $fixed = array_values(array_unique([...$titles, ...array_map(self::number(...), $titles)]));
            if ($fixed !== $titles) {
                DB::table('player_cosmetics')->where('id', $row->id)->update(['unlocked_titles' => json_encode($fixed)]);
            }
        });
    }
};
