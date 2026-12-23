<?php

namespace App\Http\Controllers;

use App\Enums\PlayReportReason;
use App\Models\PlayReport;
use App\Models\Sanction;
use App\Models\WdbPlay;
use App\Services\ModerationService;
use App\Services\PlayerRankAggregateService;
use App\Services\WaddamburoAiBattles;
use App\Services\WaddamburoDanRank;
use App\Services\WaddamburoRankAggregateService;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One Waddamburo play's page: its result for everyone (with a few numbers from the engine's timeline, such
 * as roll speed), and for staff the moderation panel with the whole timeline (docs/features/moderation.md).
 */
class WaddamburoPlayController extends Controller
{
    public function show(Request $request, string $id, WaddamburoAiBattles $battles): Response
    {
        abort_unless((bool) $request->attributes->get('taikoVersionIsWaddamburo', false), 404);
        abort_unless(preg_match('/\A[0-9a-f-]{36}\z/i', $id) === 1, 404);
        $viewer = $request->user();
        $isStaff = $viewer?->isStaff() === true;
        $viewerBaid = $viewer?->player?->baid === null ? null : (int) $viewer->player->baid;
        // Staff see every play; everyone else what the boards show them.
        $play = WdbPlay::query()->when(! $isStaff, fn ($query) => $query->visibleTo($viewerBaid))
            ->with(['chart', 'player.user'])->findOrFail($id);
        $chart = $play->chart;
        $user = $play->player?->user;
        $visibleBests = fn (QueryBuilder $query) => $query->whereIn('wdb_plays.wdb_chart_id', $chart->boardIds());

        $battle = $play->mode === 'ai_battle' ? DB::table('wdb_ai_battles')->where('id', $play->id)->first() : null;
        $verified = $battle?->verified_at !== null;
        $counted = $verified && $battles->verified((int) $play->baid)->where('wdb_ai_battles.id', $play->id)->where('eligible', true)->exists();

        return Inertia::render('WaddamburoPlay', [
            'aiBattle' => $play->mode !== 'ai_battle' ? null : [
                'verified' => $verified, 'counted' => $counted,
                // Legacy and offline claims remain in storage, but are never presented as checked results.
                'won' => $verified ? (bool) $battle->won : null,
                'sections' => $verified ? $battle->sections : '',
                'counts' => $verified ? json_decode($battle->section_counts ?? '[]', true) : [],
                'points' => $counted ? (int) $battle->points : 0,
                'support_level' => $verified ? (int) $battle->support_level : null,
                'progress' => $battles->progress((int) $play->baid),
            ],
            'danRanks' => app(WaddamburoDanRank::class)->forUsers([$user?->id]),
            'play' => [
                'id' => $play->id,
                'score' => (int) $play->score,
                'pp' => $chart->ranked_at === null ? null : $play->pp,
                'pp_max' => $chart->pp_max,
                'great' => (int) $play->great,
                'good' => (int) $play->good,
                'miss' => (int) $play->miss,
                'max_combo' => (int) $play->max_combo,
                'rolls' => (int) $play->rolls,
                'roll_max' => $chart->roll_max,
                'gauge' => (int) $play->gauge,
                'cleared' => (bool) $play->cleared,
                'crown' => self::crown($play),
                'precision' => PlayerRankAggregateService::precision((int) $play->great, (int) $play->good, (int) $play->miss),
                'level' => (int) $play->course + 1,
                'options' => WdbPlay::optionLabels((int) $play->options),
                'played_at' => $play->played_at?->toIso8601String(),
                'audio_offset_ms' => $play->audio_offset_ms,
                'input_offset_ms' => $play->input_offset_ms,
                'scored' => $play->rescored_at !== null,
                // Where this play's score would stand on its chart's board (each player's best).
                'placement' => $play->rescored_at === null ? null : DB::query()
                    ->fromSub(WaddamburoRankAggregateService::bests($visibleBests, $viewerBaid), 'bests')
                    ->where('best_rank', '>', $play->score * 1_000_000 + $play->rolls)->count() + 1,
            ],
            'player' => [
                'user_id' => $user?->id,
                'name' => (string) ($user?->name ?? $play->player?->mydon_name ?? 'Unknown'),
                'avatar' => $user?->avatar,
            ],
            'chart' => [
                'song_id' => ($songId = $chart->songs()->min('wdb_songs.id')) === null ? null : (int) $songId,
                'title' => $chart->title ?? $chart->title_en ?? 'Unknown chart',
                'title_en' => $chart->title_en,
                'difficulty' => $chart->difficulty,
                'ranked' => $chart->ranked_at !== null,
                'external_url' => $chart->osuUrl(),
            ],
            'otherPlays' => WdbPlay::query()->where('baid', $play->baid)->whereIn('wdb_chart_id', $chart->boardIds())
                ->whereKeyNot($play->id)->when(! $isStaff, fn ($query) => $query->visibleTo($viewerBaid))
                ->orderByDesc('score')->orderByDesc('rolls')->limit(10)->get()
                ->map(fn (WdbPlay $other): array => [
                    'id' => $other->id,
                    'score' => (int) $other->score,
                    'crown' => self::crown($other),
                    'options' => WdbPlay::optionLabels((int) $other->options),
                    'played_at' => $other->played_at?->toIso8601String(),
                    'hidden' => $other->hidden_at !== null,
                ])->all(),
            'stats' => Inertia::defer(fn (): ?array => self::publicStats($play->judgementTimeline())),
            // What the replay player draws: the notes as judged, the rolls' hits, and which drum pad each input hit
            // (what each input hit stays with staff).
            'replay' => Inertia::defer(fn (): ?array => ($timeline = $play->judgementTimeline()) === null ? null : [
                ...array_intersect_key($timeline, array_flip(['duration', 'notes', 'long_notes', 'bars', 'gogo', 'branches', 'routes'])),
                'inputs' => array_map(fn (array $input): array => ['t' => $input['t'], 'action' => $input['action']], $timeline['inputs'] ?? []),
            ]),
            // Logged-in players report other players' plays (once each).
            'report' => $viewerBaid === null || $viewerBaid === (int) $play->baid ? null : [
                'reasons' => collect(PlayReportReason::cases())->map(fn (PlayReportReason $reason): array => ['value' => $reason->value, 'label' => $reason->label()])->all(),
                'reported' => PlayReport::query()->where('wdb_play_id', $play->id)->where('reporter_id', $viewer->id)->exists(),
            ],
            'moderation' => $isStaff ? [
                'baid' => (int) $play->baid,
                'hidden_at' => $play->hidden_at?->toIso8601String(),
                'hidden_reason' => $play->hidden_reason,
                'sanctions' => Sanction::query()->active()->where('baid', $play->baid)->pluck('type')->map->value->unique()->values()->all(),
                'can_act' => $play->player !== null && ModerationService::canActOn($viewer, $play->player),
                'open_reports' => PlayReport::query()->open()->where('wdb_play_id', $play->id)->count(),
                'analysis_flag' => $play->analysis_flag,
                // Why it was flagged: the fewer who see the checks, the fewer who can leak them.
                'analysis' => $viewer->isAdmin() ? $play->analysis : null,
            ] : null,
            // The engine's whole timeline: staff only (what reviewers look at stays with them).
            'inspection' => $isStaff ? Inertia::defer(fn (): ?array => $play->judgementTimeline()) : null,
        ]);
    }

    /** A logged-in player reports a play from its page (the game reports from a watched replay). */
    public function report(Request $request, string $id, ModerationService $moderation): RedirectResponse
    {
        abort_unless((bool) $request->attributes->get('taikoVersionIsWaddamburo', false), 404);
        abort_unless(preg_match('/\A[0-9a-f-]{36}\z/i', $id) === 1, 404);
        $validated = $request->validate([
            'reason' => ['required', Rule::enum(PlayReportReason::class)],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);
        $filed = $moderation->report($request->user(), WdbPlay::query()->findOrFail($id),
            PlayReportReason::from($validated['reason']), $validated['comment'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => $filed ? __('Thanks, the report was sent.') : __('You already reported this play.')]);

        return back();
    }

    /**
     * What everyone sees of a play's timeline: its mean hit offset, how many hits were early or late, and
     * its drumroll speed (hits per second over each roll's hits; the average across rolls and the fastest).
     *
     * @param  array<string, mixed>|null  $inspection
     * @return array{mean_offset: ?float, early: int, late: int, roll_speed: ?array{average: float, peak: float}}|null
     */
    public static function publicStats(?array $inspection): ?array
    {
        if ($inspection === null) {
            return null;
        }
        $offsets = collect($inspection['notes'] ?? [])
            ->filter(fn (array $note): bool => isset($note['offset']) && ($note['result'] ?? 'miss') !== 'miss')
            ->pluck('offset');
        [$hits, $span, $peak] = [0, 0.0, 0.0];
        foreach ($inspection['long_notes'] ?? [] as $roll) {
            $times = $roll['hits'] ?? [];
            $seconds = count($times) < 2 ? 0 : (end($times) - $times[0]) / 1000;
            if ($seconds > 0) {
                $hits += count($times) - 1;
                $span += $seconds;
                $peak = max($peak, (count($times) - 1) / $seconds);
            }
        }

        return [
            'mean_offset' => $offsets->isEmpty() ? null : round($offsets->avg(), 1),
            'early' => $offsets->filter(fn (float|int $offset): bool => $offset < 0)->count(),
            'late' => $offsets->filter(fn (float|int $offset): bool => $offset > 0)->count(),
            'roll_speed' => $span > 0 ? ['average' => round($hits / $span, 1), 'peak' => round($peak, 1)] : null,
        ];
    }

    private static function crown(WdbPlay $play): int
    {
        return match (true) {
            $play->cleared && $play->miss === 0 && $play->good === 0 => 3,
            $play->cleared && $play->miss === 0 => 2,
            (bool) $play->cleared => 1,
            default => 0,
        };
    }
}
