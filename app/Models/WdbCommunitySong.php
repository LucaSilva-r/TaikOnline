<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One file of the community repository (see WaddamburoCommunity); song_key is the Namco song it charts, null when it is none of them. */
#[Fillable(['path', 'title', 'subtitle', 'title_en', 'subtitle_en', 'song_key', 'linked_by_hand', 'removed_at'])]
class WdbCommunitySong extends Model
{
    protected function casts(): array
    {
        return ['linked_by_hand' => 'boolean', 'removed_at' => 'datetime'];
    }

    public function slots(): HasMany
    {
        return $this->hasMany(WdbCommunitySlot::class);
    }
}
