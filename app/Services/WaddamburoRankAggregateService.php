<?php

namespace App\Services;

use App\Enums\SanctionType;
use App\Models\Player;
use App\Models\PlayerVersionStats;
use App\Models\Sanction;
use App\Models\WdbChart;
use App\Models\WdbPlay;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Waddamburo's standings, osu!-style: by pp (what each player's best plays are worth, see totalPp), or by total score
 * (their best score per ranked chart, summed). Unranked charts keep their leaderboards but never count here. Only plays
 * the server scored count.
 */
class WaddamburoRankAggregateService
{
    public const SCOPE = 'waddamburo';

    /** SQL crown of one play: 0 none, 1 clear, 2 full combo, 3 dondaful (no goods, no misses). */
    public const CROWN_SQL = 'CASE WHEN wdb_plays.cleared AND wdb_plays.miss = 0 AND wdb_plays.good = 0 THEN 3 '
        .'WHEN wdb_plays.cleared AND wdb_plays.miss = 0 THEN 2 WHEN wdb_plays.cleared THEN 1 ELSE 0 END';

    /** What ranks one play: its score, then its drumroll hits (which score nothing). */
    public const RANK_SQL = '(CAST(wdb_plays.score AS BIGINT) * 1000000 + wdb_plays.rolls)';

    /** What each next best play still counts for in a player's pp. */
    private const PP_DECAY = 0.95;

    /**
     * Each player's best per board (its chart; a community slot's current one), over the plays the viewer may see (WdbPlay::visibleTo). 真打 plays
     * score as any other (scoring version 11), so they count too.
     */
    public static function bests(?callable $filter = null, ?int $viewerBaid = null): Builder
    {
        return DB::table('wdb_plays')
            ->join('wdb_charts', 'wdb_charts.id', '=', 'wdb_plays.wdb_chart_id')
            ->tap(WdbChart::joinBoards(...))
            ->tap(fn (Builder $query) => WdbPlay::visibility($query, $viewerBaid))
            ->whereNotNull('wdb_plays.rescored_at')
            ->when($filter !== null, $filter)
            ->groupBy('wdb_plays.baid', DB::raw(WdbChart::BOARD_SQL))
            ->select('wdb_plays.baid')
            ->selectRaw(WdbChart::BOARD_SQL.' AS wdb_chart_id')
            ->selectRaw('MAX(wdb_plays.score) AS best_score')
            ->selectRaw('MAX('.self::RANK_SQL.') AS best_rank')
            ->selectRaw('COALESCE(MAX(CASE WHEN wdb_charts.ranked_at IS NOT NULL THEN wdb_plays.pp END), 0) AS best_pp')
            ->selectRaw('MAX('.self::CROWN_SQL.') AS best_crown');
    }

    public function recompute(Player $player): void
    {
        $bests = self::bests(fn (Builder $query) => $query
            ->where('wdb_plays.baid', $player->baid)
            ->whereNotNull('wdb_charts.ranked_at'), (int) $player->baid)->get();
        $ranked = $bests;
        $bests = self::songBests($bests);
        $crowns = $bests->countBy(fn (object $best): int => (int) $best->best_crown);

        $plays = DB::table('wdb_plays')
            ->join('wdb_charts', 'wdb_charts.id', '=', 'wdb_plays.wdb_chart_id')
            ->where('wdb_plays.baid', $player->baid)
            ->whereNotNull('wdb_charts.ranked_at')
            ->whereNotNull('wdb_plays.rescored_at')
            ->tap(fn (Builder $query) => WdbPlay::visibility($query, (int) $player->baid))
            ->tap(WdbChart::joinBoards(...))
            ->selectRaw(WdbChart::BOARD_SQL.' AS board, wdb_plays.great, wdb_plays.good, wdb_plays.miss')
            ->orderByRaw('COALESCE(wdb_plays.pp, 0)')->orderBy('wdb_plays.score')
            ->get();
        // keyBy keeps each board's last play: the one worth the most.
        [$pp, $precision] = self::weighted($ranked, $plays->keyBy('board'));
        PlayerVersionStats::query()->updateOrCreate(
            ['baid' => $player->baid, 'game_version' => self::SCOPE],
            [
                'user_id' => $player->user_id,
                'total_score' => (int) $bests->sum('best_score'),
                'pp' => $pp,
                'ranked_song_count' => $bests->count(),
                'played_song_count' => $bests->count(),
                'crown_none' => $crowns[0] ?? 0,
                'crown_clear' => $crowns[1] ?? 0,
                'crown_gold' => $crowns[2] ?? 0,
                'crown_dondaful' => $crowns[3] ?? 0,
                'good_total' => (int) $plays->sum('great'),
                'ok_total' => (int) $plays->sum('good'),
                'miss_total' => (int) $plays->sum('miss'),
                'precision' => $precision,
            ],
        );
    }

    /**
     * One player's pp and precision, both osu!'s way: their best play in full and each next one for less, so harder and
     * better plays raise the pp and more of the same barely does, and easy charts and retries hardly touch the precision.
     *
     * @param  Collection<int, object>  $bests  bests() rows of one player
     * @param  Collection<int, object>  $plays  the play worth the most on each board, by its chart id
     * @return array{float, float}
     */
    private static function weighted(Collection $bests, Collection $plays): array
    {
        $total = $precision = $weights = 0.0;
        $weight = 1.0;
        foreach (self::countedOnce($bests) as $best) {
            $play = $plays[$best->wdb_chart_id];
            $total += $best->best_pp * $weight;
            $precision += PlayerRankAggregateService::precision((int) $play->great, (int) $play->good, (int) $play->miss) * $weight;
            $weights += $weight;
            $weight *= self::PP_DECAY;
        }

        return [round($total, 2), $weights > 0 ? round($precision / $weights, 2) : 0.0];
    }

    /**
     * One player's bests, the most pp first, with only the best one of the same notes, or of a song's same difficulty,
     * whatever game they are from.
     *
     * @param  Collection<int, object>  $bests  bests() rows of one player
     * @return Collection<int, object>
     */
    public static function countedOnce(Collection $bests): Collection
    {
        $ids = $bests->pluck('wdb_chart_id');
        $charts = DB::table('wdb_charts')->whereIn('id', $ids)->get(['id', 'course', 'note_pattern'])->keyBy('id');
        $songs = DB::table('wdb_chart_song')->whereIn('wdb_chart_id', $ids)->distinct()->get(['wdb_chart_id', 'wdb_song_id'])->groupBy('wdb_chart_id');
        $seen = [];

        return $bests->sortBy([['best_pp', 'desc'], ['best_rank', 'desc']])->filter(function (object $best) use ($charts, $songs, &$seen): bool {
            $chart = $charts[$best->wdb_chart_id];
            $same = $songs->get($best->wdb_chart_id, collect())->map(fn (object $link): string => $link->wdb_song_id.':'.$chart->course)
                ->push($chart->note_pattern ?? 'chart:'.$chart->id)->flip()->all();
            $isFirst = array_intersect_key($same, $seen) === [];
            $seen += $same;

            return $isFirst;
        })->values();
    }

    /**
     * One player's bests as the total score counts them: a community chart is another copy of an official song, so where the
     * player has both, the difficulty counts once, with the better score and crown. Official charts all count.
     *
     * @param  Collection<int, object>  $bests  bests() rows of one player
     * @return Collection<int, object>
     */
    private static function songBests(Collection $bests): Collection
    {
        $charts = DB::table('wdb_charts')->whereIn('id', $bests->pluck('wdb_chart_id'))->get(['id', 'course', 'community_slot_id'])->keyBy('id');
        $isCommunity = fn (object $best): bool => $charts[$best->wdb_chart_id]->community_slot_id !== null;
        [$community, $counted] = $bests->partition($isCommunity);
        if ($community->isEmpty()) {
            return $bests->values();
        }
        $songs = DB::table('wdb_chart_song')->whereIn('wdb_chart_id', $charts->keys())->distinct()
            ->get(['wdb_chart_id', 'wdb_song_id'])->groupBy('wdb_chart_id');
        $keys = fn (object $best): array => $songs->get($best->wdb_chart_id, collect())
            ->map(fn (object $link): string => $link->wdb_song_id.':'.$charts[$best->wdb_chart_id]->course)->all();
        // Each song's difficulty => the row standing for it, the best one when several official charts have it.
        $rows = [];
        foreach ($counted->sortBy('best_score') as $best) {
            foreach ($keys($best) as $key) {
                $rows[$key] = $best;
            }
        }
        foreach ($community as $best) {
            $own = $keys($best);
            $same = array_values(array_intersect_key($rows, array_flip($own)))[0] ?? null;
            if ($same !== null) {
                $same->best_score = max((int) $same->best_score, (int) $best->best_score);
                $same->best_crown = max((int) $same->best_crown, (int) $best->best_crown);

                continue;
            }
            $counted->push($best);
            $rows += array_fill_keys($own, $best);
        }

        return $counted->values();
    }

    /** Recomputes everyone who played a chart (after it is ranked or unranked). */
    public function recomputeChart(int $chartId): void
    {
        $baids = DB::table('wdb_plays')->whereIn('wdb_chart_id', WdbChart::query()->findOrFail($chartId)->boardIds())->distinct()->pluck('baid');
        Player::query()->whereIn('baid', $baids)->get()->each(fn (Player $player) => $this->recompute($player));
    }

    /**
     * The standings as the viewer sees them: restricted (banned) and shadowbanned players only by themselves.
     *
     * @param  'pp'|'score'  $by
     * @return Collection<int, PlayerVersionStats>
     */
    public function standings(?int $viewerBaid = null, string $by = 'pp'): Collection
    {
        return PlayerVersionStats::query()
            ->where('game_version', self::SCOPE)
            ->whereNotIn('baid', Sanction::query()->active()->whereIn('type', SanctionType::hidingPlays())
                ->when($viewerBaid !== null, fn ($others) => $others->where('baid', '<>', $viewerBaid))->select('baid'))
            ->whereNotNull('user_id')
            ->where('ranked_song_count', '>', 0)
            ->when($by === 'pp', fn ($query) => $query->orderByDesc('pp'))
            ->orderByDesc('total_score')
            ->orderByDesc('ranked_song_count')
            ->orderBy('user_id')
            ->get();
    }
}
