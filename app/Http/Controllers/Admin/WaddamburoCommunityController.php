<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Models\WdbCommunitySlot;
use App\Models\WdbCommunitySong;
use App\Services\WaddamburoCommunity;
use App\Services\WaddamburoRankAggregateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The community repository's songs against the game's: which song each is filed under, and where their note counts differ. */
class WaddamburoCommunityController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'show' => ['nullable', 'in:unlinked,differs,removed,all'],
        ]);
        $search = trim((string) ($filters['q'] ?? ''));
        $show = $filters['show'] ?? 'unlinked';
        $songs = WdbCommunitySong::query()->with('slots.chart:id,note_count,level')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->whereLike('title', "%{$search}%")->orWhereLike('title_en', "%{$search}%")
                ->orWhereLike('path', "%{$search}%")->orWhere('song_key', $search)))
            ->when($show === 'unlinked', fn (Builder $query) => $query->whereNull('song_key')->whereNull('removed_at'))
            ->when($show === 'differs', fn (Builder $query) => $query->whereNull('removed_at')->whereHas('slots', fn (Builder $slots) => $slots->whereNotNull('refused_note_count')))
            ->when($show === 'removed', fn (Builder $query) => $query->whereNotNull('removed_at'))
            ->orderBy('path')->orderBy('id')->paginate(50)->withQueryString();
        $titles = DB::table('wdb_songs')->where('family', 'Namco')->whereIn('song_key', $songs->pluck('song_key')->filter())->pluck('title', 'song_key');
        $counts = DB::table('wdb_songs')->join('wdb_chart_song', 'wdb_chart_song.wdb_song_id', '=', 'wdb_songs.id')
            ->join('wdb_charts', 'wdb_charts.id', '=', 'wdb_chart_song.wdb_chart_id')
            ->where('family', 'Namco')->whereIn('song_key', $songs->pluck('song_key')->filter())
            ->where('is_stock', true)->whereNotNull('note_count')->distinct()->get(['song_key', 'course', 'note_count'])
            ->groupBy(fn (object $chart): string => $chart->song_key."\0".$chart->course);

        return Inertia::render('admin/WaddamburoCommunity', [
            'songs' => $songs->through(fn (WdbCommunitySong $song): array => [
                'id' => $song->id,
                'path' => $song->path,
                'title' => $song->title,
                'title_en' => $song->title_en,
                'song_key' => $song->song_key,
                'song_title' => $titles[$song->song_key] ?? null,
                'by_hand' => $song->linked_by_hand,
                'removed' => $song->removed_at !== null,
                'courses' => $song->slots->sortBy('course')->map(fn (WdbCommunitySlot $slot): array => [
                    'course' => (int) $slot->course,
                    'notes' => $slot->chart?->note_count === null ? null : (int) $slot->chart->note_count,
                    // What the file has now instead, when that is not the game's: not ranked.
                    'refused' => $slot->refused_note_count === null ? null : (int) $slot->refused_note_count,
                    'official' => $counts->get($song->song_key."\0".$slot->course, collect())->pluck('note_count')->map(intval(...))->values()->all(),
                ])->values()->all(),
            ]),
            'filters' => ['q' => $search, 'show' => $show],
        ]);
    }

    /** Links a song by hand (song_key null: a song of its own), or gives it back to the sync's matching. */
    public function update(Request $request, WdbCommunitySong $song, WaddamburoCommunity $community, WaddamburoRankAggregateService $aggregates): RedirectResponse
    {
        $validated = $request->validate([
            'automatic' => ['nullable', 'boolean'],
            'song_key' => ['nullable', 'string', 'max:600'],
        ]);
        if ($request->boolean('automatic')) {
            // Its link stays until the next sync looks again.
            $song->update(['linked_by_hand' => false]);

            return back();
        }
        $key = trim((string) ($validated['song_key'] ?? ''));
        if ($key !== '' && ! DB::table('wdb_songs')->where('family', 'Namco')->where('song_key', $key)->exists()
            && ! DB::table('wdb_dan_course_songs')->where('song_key', $key)->exists()) {
            throw ValidationException::withMessages(['song_key' => 'No game song has this id.']);
        }
        $song->update(['song_key' => $key === '' ? null : $key, 'linked_by_hand' => true]);
        $players = $community->link($song)['players'];
        Player::query()->whereIn('baid', $players)->get()->each(fn (Player $player) => $aggregates->recompute($player));

        return back();
    }
}
