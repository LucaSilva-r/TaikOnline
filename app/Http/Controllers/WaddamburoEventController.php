<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Services\WaddamburoEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Waddamburo's events (Green's collab campaigns in rotation): see WaddamburoEvents. */
class WaddamburoEventController extends Controller
{
    /** The running event for the game's event folder: its name, period and songs (musicids). Public: the same for everyone. */
    public function current(WaddamburoEvents $events): JsonResponse
    {
        return response()->json($events->current());
    }

    /**
     * The running event's page, public: its name, period and songs (by name), and a signed-in player's tickets.
     * Its puchi are exchanged in Waddamburo's TaikOnline screen (the site shows no game art).
     */
    public function index(Request $request, WaddamburoEvents $events, WaddamburoWebController $web): Response
    {
        abort_unless($request->attributes->get('taikoVersionIsWaddamburo') === true, 404);
        $player = $request->user() === null ? null : Player::query()->where('user_id', $request->user()->id)->first();
        $now = $events->at();

        return Inertia::render('WaddamburoEvents', [
            'hasPlayer' => $player !== null,
            'event' => $events->current(),
            'tickets' => $player === null ? 0 : $events->tickets($player->baid, $now['index']),
            // As the song list shows them (each links to its page).
            'songs' => $web->stockSongCards($request, $events->songs($now['index'])),
        ]);
    }
}
