<?php

namespace App\Services;

use App\Models\GameCard;
use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccessCodeOwnershipService
{
    public function claim(User $user, string $accessCode): Player
    {
        return DB::transaction(function () use ($user, $accessCode): Player {
            $card = GameCard::query()
                ->whereKey($accessCode)
                ->lockForUpdate()
                ->first();

            if (! $card instanceof GameCard) {
                $newPlayer = Player::query()->create([
                    'access_token' => Str::random(32),
                    'person_id' => (string) Str::uuid(),
                ]);

                $card = GameCard::query()->create([
                    'access_code' => $accessCode,
                    'baid' => $newPlayer->baid,
                ]);
            }

            $player = Player::query()
                ->whereKey($card->baid)
                ->lockForUpdate()
                ->firstOrFail();

            if ($player->user_id !== null && $player->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'access_code' => __('This access code is already linked to another account.'),
                ]);
            }

            $existingPlayer = Player::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($existingPlayer instanceof Player && $existingPlayer->baid !== $player->baid) {
                throw ValidationException::withMessages([
                    'access_code' => __('Your account is already linked to an access code. Unbind it first.'),
                ]);
            }

            if ($player->user_id !== $user->id) {
                $player->update(['user_id' => $user->id]);
            }

            return $player->refresh();
        }, attempts: 3);
    }

    /**
     * Links a card to the user's player in place of the one it had (one card per player, so a card is not handed
     * around): a Banapassport or any IC card a cabinet read. A new player if the user has none. A card on a player
     * nobody owns (first played as a guest) moves over; its old guest progress stays behind.
     */
    public function replaceCard(User $user, string $accessCode): Player
    {
        return DB::transaction(function () use ($user, $accessCode): Player {
            $card = GameCard::query()->whereKey($accessCode)->lockForUpdate()->first();
            $player = Player::query()->where('user_id', $user->id)->lockForUpdate()->first();
            $owner = $card instanceof GameCard ? Player::query()->whereKey($card->baid)->lockForUpdate()->first() : null;

            if ($owner instanceof Player && $owner->user_id !== null && $owner->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'code' => __('This card is already linked to another account.'),
                ]);
            }
            if ($owner instanceof Player && $owner->user_id === $user->id) {
                return $owner;
            }
            if (! $player instanceof Player && $owner instanceof Player) {
                $owner->update(['user_id' => $user->id]);

                return $owner->refresh();
            }

            $player ??= Player::query()->create([
                'user_id' => $user->id,
                'access_token' => Str::random(32),
                'person_id' => (string) Str::uuid(),
            ]);
            GameCard::query()->where('baid', $player->baid)->delete();
            if ($card instanceof GameCard) {
                $card->update(['baid' => $player->baid]);
            } else {
                GameCard::query()->create(['access_code' => $accessCode, 'baid' => $player->baid]);
            }

            return $player->refresh();
        }, attempts: 3);
    }

    public function unclaim(User $user): void
    {
        DB::transaction(function () use ($user): void {
            Player::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->get()
                ->each
                ->update(['user_id' => null]);
        }, attempts: 3);
    }
}
