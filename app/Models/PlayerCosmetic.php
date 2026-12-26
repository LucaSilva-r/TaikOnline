<?php

namespace App\Models;

use App\Enums\TaikoGameVersion;
use App\Events\WdbProfileChanged;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Version-scoped cosmetic loadout for a card: equipped costume parts, title,
 * title plate, and item unlock lists. Item ids differ by version.
 */
#[Fillable([
    'baid',
    'game_version',
    'title',
    'titleplate_id',
    'wdb_dan_series',
    'wdb_earned_only',
    'wdb_seen_rewards',
    'wdb_nijiiro_rewards_seen',
    'wdb_title_parts',
    'wdb_gacha_spent',
    'default_tone_setting',
    'default_option_setting',
    'costume_1',
    'costume_2',
    'costume_3',
    'costume_4',
    'costume_5',
    'costume_presets',
    'active_costume_preset',
    'unlocked_costumes',
    'unlocked_tones',
    'unlocked_titles',
])]
class PlayerCosmetic extends Model
{
    public const CUSTOM_TITLE_PLATE_MAX_ID = 3;

    /** Waddamburo's own loadout row: Green's item ids, stored apart from Green's. */
    public const WADDAMBURO = 'waddamburo';

    protected function casts(): array
    {
        return [
            'game_version' => 'string',
            'costume_presets' => 'array',
            'unlocked_costumes' => 'array',
            'unlocked_tones' => 'array',
            'unlocked_titles' => 'array',
            'wdb_earned_only' => 'boolean',
            'wdb_seen_rewards' => 'array',
            'wdb_title_parts' => 'array',
        ];
    }

    /**
     * Resolve (without persisting) the cosmetic row for a card and version,
     * returning a fresh instance when the player has never played that version.
     */
    public static function resolve(int $baid, TaikoGameVersion|string $version): self
    {
        return self::query()->firstOrNew([
            'baid' => $baid,
            'game_version' => $version instanceof TaikoGameVersion ? $version->value : $version,
        ]);
    }

    protected static function booted(): void
    {
        // Waddamburo's loadout changed: its clients redraw it from the next scene.
        static::saved(function (self $cosmetic): void {
            if ($cosmetic->game_version === self::WADDAMBURO && ($cosmetic->wasRecentlyCreated || $cosmetic->wasChanged())
                && $cosmetic->player !== null) {
                WdbProfileChanged::dispatch($cosmetic->player);
            }
        });
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'baid', 'baid');
    }

    /** Number of きせかえセット preset slots the cabinet exposes. */
    public const PRESET_COUNT = 3;

    /** Green's dan costume (kigurumi): Waddamburo draws the model of the displayed dan rank, so it needs one. */
    public const DAN_COSTUME = 36;

    /**
     * The equipped-part keys that make up one preset. Slot 4 (make) comes last so
     * clients reading [kigurumi, head, body, puchi] by position keep working.
     *
     * @var array<int, string>
     */
    public const PRESET_KEYS = ['costume_1', 'costume_2', 'costume_3', 'costume_5', 'costume_4'];

    /**
     * Always-three preset sets, padded/truncated from stored data so the UI and
     * the cabinet's ary_favorite_costumedata have a stable shape.
     *
     * @return array<int, array<string, int>>
     */
    public function normalizedPresets(): array
    {
        $stored = $this->costume_presets ?? [];
        $presets = [];

        for ($i = 0; $i < self::PRESET_COUNT; $i++) {
            $set = is_array($stored[$i] ?? null) ? $stored[$i] : [];
            $presets[$i] = array_map(
                fn (string $key): int => (int) ($set[$key] ?? 0),
                array_combine(self::PRESET_KEYS, self::PRESET_KEYS)
            );
        }

        return $presets;
    }
}
