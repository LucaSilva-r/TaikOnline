<?php

namespace App\Http\Controllers;

use App\Enums\TaikoGameVersion;
use App\Models\PlayerRankSnapshot;
use App\Models\PlayerVersionStats;
use App\Models\User;
use App\Services\PlayerRankAggregateService;
use App\Services\WaddamburoDanRank;
use App\Services\WaddamburoRankAggregateService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class RankingController extends Controller
{
    /**
     * Number of players on a page of the global leaderboard.
     */
    private const PER_PAGE = 100;

    public function index(Request $request, PlayerRankAggregateService $rankAggregates, WaddamburoWebController $waddamburo): Response
    {
        if ((bool) $request->attributes->get('taikoVersionIsWaddamburo', false)) {
            return $waddamburo->rankings($request, app(WaddamburoRankAggregateService::class));
        }
        $version = $request->attributes->get('taikoGameVersion');
        if (! $version instanceof TaikoGameVersion || (bool) $request->attributes->get('taikoVersionIsAll', false)) {
            abort(404);
        }

        $aggregates = $rankAggregates->forVersion($version)
            ->filter(fn (array $aggregate): bool => $aggregate['ranked_song_count'] > 0)
            ->values();
        [$shown, $own, $pages] = self::page($aggregates, $request);

        $userIds = $shown->concat($own)->pluck('user_id')->unique()->values()->all();

        $users = User::query()
            ->whereIn('id', $userIds)
            ->get()
            ->keyBy('id');

        $previousRanks = $this->previousRanks($version, $userIds);

        $entry = function (array $aggregate) use ($users, $previousRanks): array {
            $user = $users->get($aggregate['user_id']);
            $previousRank = $previousRanks->get($aggregate['user_id']);

            return [
                'rank' => $aggregate['rank'],
                'rank_change' => $previousRank !== null ? $previousRank - $aggregate['rank'] : null,
                'user_id' => $aggregate['user_id'],
                'player_name' => $user?->name ?? 'Unknown',
                'avatar' => $user?->avatar,
                'total_score' => $aggregate['total_score'],
                'ranked_song_count' => $aggregate['ranked_song_count'],
                'precision' => $aggregate['precision'],
                'crown_counts' => $aggregate['crown_counts'],
            ];
        };

        return Inertia::render('Rankings', [
            'danRanks' => app(WaddamburoDanRank::class)->forUsers($userIds),
            'gameVersion' => [
                'value' => $version->value,
                'label' => $version->label(),
            ],
            'entries' => $shown->map($entry)->values()->all(),
            'own' => $own->map($entry)->first(),
            'pages' => $pages,
        ]);
    }

    /**
     * The page of the standings asked for (the last one when it is past the end), and the viewer's own row wherever it is.
     *
     * @template TRow of array|PlayerVersionStats
     *
     * @param  Collection<int, TRow>  $standings
     * @return array{0: Collection<int, TRow>, 1: Collection<int, TRow>, 2: array{current: int, last: int, total: int}}
     */
    public static function page(Collection $standings, Request $request): array
    {
        $last = max(1, (int) ceil($standings->count() / self::PER_PAGE));
        $current = min($last, max(1, $request->integer('page', 1)));
        $userId = $request->user()?->id;

        return [
            $standings->slice(($current - 1) * self::PER_PAGE, self::PER_PAGE),
            $userId === null ? $standings->take(0) : $standings->where('user_id', $userId)->take(1),
            ['current' => $current, 'last' => $last, 'total' => $standings->count()],
        ];
    }

    /**
     * Rank each user held at the most recent snapshot taken before today, used
     * to compute the up/down movement against the current live standings.
     *
     * @param  array<int, int>  $userIds
     * @return Collection<int, int>
     */
    private function previousRanks(TaikoGameVersion $version, array $userIds): Collection
    {
        $previousDate = PlayerRankSnapshot::query()
            ->where('game_version', $version->value)
            ->whereDate('snapshot_date', '<', today())
            ->max('snapshot_date');

        if ($previousDate === null) {
            return collect();
        }

        return PlayerRankSnapshot::query()
            ->where('game_version', $version->value)
            ->whereDate('snapshot_date', Carbon::parse($previousDate)->toDateString())
            ->whereIn('user_id', $userIds)
            ->pluck('rank', 'user_id')
            ->map(fn (mixed $rank): int => (int) $rank);
    }
}
