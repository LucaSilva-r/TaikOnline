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
 * Waddamburo's standings, osu!-style: each player's best score per ranked chart, summed. Unranked
 * charts keep their leaderboards but never count here. Only plays the server scored count.
 */
class WaddamburoRankAggregateService
{
    public const SCOPE = 'waddamburo';

    /** SQL crown of one play: 0 none, 1 clear, 2 full combo, 3 dondaful (no goods, no misses). */
    public const CROWN_SQL = 'CASE WHEN wdb_plays.cleared AND wdb_plays.miss = 0 AND wdb_plays.good = 0 THEN 3 '
        .'WHEN wdb_plays.cleared AND wdb_plays.miss = 0 THEN 2 WHEN wdb_plays.cleared THEN 1 ELSE 0 END';

    /**
     * Each player's best per board (its chart; a community slot's current one), over the plays the viewer may see (WdbPlay::visibleTo). Normal plays
     * only, or with $shinuchi only 真打 plays (they score on their own scale, so they rank apart and never
     * count toward the site's totals).
     */
    public static function bests(?callable $filter = null, bool $shinuchi = false, ?int $viewerBaid = null): Builder
    {
        return DB::table('wdb_plays')
            ->join('wdb_charts', 'wdb_charts.id', '=', 'wdb_plays.wdb_chart_id')
            ->tap(WdbChart::joinBoards(...))
            ->tap(fn (Builder $query) => WdbPlay::visibility($query, $viewerBaid))
            ->whereRaw('(wdb_plays.options & ?) '.($shinuchi ? '<>' : '=').' 0', [WdbPlay::SHINUCHI])
            ->whereNotNull('wdb_plays.rescored_at')
            ->when($filter !== null, $filter)
            ->groupBy('wdb_plays.baid', DB::raw(WdbChart::BOARD_SQL))
            ->select('wdb_plays.baid')
            ->selectRaw(WdbChart::BOARD_SQL.' AS wdb_chart_id')
            ->selectRaw('MAX(wdb_plays.score) AS best_score')
            ->selectRaw('MAX('.self::CROWN_SQL.') AS best_crown');
    }

    public function recompute(Player $player): void
    {
        $ranked = fn (bool $shinuchi): Collection => self::bests(fn (Builder $query) => $query
            ->where('wdb_plays.baid', $player->baid)
            ->whereNotNull('wdb_charts.ranked_at'), $shinuchi, (int) $player->baid)->get();
        $normal = $ranked(false);
        $bests = self::songBests($normal);
        $played = self::songBests($normal->concat($ranked(true))->unique('wdb_chart_id'))->count();
        $crowns = $bests->countBy(fn (object $best): int => (int) $best->best_crown);

        $plays = DB::table('wdb_plays')
            ->join('wdb_charts', 'wdb_charts.id', '=', 'wdb_plays.wdb_chart_id')
            ->where('wdb_plays.baid', $player->baid)
            ->whereNotNull('wdb_charts.ranked_at')
            ->whereNotNull('wdb_plays.rescored_at')
            ->tap(fn (Builder $query) => WdbPlay::visibility($query, (int) $player->baid))
            ->selectRaw('COALESCE(SUM(great), 0) AS great_total')
            ->selectRaw('COALESCE(SUM(good), 0) AS good_total')
            ->selectRaw('COALESCE(SUM(miss), 0) AS miss_total')
            ->first();

        $great = (int) ($plays->great_total ?? 0);
        $good = (int) ($plays->good_total ?? 0);
        $miss = (int) ($plays->miss_total ?? 0);
        PlayerVersionStats::query()->updateOrCreate(
            ['baid' => $player->baid, 'game_version' => self::SCOPE],
            [
                'user_id' => $player->user_id,
                'total_score' => (int) $bests->sum('best_score'),
                'ranked_song_count' => $bests->count(),
                'played_song_count' => $played,
                'crown_none' => $crowns[0] ?? 0,
                'crown_clear' => $crowns[1] ?? 0,
                'crown_gold' => $crowns[2] ?? 0,
                'crown_dondaful' => $crowns[3] ?? 0,
                'good_total' => $great,
                'ok_total' => $good,
                'miss_total' => $miss,
                'precision' => PlayerRankAggregateService::precision($great, $good, $miss),
            ],
        );
    }

    /**
     * One player's bests as the standings count them: a community chart is another copy of an official song, so where the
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
     * @return Collection<int, PlayerVersionStats>
     */
    public function standings(?int $viewerBaid = null): Collection
    {
        return PlayerVersionStats::query()
            ->where('game_version', self::SCOPE)
            ->whereNotIn('baid', Sanction::query()->active()->whereIn('type', SanctionType::hidingPlays())
                ->when($viewerBaid !== null, fn ($others) => $others->where('baid', '<>', $viewerBaid))->select('baid'))
            ->whereNotNull('user_id')
            ->where('ranked_song_count', '>', 0)
            ->orderByDesc('total_score')
            ->orderByDesc('ranked_song_count')
            ->orderBy('user_id')
            ->get();
    }
}
