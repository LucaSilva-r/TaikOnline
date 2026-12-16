<?php

use App\Models\GameCard;
use App\Models\Player;
use App\Models\PlayerCosmetic;
use App\Models\PlayerShopItem;
use App\Models\User;
use App\Models\WdbMedalCredit;
use App\Services\WaddamburoKatsuShop;
use App\Services\WaddamburoTitleGacha;
use Illuminate\Support\Facades\Storage;

// The game's Don-chan room (pause menu): the costume editor, Katsu shop, title gacha and builder, event exchange.

function donPlayer(): array
{
    $user = User::factory()->create();
    $player = Player::query()->create(['user_id' => $user->id]);
    GameCard::query()->create(['access_code' => '12345678901234567893', 'baid' => $player->baid]);

    return [$player, $user->createToken('don', ['wdb'])->plainTextToken];
}

it('reads and saves the costume presets and colours, refusing locked items', function (): void {
    $this->travelTo('2026-11-19 12:00:00'); // the fall shop: body 132 is sold, so locked
    [$player, $token] = donPlayer();
    $don = $this->withToken($token)->getJson('/api/wdb/don')->assertOk()
        ->assertJsonPath('active_preset', 0)->assertJsonCount(3, 'presets')->assertJsonCount(63, 'palette')
        ->assertJsonPath('colors.body', 1)->assertJsonPath('dan_costume_locked', true)
        ->assertJsonPath('locked.body', fn (array $bodies) => in_array(132, $bodies, true))
        ->assertJsonPath('names.body.4', 'Ninja')->assertJsonPath('names.make', fn ($names) => count($names) > 10);
    $free = fn (string $part): int => collect(range(1, 400))->first(fn (int $id) => ! in_array($id, $don->json("locked.{$part}") ?? [], true));
    $make = $free('make');
    $body = $free('body');
    $preset = fn (int $body): array => ['kigurumi' => 0, 'head' => 0, 'body' => $body, 'make' => $make, 'puchi' => 0];

    $save = fn (int $body, int $kigurumi = 0) => $this->withToken($token)->putJson('/api/wdb/don', [
        'active_preset' => 1,
        'presets' => [$preset(0), ['kigurumi' => $kigurumi] + $preset($body), $preset(0)],
        'colors' => ['face' => 5, 'body' => 10, 'limb' => 62],
    ]);
    $save(132)->assertStatus(422)->assertJsonPath('result', 'locked');
    $save(0, PlayerCosmetic::DAN_COSTUME)->assertStatus(422); // no dan rank yet
    $save($body)->assertOk();

    $this->withToken($token)->getJson('/api/wdb/don')->assertJsonPath('active_preset', 1)
        ->assertJsonPath('presets.1.body', $body)->assertJsonPath('presets.1.make', $make)->assertJsonPath('colors.limb', 62);
    // The worn costume is the active preset's, as the profile sends it.
    $this->withToken($token)->getJson('/api/wdb/me')->assertJsonPath('look.costume.2', $body)->assertJsonPath('look.body', '#fe0000');
});

it('saves a profile picture the game drew, from any parts, and what it was made of', function (): void {
    Storage::fake('public');
    [$player, $token] = donPlayer();
    $this->withToken($token)->getJson('/api/wdb/don')->assertJsonPath('avatar', null);
    $image = imagecreatetruecolor(600, 600);
    ob_start();
    imagepng($image);
    $png = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    $avatar = ['image' => $png, 'kigurumi' => PlayerCosmetic::DAN_COSTUME, 'head' => 0, 'body' => 132, 'make' => 3, 'puchi' => 5,
        'colors' => ['face' => 1, 'body' => 2, 'limb' => 3], 'motion' => 'don_select_loop', 'position' => 0.25,
        'expression' => 4, 'yaw' => 30, 'pitch' => -10, 'puchi_x' => -12, 'puchi_y' => 5, 'puchi_scale' => 1.5, 'puchi_frame' => 1];

    $this->withToken($token)->postJson('/api/wdb/don/avatar', ['image' => 'data:image/png;base64,bm9wZQ=='] + $avatar)
        ->assertStatus(422)->assertJsonPath('result', 'invalid');
    $this->withToken($token)->postJson('/api/wdb/don/avatar', ['motion' => '../x'] + $avatar)->assertStatus(422);
    // Locked parts are fine: a picture is no costume.
    $this->withToken($token)->postJson('/api/wdb/don/avatar', $avatar)->assertOk()->assertJsonPath('result', 'ok');

    $user = $player->user;
    [$width] = getimagesizefromstring(Storage::disk('public')->get("avatars/{$user->id}.png"));
    expect($width)->toBe(512);
    $this->withToken($token)->getJson('/api/wdb/don')->assertJsonPath('avatar.body', 132)->assertJsonPath('avatar.make', 3)
        ->assertJsonPath('avatar.expression', 4)->assertJsonPath('avatar.puchi_x', -12)->assertJsonPath('avatar.puchi_scale', 1.5)->assertJsonPath('avatar.puchi_frame', 1)->assertJsonPath('avatar.motion', 'don_select_loop')
        ->assertJsonPath('avatar.yaw', fn ($yaw) => abs($yaw - 30) < 0.001)->assertJsonPath('avatar.url', fn ($url) => str_starts_with($url, '/storage/avatars/'));
});

it('is the home account\'s: no player, no room', function (): void {
    $user = User::factory()->create();
    $this->withToken($user->createToken('don', ['wdb'])->plainTextToken)->getJson('/api/wdb/don')->assertForbidden();
});

it('sells the Katsu shop to the game', function (): void {
    [$player, $token] = donPlayer();
    WdbMedalCredit::query()->create(['baid' => $player->baid, 'local_day' => '2026-11-20', 'season_id' => 0,
        'medals' => 0, 'daily' => false, 'weekly' => false, 'monthly' => false, 'katsu' => 600]);
    [$type, $id] = collect(app(WaddamburoKatsuShop::class)->items())->first(fn (array $item) => $item[0] === 3);

    $this->withToken($token)->getJson('/api/wdb/katsu-shop')->assertOk()->assertJsonPath('medals', 600)
        ->assertJsonPath('goods', fn (array $goods) => collect($goods)->contains(fn ($good) => $good['type'] === $type && $good['id'] === $id && ! $good['owned']));
    $buy = fn () => $this->withToken($token)->postJson('/api/wdb/katsu-shop/purchase', ['type' => $type, 'id' => $id]);
    $buy()->assertOk()->assertJsonPath('result', 'ok')->assertJsonPath('medals', 100);
    $buy()->assertStatus(409)->assertJsonPath('result', 'owned');
    $this->withToken($token)->postJson('/api/wdb/katsu-shop/purchase', ['type' => 3, 'id' => 999999])->assertNotFound();
    expect(PlayerShopItem::query()->where('baid', $player->baid)->count())->toBe(1);
})->skip(fn () => ! file_exists(config('taiko_green.data_path').'/green/green_katsu_shop.json'), 'needs the Katsu shop data file');

it('pulls the title gacha and wears a title built from the parts', function (): void {
    [$player, $token] = donPlayer();
    WdbMedalCredit::query()->create(['baid' => $player->baid, 'local_day' => '2026-11-20', 'season_id' => 0,
        'medals' => 0, 'daily' => false, 'weekly' => false, 'monthly' => false, 'katsu' => 110]);

    $drawn = $this->withToken($token)->postJson('/api/wdb/gacha/pull', ['banner' => 'G01', 'count' => 5])->assertOk()
        ->assertJsonPath('medals', 10)->assertJsonCount(5, 'drawn')->json('drawn');
    $this->withToken($token)->postJson('/api/wdb/gacha/pull', ['banner' => 'G01', 'count' => 1])->assertStatus(409)->assertJsonPath('result', 'short');

    $none = array_search('(なし)', app(WaddamburoTitleGacha::class)->data()['b'], true);
    $this->withToken($token)->getJson('/api/wdb/gacha')->assertOk()->assertJsonPath('price', WaddamburoTitleGacha::PRICE)
        ->assertJsonPath('owned.0.key', fn (string $key) => str_starts_with($key, 'G01:'));
    $this->withToken($token)->putJson('/api/wdb/title', ['first' => $drawn[0]['key'], 'connector' => $none, 'second' => null, 'title_plate' => 2])
        ->assertOk()->assertJsonPath('title', $drawn[0]['text']);
    $this->withToken($token)->putJson('/api/wdb/title', ['first' => 'G02:0', 'connector' => $none, 'title_plate' => 0])->assertStatus(422);
    $this->withToken($token)->getJson('/api/wdb/me')->assertJsonPath('title', $drawn[0]['text'])->assertJsonPath('title_plate', 2);
})->skip(fn () => ! file_exists(config('taiko_green.data_path').'/green/green_title_parts.json'), 'needs the title parts data file');

it('shows the running event\'s exchange', function (): void {
    [, $token] = donPlayer();
    $this->withToken($token)->getJson('/api/wdb/event/shop')->assertOk()->assertJsonPath('tickets', 0)
        ->assertJsonStructure(['event' => ['key', 'name', 'ends_at', 'music_ids'], 'puchi' => [['id', 'name', 'price', 'owned']], 'plays', 'played']);
    $this->withToken($token)->postJson('/api/wdb/event/purchase', ['id' => 999999])->assertNotFound();
})->skip(fn () => ! file_exists(config('taiko_green.data_path').'/green/musicinfo.xml'), 'needs Green\'s musicinfo.xml');
