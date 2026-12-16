<?php

namespace App\Http\Controllers;

use App\Enums\TaikoGameVersion;
use App\Events\WdbProfileChanged;
use App\Http\Middleware\AuthenticateWaddamburo;
use App\Models\Player;
use App\Models\PlayerCosmetic;
use App\Models\Song;
use App\Models\User;
use App\Services\WaddamburoDanRank;
use App\Services\WaddamburoEvents;
use App\Services\WaddamburoKatsuShop;
use App\Services\WaddamburoTitleGacha;
use App\Services\WaddamburoUnlocks;
use App\Support\AvatarImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Waddamburo's Don-chan room (the game's pause menu): the costume editor, the Katsu shop, the title parts gacha and
 * builder, and the event exchange, for the home account's own card. The game draws every picture from the player's
 * own files; this answers ids, names, prices and what is owned. (The reward shop is WaddamburoShopController.)
 */
class WaddamburoDonController extends Controller
{
    /** The costume parts by name, as the cosmetics' columns hold them. */
    private const PARTS = ['kigurumi' => 'costume_1', 'head' => 'costume_2', 'body' => 'costume_3', 'make' => 'costume_4', 'puchi' => 'costume_5'];

    /** The costume editor's state: the three presets, the one worn, the colours (ids into palette), what is locked. */
    public function show(Request $request, WaddamburoUnlocks $unlocks): JsonResponse
    {
        $player = $this->player($request);
        $cosmetic = PlayerCosmetic::resolve($player->baid, PlayerCosmetic::WADDAMBURO);
        $locked = $unlocks->locked($player);
        $danLocked = $this->danLocked($player);
        unset($locked['songs'], $locked['tones']);
        // The API names the face paint "make", as the presets do.
        $locked = $this->makeNamed($locked);

        return response()->json([
            'active_preset' => min((int) $cosmetic->active_costume_preset, PlayerCosmetic::PRESET_COUNT - 1),
            'presets' => array_map(fn (array $preset): array => $this->named(WaddamburoUnlocks::visibleCostume($preset, $locked, $danLocked)),
                $cosmetic->normalizedPresets()),
            'colors' => ['face' => (int) ($player->color_face ?? 0), 'body' => (int) ($player->color_body ?? 1), 'limb' => (int) ($player->color_limb ?? 3)],
            'palette' => WaddamburoController::DON_COLORS,
            // Ids the player may not wear yet, by part ("Only what I earned"; empty when off), and whether the dan
            // costume (kigurumi 36) needs a cleared dan rank first.
            'locked' => (object) $locked,
            'dan_costume_locked' => $danLocked,
            // Every costume's name by part and id (?lang=ja: the official Japanese ones), for the editor's cards.
            'names' => $this->names($request->query('lang') === 'ja'),
            // The profile picture and what it was made of (null: none made in the game yet, start from the worn set).
            'avatar' => $this->avatar($request->user()),
        ]);
    }

    /**
     * Saves a profile picture the game drew (a PNG data URL) and what it was made of. Any costume part may be used,
     * owned or not: a picture is no costume.
     */
    public function saveAvatar(Request $request): JsonResponse
    {
        $this->player($request);
        $rules = [
            'image' => ['required', 'string', 'starts_with:data:image/png;base64,', 'max:2000000'],
            'motion' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/i'],
            'position' => ['required', 'numeric', 'min:0', 'max:1'],
            'expression' => ['nullable', 'integer', 'min:0', 'max:11'],
            'yaw' => ['required', 'numeric', 'min:-180', 'max:180'],
            'pitch' => ['required', 'numeric', 'min:-60', 'max:60'],
            // The puchi moved in the model's units (Don-chan is about 30 tall) and sized: not the web editor's 0-1.
            'puchi_x' => ['required', 'numeric', 'min:-30', 'max:30'],
            'puchi_y' => ['required', 'numeric', 'min:-30', 'max:30'],
            'puchi_scale' => ['required', 'numeric', 'min:0.5', 'max:2'],
            'puchi_frame' => ['required', 'integer', 'min:0', 'max:1'],
        ];
        foreach (array_keys(self::PARTS) as $part) {
            $rules[$part] = ['required', 'integer', 'min:0', 'max:65535'];
        }
        foreach (['face', 'body', 'limb'] as $color) {
            $rules["colors.{$color}"] = ['required', 'integer', 'min:0', 'max:'.(count(WaddamburoController::DON_COLORS) - 1)];
        }
        $input = $request->validate($rules);
        $user = $request->user();
        if (! AvatarImage::store($user, $input['image'])) {
            return response()->json(['result' => 'invalid'], 422);
        }
        // The web editor's columns (its camera in radians), and the make it never had.
        $user->forceFill([
            'avatar_updated_at' => now(),
            'avatar_costume' => (int) $input['kigurumi'],
            'avatar_head' => (int) $input['head'],
            'avatar_body' => (int) $input['body'],
            'avatar_make' => (int) $input['make'],
            'avatar_puchi' => (int) $input['puchi'],
            'avatar_color_face' => (int) $input['colors']['face'],
            'avatar_color_body' => (int) $input['colors']['body'],
            'avatar_color_limb' => (int) $input['colors']['limb'],
            'avatar_animation' => $input['motion'] ?? null,
            'avatar_animation_frame' => (float) $input['position'],
            'avatar_face_frame' => $input['expression'] ?? null,
            'avatar_camera_yaw' => deg2rad((float) $input['yaw']),
            'avatar_camera_pitch' => deg2rad((float) $input['pitch']),
            'avatar_puchi_x' => (float) $input['puchi_x'],
            'avatar_puchi_y' => (float) $input['puchi_y'],
            'avatar_puchi_scale' => (float) $input['puchi_scale'],
            'avatar_puchi_frame' => (int) $input['puchi_frame'],
        ])->save();
        $player = $user->player;
        DB::afterCommit(fn () => WdbProfileChanged::dispatch($player->refresh()));

        return response()->json(['result' => 'ok', 'url' => $user->avatar]);
    }

    /** @return array<string, mixed>|null */
    private function avatar(User $user): ?array
    {
        if ($user->avatar_updated_at === null || $user->avatar_make === null) {
            return $user->avatar === null ? null : ['url' => $user->avatar];
        }

        return [
            'url' => $user->avatar,
            'kigurumi' => (int) $user->avatar_costume,
            'head' => (int) $user->avatar_head,
            'body' => (int) $user->avatar_body,
            'make' => (int) $user->avatar_make,
            'puchi' => (int) $user->avatar_puchi,
            'colors' => ['face' => (int) $user->avatar_color_face, 'body' => (int) $user->avatar_color_body, 'limb' => (int) $user->avatar_color_limb],
            'motion' => $user->avatar_animation,
            'position' => (float) $user->avatar_animation_frame,
            'expression' => $user->avatar_face_frame,
            'yaw' => rad2deg((float) $user->avatar_camera_yaw),
            'pitch' => rad2deg((float) $user->avatar_camera_pitch),
            'puchi_x' => (float) $user->avatar_puchi_x,
            'puchi_y' => (float) $user->avatar_puchi_y,
            'puchi_scale' => (float) ($user->avatar_puchi_scale ?? 1),
            'puchi_frame' => (int) $user->avatar_puchi_frame,
        ];
    }

    /** Saves the presets, the one worn and the colours. Locked items are refused; hidden saved ones are kept. */
    public function update(Request $request, WaddamburoUnlocks $unlocks): JsonResponse
    {
        $player = $this->player($request);
        $count = PlayerCosmetic::PRESET_COUNT;
        $rules = [
            'active_preset' => ['required', 'integer', 'min:0', 'max:'.($count - 1)],
            'presets' => ['required', 'array', 'size:'.$count],
            'colors' => ['required', 'array'],
        ];
        foreach (array_keys(self::PARTS) as $part) {
            $rules["presets.*.{$part}"] = ['required', 'integer', 'min:0', 'max:65535'];
        }
        foreach (['face', 'body', 'limb'] as $color) {
            $rules["colors.{$color}"] = ['required', 'integer', 'min:0', 'max:'.(count(WaddamburoController::DON_COLORS) - 1)];
        }
        $input = $request->validate($rules);

        $locked = $unlocks->locked($player);
        $danLocked = $this->danLocked($player);
        $cosmetic = PlayerCosmetic::resolve($player->baid, PlayerCosmetic::WADDAMBURO);
        $saved = $cosmetic->normalizedPresets();
        $presets = [];
        foreach ($input['presets'] as $index => $named) {
            $preset = [];
            foreach (self::PARTS as $part => $column) {
                $preset[$column] = (int) $named[$part];
            }
            if ($preset !== WaddamburoUnlocks::visibleCostume($preset, $locked, $danLocked)) {
                return response()->json(['result' => 'locked'], 422);
            }
            // A saved item the editor showed as none (locked now) stays when the player left that part alone.
            $visible = WaddamburoUnlocks::visibleCostume($saved[$index], $locked, $danLocked);
            $presets[] = array_replace($saved[$index], array_diff_assoc($preset, $visible));
        }

        $active = (int) $input['active_preset'];
        $cosmetic->costume_presets = $presets;
        $cosmetic->active_costume_preset = $active;
        foreach ($presets[$active] as $column => $value) {
            $cosmetic->{$column} = $value;
        }
        $cosmetic->save();
        $player->update(['color_face' => $input['colors']['face'], 'color_body' => $input['colors']['body'], 'color_limb' => $input['colors']['limb']]);
        DB::afterCommit(fn () => WdbProfileChanged::dispatch($player->refresh()));

        return response()->json(['result' => 'ok']);
    }

    /** The Katsu shop: the wallet, and every good (songs with their stock musicid) with its price and whether it is owned. */
    public function katsuShop(Request $request, WaddamburoKatsuShop $shop): JsonResponse
    {
        $player = $this->player($request);
        $owned = $shop->owned($player);
        $songs = Song::query()->where('version', TaikoGameVersion::Green->value)
            ->whereIn('unique_id', collect($shop->items())->where(0, 1)->pluck(1))->get(['unique_id', 'music_id', 'title_en'])->keyBy('unique_id');
        $english = $request->query('lang') !== 'ja';

        return response()->json([
            'medals' => $shop->wallet($player->baid),
            'per_credit' => WaddamburoKatsuShop::MEDALS_PER_CREDIT,
            'goods' => array_map(fn (array $item): array => [
                'type' => $item[0],
                'id' => $item[1],
                // Songs in English when the game asks so and the song has an English title.
                'name' => $item[0] === 1 && $english ? ($songs->get($item[1])?->title_en ?: $item[2]) : $item[2],
                'price' => WaddamburoKatsuShop::PRICES[$item[0]],
                'owned' => isset($owned[$item[0].':'.$item[1]]),
                'version' => $item[3],
                'music_id' => $item[0] === 1 ? $songs->get($item[1])?->music_id : null,
            ], $shop->items()),
        ]);
    }

    public function buyKatsu(Request $request, WaddamburoKatsuShop $shop): JsonResponse
    {
        $player = $this->player($request);
        $input = $request->validate(['type' => ['required', 'integer'], 'id' => ['required', 'integer']]);

        return $this->bought($player, $shop->buy($player, (int) $input['type'], (int) $input['id']), fn () => $shop->wallet($player->baid));
    }

    /** The title parts gacha and builder: banners, connectors, the player's parts, the title worn. */
    public function gacha(Request $request, WaddamburoKatsuShop $shop, WaddamburoTitleGacha $gacha): JsonResponse
    {
        $player = $this->player($request);
        $data = $gacha->data();
        $cosmetic = PlayerCosmetic::resolve($player->baid, PlayerCosmetic::WADDAMBURO);

        return response()->json([
            'medals' => $shop->wallet($player->baid),
            'price' => WaddamburoTitleGacha::PRICE,
            'banners' => array_map(fn (array $banner): array => ['key' => $banner['key'], 'name' => $banner['name'], 'parts' => count($banner['parts'])],
                $data['banners']),
            'connectors' => $data['b'],
            'owned' => $gacha->ownedParts($player),
            'title' => $cosmetic->title,
            'title_plate' => (int) $cosmetic->titleplate_id,
        ]);
    }

    /** One or five pulls: the parts drawn (each marked new or not) and the wallet; 409 short when the medals are. */
    public function pull(Request $request, WaddamburoKatsuShop $shop, WaddamburoTitleGacha $gacha): JsonResponse
    {
        $player = $this->player($request);
        $input = $request->validate(['banner' => ['required', 'string', 'max:8'], 'count' => ['required', 'integer', 'in:1,5']]);
        $drawn = $gacha->pull($player, $input['banner'], (int) $input['count']);
        if ($drawn === null) {
            return response()->json(['result' => 'short', 'medals' => $shop->wallet($player->baid)], 409);
        }

        return response()->json(['result' => 'ok', 'drawn' => $drawn, 'medals' => $shop->wallet($player->baid)]);
    }

    /** Wears a title built from owned parts (part + connector + part; null parts leave that side empty) on a plate. */
    public function title(Request $request, WaddamburoTitleGacha $gacha): JsonResponse
    {
        $player = $this->player($request);
        $input = $request->validate([
            'first' => ['nullable', 'string', 'max:12'],
            'connector' => ['required', 'integer', 'min:0'],
            'second' => ['nullable', 'string', 'max:12'],
            'title_plate' => ['required', 'integer', 'min:0', 'max:'.PlayerCosmetic::CUSTOM_TITLE_PLATE_MAX_ID],
        ]);
        $title = $gacha->compose($player, $input['first'] ?? null, (int) $input['connector'], $input['second'] ?? null);
        if ($title === null) {
            return response()->json(['result' => 'unknown'], 422);
        }
        $cosmetic = PlayerCosmetic::resolve($player->baid, PlayerCosmetic::WADDAMBURO);
        $cosmetic->title = $title === '' ? null : $title;
        $cosmetic->titleplate_id = (int) $input['title_plate'];
        $cosmetic->save();
        DB::afterCommit(fn () => WdbProfileChanged::dispatch($player->refresh()));

        return response()->json(['result' => 'ok', 'title' => $cosmetic->title]);
    }

    /** The running event's exchange: tickets, the puchi sold for them, the puchi given for playing a song. */
    public function eventShop(Request $request, WaddamburoEvents $events): JsonResponse
    {
        $player = $this->player($request);
        $now = $events->at();
        $campaign = $events->campaign($now['index']);
        $owned = array_flip($events->owned($player->baid));
        $played = array_count_values($events->plays($player->baid, $now['index']));

        return response()->json([
            'event' => $events->current(),
            'tickets' => $events->tickets($player->baid, $now['index']),
            'puchi' => array_map(fn (int $id): array => ['id' => $id, 'name' => WaddamburoEvents::NAMES[$id] ?? '',
                'price' => $events->price($id), 'owned' => isset($owned[$id])], $campaign['puchi']),
            'plays' => array_map(fn (int $id, string $musicId): array => ['id' => $id, 'name' => WaddamburoEvents::NAMES[$id] ?? '',
                'music_id' => $musicId, 'owned' => isset($owned[$id])],
                array_keys($campaign['plays'] ?? []), array_values($campaign['plays'] ?? [])),
            // Plays that earned tickets, by musicid.
            'played' => (object) $played,
            // The event's songs' titles (English when the game asks so and there is one), by musicid.
            'titles' => (object) $this->songTitles(array_merge($events->current()['music_ids'], array_values($campaign['plays'] ?? [])),
                $request->query('lang') !== 'ja'),
        ]);
    }

    public function buyEvent(Request $request, WaddamburoEvents $events): JsonResponse
    {
        $player = $this->player($request);
        $input = $request->validate(['id' => ['required', 'integer']]);

        return $this->bought($player, $events->buy($player, (int) $input['id']),
            fn () => $events->tickets($player->baid, $events->at()['index']), 'tickets');
    }

    /**
     * @param  list<string>  $musicIds
     * @return array<string, string>
     */
    private function songTitles(array $musicIds, bool $english): array
    {
        return Song::query()->where('version', TaikoGameVersion::Green->value)->whereIn('music_id', $musicIds)
            ->get(['music_id', 'title', 'title_en'])
            ->mapWithKeys(fn (Song $song): array => [$song->music_id => $english && $song->title_en ? $song->title_en : $song->title])->all();
    }

    /** A purchase's answer: ok, or 409 owned / short, 404 unknown; with the wallet after it. */
    private function bought(Player $player, string $result, \Closure $wallet, string $currency = 'medals'): JsonResponse
    {
        if ($result === 'ok') {
            // The games signed in as this player re-read the profile: what was bought unlocks.
            WdbProfileChanged::dispatch($player->refresh());
        }

        return response()->json(['result' => $result, $currency => $wallet()], match ($result) {
            'ok' => 200,
            'unknown' => 404,
            default => 409,
        });
    }

    /** @param array<string, int> $preset @return array<string, int> */
    private function named(array $preset): array
    {
        return array_map(fn (string $column): int => (int) ($preset[$column] ?? 0), self::PARTS);
    }

    /**
     * The costume names (database/data/costume-names*.json, from Nijiiro's word list; English ours), by part and id.
     *
     * @return array<string, object>
     */
    private function names(bool $japanese): array
    {
        $read = fn (string $file): array => File::exists($path = database_path("data/{$file}")) ? json_decode(File::get($path), true) : [];
        $official = $read('costume-names.json');
        $names = $japanese ? $official : array_replace_recursive($official, $read('costume-names.en.json'));

        return array_map(fn (array $byId): object => (object) $byId, $this->makeNamed($names));
    }

    /** @param array<string, mixed> $byPart @return array<string, mixed> */
    private function makeNamed(array $byPart): array
    {
        if (array_key_exists('face', $byPart)) {
            $byPart['make'] = $byPart['face'];
            unset($byPart['face']);
        }

        return $byPart;
    }

    private function danLocked(Player $player): bool
    {
        return app(WaddamburoDanRank::class)->selected($player) === null;
    }

    /** The home account's player; cabinets have Green's own entry screens. */
    private function player(Request $request): Player
    {
        abort_if($request->attributes->get(AuthenticateWaddamburo::CABINET) === true, 404);
        $player = $request->user()->player;
        abort_unless($player instanceof Player, 403, 'Your account does not have a Banapass yet.');

        return $player;
    }
}
