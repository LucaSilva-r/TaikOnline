<?php

namespace App\Models;

use App\Enums\SanctionType;
use App\Events\WdbProfileChanged;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'mydon_name',
    'mydon_name_language',
    'prefecture_id',
    'is_publish',
    'disp_score_type',
    'disp_dan_type',
    'item_shop_tutorial_flg',
    'waiwai_tutorial_flg',
    'color_face',
    'color_body',
    'color_limb',
    'recent_song_numbers',
    'unlocked_song_numbers',
    'difficulty_played_course',
    'difficulty_played_star',
    'difficulty_played_sort',
    'total_credit_count',
    'total_get_donmedal',
    'total_use_donmedal',
    'total_get_katsumedal',
    'total_use_katsumedal',
    'last_played_at',
    'access_token',
    'person_id',
    'user_id',
])]
class Player extends Model
{
    protected $primaryKey = 'baid';

    /**
     * Default Don-chan colours for a freshly generated BAID. Without these the
     * face/body/limb all fall back to colour 0 (red), so the default Don is
     * solid red instead of the stock red-face / blue-body / cream-limb look.
     */
    protected $attributes = [
        'color_face' => 0,
        'color_body' => 1,
        'color_limb' => 3,
        'is_publish' => true,
        'prefecture_id' => 0,
        'disp_score_type' => 0,
        'disp_dan_type' => 0,
        'item_shop_tutorial_flg' => 0,
        'waiwai_tutorial_flg' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_publish' => 'boolean',
            'recent_song_numbers' => 'array',
            'unlocked_song_numbers' => 'array',
            'last_played_at' => 'datetime',
        ];
    }

    /** The player's first card: the code they were issued (Zucchini's emulated MIFARE card, its QR, the Play page). */
    public function card(): HasOne
    {
        return $this->hasOne(GameCard::class, 'baid', 'baid')->orderBy('created_at')->orderBy('access_code');
    }

    /** At most two: a MIFARE-encodable code (Zucchini) and one other card (AccessCodeOwnershipService::replaceCard). */
    public function cards(): HasMany
    {
        return $this->hasMany(GameCard::class, 'baid', 'baid')->orderBy('created_at')->orderBy('access_code');
    }

    public function playResults(): HasMany
    {
        return $this->hasMany(SongPlayResult::class, 'baid', 'baid');
    }

    public function songBests(): HasMany
    {
        return $this->hasMany(SongBest::class, 'baid', 'baid');
    }

    public function extraChartBests(): HasMany
    {
        return $this->hasMany(ExtraChartBest::class, 'baid', 'baid');
    }

    public function extraChartPlayResults(): HasMany
    {
        return $this->hasMany(ExtraChartPlayResult::class, 'baid', 'baid');
    }

    public function cosmetics(): HasMany
    {
        return $this->hasMany(PlayerCosmetic::class, 'baid', 'baid');
    }

    public function donPointStates(): HasMany
    {
        return $this->hasMany(PlayerDonPointState::class, 'baid', 'baid');
    }

    public function favoriteSongs(): HasMany
    {
        return $this->hasMany(PlayerFavoriteSong::class, 'baid', 'baid');
    }

    public function blueBattleState(): HasOne
    {
        return $this->hasOne(PlayerBlueBattleState::class, 'baid', 'baid');
    }

    public function blueBattleNpcStates(): HasMany
    {
        return $this->hasMany(PlayerBlueBattleNpcState::class, 'baid', 'baid');
    }

    public function blueBattleTokenStates(): HasMany
    {
        return $this->hasMany(PlayerBlueBattleTokenState::class, 'baid', 'baid');
    }

    public function greenGhostState(): HasOne
    {
        return $this->hasOne(PlayerGreenGhostState::class, 'baid', 'baid');
    }

    public function greenGhostWinnings(): HasMany
    {
        return $this->hasMany(PlayerGreenGhostWinnings::class, 'baid', 'baid');
    }

    public function greenGhostTokens(): HasMany
    {
        return $this->hasMany(PlayerGreenGhostToken::class, 'baid', 'baid');
    }

    public function tokkunStates(): HasMany
    {
        return $this->hasMany(PlayerTokkunState::class, 'baid', 'baid');
    }

    public function tokkunStageResults(): HasMany
    {
        return $this->hasMany(PlayerTokkunStageResult::class, 'baid', 'baid');
    }

    public function shopSeasonStates(): HasMany
    {
        return $this->hasMany(PlayerShopSeasonState::class, 'baid', 'baid');
    }

    public function shopItems(): HasMany
    {
        return $this->hasMany(PlayerShopItem::class, 'baid', 'baid');
    }

    protected static function booted(): void
    {
        // The Don's colours and name are part of Waddamburo's profile too.
        static::updated(function (self $player): void {
            if ($player->wasChanged(['color_face', 'color_body', 'color_limb', 'mydon_name'])) {
                WdbProfileChanged::dispatch($player);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The ban in force on this player, if any. */
    public function activeBan(): ?Sanction
    {
        return Sanction::activeFor((int) $this->baid, SanctionType::Ban);
    }

    public function sanctions(): HasMany
    {
        return $this->hasMany(Sanction::class, 'baid', 'baid');
    }
}
