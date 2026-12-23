<?php

namespace App\Models;

use App\Casts\PostgresBytea;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A Waddamburo chart: its canonical parsed notes (gzipped, never served back) and display
 * metadata. is_stock marks the official charts (unmodified Green and Nijiiro, and songs the Nijiiro
 * cabinet had at some point; see ImportWaddamburoChartsCommand), which are ranked; any other chart is unranked until an admin sets ranked_at. A legacy chart
 * (legacy_at) is one older clients played wrong (a 譜面分岐 chart as its normal route): unranked for good, its plays shown apart. difficulty is the chart's
 * own name where courses are not named (osu!); the osu ids link it on osu.ppy.sh. A chart of the community repository has a slot
 * (community_slot_id): the charts its file has had share one board (boardIds, BOARD_SQL), but for the retired ones (legacy_at).
 */
#[Fillable(['sha256', 'notes', 'title', 'subtitle', 'title_en', 'subtitle_en', 'source', 'is_stock', 'course', 'level', 'roll_max', 'pp_max', 'difficulty',
    'osu_beatmap_id', 'osu_beatmapset_id', 'ranked_at', 'legacy_at', 'community_slot_id', 'note_count', 'note_pattern'])]
#[Hidden(['notes'])]
class WdbChart extends Model
{
    /** The chart a play's board goes by, over wdb_charts left joined with joinBoards(): a community slot's current one, else its own. */
    public const BOARD_SQL = 'CASE WHEN wdb_charts.legacy_at IS NULL THEN COALESCE(board_slots.wdb_chart_id, wdb_charts.id) ELSE wdb_charts.id END';

    /** The slots BOARD_SQL reads. */
    public static function joinBoards(Builder $query): Builder
    {
        return $query->leftJoin('wdb_community_slots AS board_slots', 'board_slots.id', '=', 'wdb_charts.community_slot_id');
    }

    /**
     * The charts sharing this one's board: itself, and a community slot's others that were not retired.
     *
     * @return list<int>
     */
    public function boardIds(): array
    {
        if ($this->community_slot_id === null || $this->legacy_at !== null) {
            return [(int) $this->id];
        }

        return self::query()->where('community_slot_id', $this->community_slot_id)->whereNull('legacy_at')->orderBy('id')->pluck('id')->all();
    }

    /**
     * What a chart's canonical notes (Waddamburo's ChartHash.Serialize, unzipped) ask the player to hit: how many notes
     * (a 譜面分岐 chart's master route) and an md5 of their kinds in order, the same for charts differing only in timing,
     * scrolling or scoring. Null when they do not parse.
     *
     * @return array{int, string}|null
     */
    public static function judgedNotes(string $notes): ?array
    {
        $int = fn (int $at): int => strlen($notes) >= $at + 4 ? unpack('V', $notes, $at)[1] : PHP_INT_MAX;
        // "WDBC", version, course, level, score init and diff, offset.
        $at = 26;
        $count = $int($at);
        $hits = $at + 4;
        if (! str_starts_with($notes, "WDBC\x01") || $count > strlen($notes)) {
            return null;
        }
        $at = $hits + $count * 10;
        // Long notes, timing, scroll, Go-Go and bar lines: a count, then that many entries of so many bytes.
        foreach ([21, 24, 16, 9, 9] as $size) {
            $entries = $int($at);
            if ($entries > strlen($notes)) {
                return null;
            }
            $at += 4 + $entries * $size;
        }
        $branched = substr($notes, $at, 4) === 'BRCH';
        $kinds = '';
        for ($index = 0; $index < $count; $index++) {
            $route = $branched ? ord($notes[$at + 4 + $index]) : 0;
            if ($route === 0 || $route === 3) {
                $kinds .= $notes[$hits + $index * 10 + 8];
            }
        }

        return [strlen($kinds), md5($kinds)];
    }

    protected function casts(): array
    {
        return [
            'notes' => PostgresBytea::class,
            'is_stock' => 'boolean',
            'ranked_at' => 'datetime',
            'legacy_at' => 'datetime',
        ];
    }

    /**
     * The ids of the charts the website shows a viewer: ranked charts to everyone, and the unranked
     * (custom) ones only to players who played them, with everyone's scores on them; admins see every
     * played chart. Custom charts belong to their communities, so nobody browses ones they never played.
     * Legacy charts are official charts gone unranked: everyone still sees them (under their replacement).
     */
    public static function visibleTo(?User $viewer): Builder
    {
        $baid = $viewer?->isAdmin() === true ? null : $viewer?->player?->baid;

        return DB::table('wdb_charts')->select('wdb_charts.id')->where(fn (Builder $visible) => $visible
            ->whereNotNull('wdb_charts.ranked_at')
            ->orWhereNotNull('wdb_charts.legacy_at')
            ->when($viewer?->isAdmin() === true || $baid !== null, fn (Builder $played) => $played
                ->orWhereExists(fn (Builder $plays) => $plays->from('wdb_plays')
                    ->whereColumn('wdb_plays.wdb_chart_id', 'wdb_charts.id')
                    ->when($baid !== null, fn (Builder $own) => $own->where('wdb_plays.baid', $baid)))));
    }

    /** The chart's page on osu.ppy.sh (the set's page when only the set is known). */
    public function osuUrl(): ?string
    {
        return match (true) {
            $this->osu_beatmapset_id !== null && $this->osu_beatmap_id !== null => "https://osu.ppy.sh/beatmapsets/{$this->osu_beatmapset_id}#taiko/{$this->osu_beatmap_id}",
            $this->osu_beatmapset_id !== null => "https://osu.ppy.sh/beatmapsets/{$this->osu_beatmapset_id}",
            $this->osu_beatmap_id !== null => "https://osu.ppy.sh/beatmaps/{$this->osu_beatmap_id}",
            default => null,
        };
    }

    /** The songs this chart is a course of (once per source that ships it in the song). */
    public function songs(): BelongsToMany
    {
        return $this->belongsToMany(WdbSong::class, 'wdb_chart_song')->withPivot('source', 'release');
    }

    public function plays(): HasMany
    {
        return $this->hasMany(WdbPlay::class);
    }
}
