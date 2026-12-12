<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\AccessCodeOwnershipService;
use App\Services\CabinetPairingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Links the card a player logs in with, replacing the one they had. One field: a Waddamburo cabinet's 6-digit code
 * (the cabinet then waits for the card to be tapped: Banapassport, Suica, any IC card) or a 20-digit access code.
 */
class CardController extends Controller
{
    public function store(Request $request, CabinetPairingService $pairings, AccessCodeOwnershipService $cards): RedirectResponse
    {
        $code = preg_replace('/[\s-]/', '', $request->string('code')->toString()) ?? '';
        $user = $request->user();

        if (preg_match('/\A[0-9]{20}\z/', $code) === 1) {
            $cards->replaceCard($user, $code);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Card linked.')]);

            return back();
        }

        if (preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            throw ValidationException::withMessages([
                'code' => __('Enter a Waddamburo cabinet’s 6-digit code or a 20-digit access code.'),
            ]);
        }
        // A link covers a cabinet's attract screen for up to a minute: a few a player, now and then.
        $limit = 'card-link:'.$user->id;
        if (RateLimiter::tooManyAttempts($limit, 3)) {
            throw ValidationException::withMessages([
                'code' => __('Too many card links. Try again in :minutes minutes.', ['minutes' => (int) ceil(RateLimiter::availableIn($limit) / 60)]),
            ]);
        }
        $result = $pairings->claimLink($code, $user->id, (string) ($user->player?->mydon_name ?: $user->name));
        if ($result !== 'linking') {
            throw ValidationException::withMessages([
                'code' => match ($result) {
                    'busy' => __('This cabinet linked a card a moment ago. Try again in a couple of minutes.'),
                    'in_use' => __('This cabinet is in use. Cards link only while it shows its demo screens, with no game being started or played.'),
                    'no_links' => __('This cabinet does not link cards. Only Waddamburo cabinets whose operator allows it do.'),
                    default => __('That code is invalid or has expired. Codes change every 30 seconds.'),
                },
            ]);
        }
        RateLimiter::hit($limit, 600);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tap your card on the cabinet’s reader within a minute. It replaces your linked card of the same kind.')]);

        return back();
    }
}
