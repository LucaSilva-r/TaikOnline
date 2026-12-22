<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One difficulty of a community song: every chart its file has had there (charts) shares one board, under the current one (chart). */
#[Fillable(['wdb_community_song_id', 'course', 'wdb_chart_id', 'refused_note_count'])]
class WdbCommunitySlot extends Model
{
    public function song(): BelongsTo
    {
        return $this->belongsTo(WdbCommunitySong::class, 'wdb_community_song_id');
    }

    public function chart(): BelongsTo
    {
        return $this->belongsTo(WdbChart::class, 'wdb_chart_id');
    }

    public function charts(): HasMany
    {
        return $this->hasMany(WdbChart::class, 'community_slot_id');
    }
}
