<?php

use App\Models\Player;
use App\Models\User;
use App\Models\WdbCabinet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function medal_fixture(): array
{
    $user = User::factory()->create();
    $player = Player::query()->create(['user_id' => $user->id]);

    return [$player, $user->createToken('medals', ['wdb'])->plainTextToken];
}

function medal_song(string $at, array $overrides = []): array
{
    return ['id' => (string) Str::uuid(), 'played_at' => $at, 'kind' => 'song', ...$overrides];
}

it('pays a home credit every three songs, with Green\'s daily, weekly and monthly bonuses', function (): void {
    [$player, $token] = medal_fixture();
    $this->travelTo('2026-11-21 12:00:00'); // the season of the plays below
    $send = fn (array $songs) => $this->withToken($token)->postJson('/api/wdb/medals/songs', ['songs' => $songs])->assertOk();

    // Two songs: no credit yet.
    $send([medal_song('2026-11-19T20:00:00+01:00'), medal_song('2026-11-19T20:05:00+01:00')])
        ->assertJson(['credits' => [], 'wallet' => 0]);

    // The third song: the first credit ever has every bonus (100 + 50 + 100 + 300).
    $third = medal_song('2026-11-19T20:10:00+01:00');
    $send([$third])->assertJson(['accepted' => [$third['id']], 'credits' => [
        ['medals' => 550, 'daily' => true, 'weekly' => true, 'monthly' => true],
    ], 'wallet' => 550]);

    // A re-send counts nothing; the credit was already announced.
    $send([$third])->assertJson(['accepted' => [$third['id']], 'credits' => [], 'wallet' => 550]);

    // Same day: 100. The next day by the player's own clock (still the 19th in UTC): daily. The next
    // week (Monday): daily + weekly. A new month: every bonus.
    $credit = fn (string $at) => $send([medal_song($at), medal_song($at), medal_song($at)])->json('credits.0.medals');
    expect($credit('2026-11-19T21:00:00+01:00'))->toBe(100)
        ->and($credit('2026-11-20T00:30:00+01:00'))->toBe(150)
        ->and($credit('2026-11-23T18:00:00+01:00'))->toBe(250)
        ->and($credit('2026-12-01T18:00:00+01:00'))->toBe(550);

    expect($player->refresh()->total_get_donmedal)->toBe(550 + 100 + 150 + 250 + 550);
});

it('pays an arcade credit once per credit id and a dan course on its own', function (): void {
    [$player, $token] = medal_fixture();
    $this->travelTo('2026-11-21 12:00:00'); // the season of the plays below
    $credit = (string) Str::uuid();

    $this->withToken($token)->postJson('/api/wdb/medals/songs', ['songs' => [
        medal_song('2026-11-19T20:00:00+01:00', ['credit_id' => $credit]),
        medal_song('2026-11-19T20:05:00+01:00', ['credit_id' => $credit]),
        medal_song('2026-11-19T20:30:00+01:00', ['kind' => 'dan']),
    ]])->assertOk()->assertJson(['credits' => [['medals' => 550], ['medals' => 100]], 'wallet' => 650]);
});

it('takes a cabinet\'s songs for the card on each song', function (): void {
    [$player] = medal_fixture();
    [$cabinet, $plain] = WdbCabinet::issue('Test cabinet', null);

    $this->withToken($plain)->postJson('/api/wdb/medals/songs', ['songs' => [
        medal_song('2026-11-19T20:00:00+09:00', ['baid' => $player->baid, 'credit_id' => (string) Str::uuid()]),
    ]])->assertOk()->assertJson(['credits' => [], 'wallet' => null]);

    expect($player->refresh()->total_get_donmedal)->toBe(550);
});

it('tells the game the wallet and the last paid day in the profile', function (): void {
    [$player, $token] = medal_fixture();
    $this->travelTo('2026-11-21 12:00:00'); // the season of the plays below
    $this->withToken($token)->getJson('/api/wdb/me')->assertOk()->assertJsonPath('medals', 0)->assertJsonPath('last_medal_day', null);

    $at = '2026-11-19T20:00:00+01:00';
    $this->withToken($token)->postJson('/api/wdb/medals/songs', ['songs' => [medal_song($at), medal_song($at), medal_song($at)]]);
    $this->withToken($token)->getJson('/api/wdb/me')->assertOk()->assertJsonPath('medals', 550)
        ->assertJsonPath('last_medal_day', '2026-11-19');
});

it('sells this season\'s goods for medals, once each', function (): void {
    $this->travelTo('2026-11-19 12:00:00'); // the fall shop: 4 costumes at 500, 4 songs at 1300-1500
    [$player, $token] = medal_fixture();
    $at = '2026-11-19T20:00:00+01:00';
    $this->withToken($token)->postJson('/api/wdb/medals/songs', ['songs' => [medal_song($at), medal_song($at), medal_song($at)]]);
    \App\Models\Song::query()->create(['version' => 'green', 'song_no' => 855, 'music_id' => 'shopsong', 'unique_id' => 855, 'title' => 'Shop song', 'genre' => 'namco_original', 'partsset' => 'A3']);

    $this->withToken($token)->getJson('/api/wdb/shop')->assertOk()
        ->assertJsonPath('season_id', 3)->assertJsonPath('telop', 'Fall reward shop')->assertJsonPath('medals', 550)
        ->assertJsonPath('goods.0', ['no' => 1, 'type' => 5, 'id' => 53, 'price' => 500, 'owned' => false, 'music_id' => null])
        ->assertJsonPath('goods.4.music_id', 'shopsong');

    $buy = fn (int $no) => $this->withToken($token)->postJson('/api/wdb/shop/purchase', ['no' => $no]);
    $buy(1)->assertOk()->assertJson(['result' => 'ok', 'medals' => 50]);
    $buy(1)->assertStatus(409)->assertJson(['result' => 'owned']);
    $buy(2)->assertStatus(409)->assertJson(['result' => 'short', 'medals' => 50]);

    $this->withToken($token)->getJson('/api/wdb/shop')->assertJsonPath('goods.0.owned', true)->assertJsonPath('goods.1.owned', false);
    expect($player->refresh()->total_use_donmedal)->toBe(500);
});

it('starts the wallet again each shop season, and pays every bonus on the season\'s first credit', function (): void {
    $this->travelTo('2026-11-19 12:00:00'); // fall (from 09-04)
    [$player, $token] = medal_fixture();
    $send = fn (string $at) => $this->withToken($token)->postJson('/api/wdb/medals/songs',
        ['songs' => [medal_song($at), medal_song($at), medal_song($at)]])->assertOk();
    $send('2026-11-19T20:00:00+01:00');
    $this->withToken($token)->getJson('/api/wdb/me')->assertJsonPath('medals', 550);

    // A last fall credit on Friday 12-04; winter starts on 12-05: the fall medals are gone, and Sunday's credit (same week
    // and month as Friday's) still pays every bonus, being the season's first.
    $this->travelTo('2026-12-04 12:00:00');
    $send('2026-12-04T20:00:00+01:00');
    $this->travelTo('2026-12-06 12:00:00');
    $this->withToken($token)->getJson('/api/wdb/me')->assertJsonPath('medals', 0);
    $send('2026-12-06T10:00:00+01:00')->assertJson(['credits' => [['medals' => 550, 'daily' => true, 'weekly' => true, 'monthly' => true]]]);
    $this->withToken($token)->getJson('/api/wdb/me')->assertJsonPath('medals', 550);
});

it('fills the shop with the week\'s goods Green gives no way to earn, and locks them until bought', function (): void {
    $this->travelTo('2026-11-19 12:00:00'); // the fall shop: 4 costumes and 4 songs; the pool adds 7 costumes and 2 songs
    [$player, $token] = medal_fixture();
    $shop = fn () => $this->withToken($token)->getJson('/api/wdb/shop')->assertOk()->json('goods');
    $pool = app(\App\Services\WaddamburoShopPool::class);
    $today = $shop();
    $songs = fn (array $goods) => count(array_filter($goods, fn (array $item) => $item['type'] === 1));
    // reward_shop's areas: 11 costume boxes, 6 song boxes; nothing spills over.
    expect($today)->toHaveCount(17)->and($today[8]['no'])->toBe(9)
        ->and($songs($today))->toBe(6)->and(count($today) - $songs($today))->toBe(11);

    // The same all week (Thursday to Sunday); Monday the next ones, and a client still showing last week's is not sold them.
    $this->travelTo('2026-11-22 23:00:00');
    expect($shop()[8])->toBe($today[8]);
    $this->travelTo('2026-11-23 00:05:00');
    expect($shop()[8])->not->toBe($today[8]);
    $this->withToken($token)->postJson('/api/wdb/shop/purchase', ['no' => 9, 'type' => $today[8]['type'], 'id' => $today[8]['id']])
        ->assertNotFound();

    // Pool goods lock in "Only what I earned" (songs need their stock row to show up as musicids).
    \App\Models\PlayerCosmetic::create(['baid' => $player->baid, 'game_version' => 'waddamburo', 'wdb_earned_only' => true]);
    [$type, $id] = collect($pool->items())->first(fn (array $item) => $item[0] !== 1);
    expect(app(\App\Services\WaddamburoUnlocks::class)->locked($player->refresh())[\App\Services\WaddamburoUnlocks::TYPES[$type]])->toContain($id);
})->skip(fn () => ! file_exists(config('taiko_green.data_path').'/green/green_shop_pool.json'), 'needs the shop pool data file');

it('checks Green\'s condition titles at the end of a home credit', function (): void {
    [$player, $token] = medal_fixture();
    // Lemon (ynzlmn): J-POP, an alphabet title, the FOOD tag (60).
    $chart = \App\Models\WdbChart::query()->create(['sha256' => str_repeat('c', 64), 'notes' => 'x', 'title' => 'Lemon', 'course' => 3, 'source' => 'Stock']);
    $songId = DB::table('wdb_songs')->insertGetId(['family' => 'Namco', 'song_key' => 'ynzlmn', 'title' => 'Lemon', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('wdb_chart_song')->insert(['wdb_chart_id' => $chart->id, 'wdb_song_id' => $songId, 'source' => 'Stock', 'release' => '']);
    $song = function (bool $cleared, string $at) use ($player, $chart): array {
        $id = (string) Str::uuid();
        if ($cleared) {
            \App\Models\WdbPlay::query()->create([
                'id' => $id, 'baid' => $player->baid, 'wdb_chart_id' => $chart->id, 'mode' => 'normal', 'course' => 3, 'score' => 1,
                'great' => 100, 'good' => 0, 'miss' => 0, 'max_combo' => 100, 'rolls' => 0, 'gauge' => 50, 'cleared' => true,
                'scoring_version' => 1, 'engine_version' => 'test', 'played_at' => $at, 'replay' => 'inputs',
            ]);
        }

        return medal_song($at, ['id' => $id, 'chart_sha256' => $chart->sha256]);
    };
    $titles = fn () => array_map('intval', \App\Models\PlayerCosmetic::query()->where('baid', $player->baid)
        ->where('game_version', 'waddamburo')->value('unlocked_titles') ?? []);
    $upload = fn (array $songs) => $this->withToken($token)->postJson('/api/wdb/medals/songs', ['songs' => $songs])->assertOk();

    // A credit with a failed song: only the first play's title (106).
    $upload([$song(true, '2026-11-20T10:00:00+01:00'), $song(false, '2026-11-20T10:05:00+01:00'), $song(true, '2026-11-20T10:10:00+01:00')]);
    expect($titles())->toBe([106]);

    // Every song cleared (and full combo): clear all (131), all J-POP (144), all FOOD (181), all alphabet titles (151).
    $upload([$song(true, '2026-11-20T11:00:00+01:00'), $song(true, '2026-11-20T11:05:00+01:00'), $song(true, '2026-11-20T11:10:00+01:00')]);
    expect($titles())->toContain(106, 131, 144, 181, 151)->not->toContain(146);
})->skip(fn () => ! file_exists(config('taiko_green.data_path').'/green/green_title_conditions.json'), 'needs the Green title conditions data file');

it('counts official and linked community charts towards the titles, not unofficial ones, with Green\'s own title numbers', function (): void {
    [$player, $token] = medal_fixture();
    $songId = fn (string $key): int => DB::table('wdb_songs')->insertGetId(['family' => 'Namco', 'song_key' => $key, 'title' => $key, 'created_at' => now(), 'updated_at' => now()]);
    $credit = function (int $songId, string $source, bool $official, string $day) use ($token): void {
        $sha = hash('sha256', $day);
        $chart = \App\Models\WdbChart::query()->create(['sha256' => $sha, 'notes' => 'x', 'title' => 'x', 'course' => 3, 'source' => $source === 'Community' ? 'Tja' : $source]);
        $chart->forceFill(['is_stock' => $official])->save();
        DB::table('wdb_chart_song')->insert(['wdb_chart_id' => $chart->id, 'wdb_song_id' => $songId, 'source' => $source, 'release' => '']);
        $this->withToken($token)->postJson('/api/wdb/medals/songs', ['songs' => array_map(
            fn (int $i): array => medal_song("{$day}T10:0{$i}:00+01:00", ['id' => (string) Str::uuid(), 'chart_sha256' => $sha]), [0, 1, 2])])->assertOk();
    };
    $titles = fn () => array_map('intval', \App\Models\PlayerCosmetic::query()->where('baid', $player->baid)
        ->where('game_version', 'waddamburo')->value('unlocked_titles') ?? []);

    // Playing song 601 gives title 596, イカしたボーイ (the 524th named title), and its kigurumi 146.
    $music = collect(app(\App\Services\WaddamburoTitles::class)->musicInfo())->search(fn (array $song): bool => $song['uid'] === 601);
    $id = $songId($music);
    $credit($id, 'Nijiiro', false, '2026-11-20'); // an unofficial chart in the game's folder
    expect($titles())->not->toContain(596);
    $credit($id, 'Nijiiro', true, '2026-11-21');
    expect($titles())->toContain(596)->not->toContain(524);
    expect(app(\App\Services\WaddamburoUnlocks::class)->allows($player->refresh(), 3, 146))->toBeTrue();

    // A community chart of song 339: title 597.
    $credit($songId(collect(app(\App\Services\WaddamburoTitles::class)->musicInfo())->search(fn (array $song): bool => $song['uid'] === 339)), 'Community', false, '2026-11-22');
    expect($titles())->toContain(597);
})->skip(fn () => ! file_exists(config('taiko_green.data_path').'/green/green_title_conditions.json'), 'needs the Green title conditions data file');

it('hands out Nijiiro\'s titles and costume parts after each song, once', function (): void {
    [$player, $token] = medal_fixture();
    $unlocks = app(\App\Services\WaddamburoUnlocks::class);
    $play = function (string $key, string $at, bool $fc = false) use ($player, $token): void {
        $sha = hash('sha256', $key);
        $chart = \App\Models\WdbChart::query()->firstOrCreate(['sha256' => $sha], ['notes' => 'x', 'title' => $key, 'course' => 3, 'source' => 'Nijiiro']);
        $chart->forceFill(['is_stock' => true])->save();
        $song = DB::table('wdb_songs')->where('song_key', $key)->value('id')
            ?? DB::table('wdb_songs')->insertGetId(['family' => 'Namco', 'song_key' => $key, 'title' => $key, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('wdb_chart_song')->insertOrIgnore(['wdb_chart_id' => $chart->id, 'wdb_song_id' => $song, 'source' => 'Nijiiro', 'release' => '']);
        $id = (string) Str::uuid();
        \App\Models\WdbPlay::query()->create(['id' => $id, 'baid' => $player->baid, 'wdb_chart_id' => $chart->id, 'mode' => 'normal', 'course' => 3, 'score' => 1,
            'great' => 100, 'good' => 0, 'miss' => $fc ? 0 : 1, 'max_combo' => 100, 'rolls' => 0, 'gauge' => 50, 'cleared' => true,
            'scoring_version' => 1, 'engine_version' => 'test', 'played_at' => $at, 'replay' => 'inputs']);
        $this->withToken($token)->postJson('/api/wdb/medals/songs', ['songs' => [medal_song($at, ['id' => $id, 'chart_sha256' => $sha])]])->assertOk();
    };
    $rewards = fn (): array => collect($this->withToken($token)->postJson('/api/wdb/rewards/nijiiro/song')->assertOk()->json('rewards'))
        ->map(fn (array $reward): array => [$reward['type'], $reward['id']])->all();
    $file = json_decode(file_get_contents(config('taiko_green.data_path').'/green/nijiiro_reward_conditions.json'), true);
    $key = fn (int $uid): string => collect($file['songs'])->search(fn (array $song): bool => $song['uid'] === $uid);

    // No song yet: nothing. Song 966, only in Nijiiro: title 836 and 仮面ライダーセイバー (kigurumi 154), locked until then.
    expect($rewards())->toBe([])->and($unlocks->allows($player, 3, 154))->toBeFalse();
    $play($key(966), '2026-11-20T10:00:00+01:00');
    expect($rewards())->toBe([[0, 836], [3, 154]])->and($unlocks->allows($player->refresh(), 3, 154))->toBeTrue();
    // Green has no such costume: not among its rewards. Shown ones do not come back.
    expect($unlocks->pending($player))->toBe([]);
    $this->withToken($token)->postJson('/api/wdb/rewards/seen', ['items' => [[0, 836], [3, 154]]])->assertOk();
    expect($rewards())->toBe([]);

    // A full combo title needs the full combo.
    $title = collect($file['conditions'])->first(fn (array $condition): bool => $condition['kind'] === 'fc_any' && $condition['course'] === 3
        && collect($file['songs'])->contains('uid', $condition['uids'][0]));
    $play($key($title['uids'][0]), '2026-11-20T10:05:00+01:00');
    expect($rewards())->not->toContain([0, $title['title_id']]);
    $play($key($title['uids'][0]), '2026-11-20T10:10:00+01:00', fc: true);
    expect($rewards())->toContain([0, $title['title_id']]);

    // ボーカロイド曲 10回演奏 (73) comes with the tenth one, in the middle of a credit too; not shown then, it waits for a
    // song of the genre instead of coming with any other.
    $of = fn (string $genre): string => collect($file['songs'])->search(fn (array $song): bool => $song['genre'] === $genre);
    foreach (range(1, 10) as $i) {
        $play($of('ボーカロイド'), sprintf('2026-11-21T10:%02d:00+01:00', $i));
        expect(in_array([0, 73], $rewards(), true))->toBe($i === 10);
    }
    $play($of('ナムコオリジナル'), '2026-11-21T10:20:00+01:00');
    expect($rewards())->not->toContain([0, 73]);
    $play($of('ボーカロイド'), '2026-11-21T10:30:00+01:00');
    expect($rewards())->toContain([0, 73]);
})->skip(fn () => ! file_exists(config('taiko_green.data_path').'/green/nijiiro_reward_conditions.json'), 'needs the Nijiiro reward conditions data file');

it('gives the titles recorded under a wrong number their own', function (): void {
    [$player] = medal_fixture();
    $row = \App\Models\PlayerCosmetic::query()->updateOrCreate(['baid' => $player->baid, 'game_version' => 'waddamburo'], ['unlocked_titles' => [106, 360, 363, 524, 616]]);
    (require database_path('migrations/2026_12_27_170000_fix_waddamburo_title_numbers.php'))->up();
    expect($row->refresh()->unlocked_titles)->toBe([106, 360, 363, 524, 616, 364, 596, 760]);
});

it('checks the condition titles that ask for an option, the drum or the timer', function (): void {
    [$player, $token] = medal_fixture();
    // セイクリッド ルイン (struin, uniqueId 400): 白の覚醒 (297) stops the timer on another repdigit, 黒の覚醒 (298) on
    // 66/88/99 with あべこべ (option bit 64).
    $chart = \App\Models\WdbChart::query()->create(['sha256' => str_repeat('d', 64), 'notes' => 'x', 'title' => 'Sacred Ruin', 'course' => 3, 'source' => 'Stock']);
    $songId = DB::table('wdb_songs')->insertGetId(['family' => 'Namco', 'song_key' => 'struin', 'title' => 'Sacred Ruin', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('wdb_chart_song')->insert(['wdb_chart_id' => $chart->id, 'wdb_song_id' => $songId, 'source' => 'Stock', 'release' => '']);
    $song = function (string $at, int $options, ?int $seconds) use ($player, $chart): array {
        $id = (string) Str::uuid();
        \App\Models\WdbPlay::query()->create([
            'id' => $id, 'baid' => $player->baid, 'wdb_chart_id' => $chart->id, 'mode' => 'normal', 'course' => 3, 'score' => 1,
            'great' => 100, 'good' => 0, 'miss' => 0, 'max_combo' => 100, 'rolls' => 0, 'gauge' => 50, 'cleared' => true,
            'scoring_version' => 1, 'engine_version' => 'test', 'played_at' => $at, 'replay' => 'inputs', 'options' => $options,
        ]);

        return medal_song($at, ['id' => $id, 'chart_sha256' => $chart->sha256, 'side' => 0, 'select_seconds' => $seconds]);
    };
    $titles = fn () => array_map('intval', \App\Models\PlayerCosmetic::query()->where('baid', $player->baid)
        ->where('game_version', 'waddamburo')->value('unlocked_titles') ?? []);
    $upload = fn (array $songs) => $this->withToken($token)->postJson('/api/wdb/medals/songs', ['songs' => $songs])->assertOk();

    // 88 without あべこべ: neither.
    $upload([$song('2026-11-20T10:00:00+01:00', 0, 88), $song('2026-11-20T10:05:00+01:00', 0, null), $song('2026-11-20T10:10:00+01:00', 0, 50)]);
    expect($titles())->not->toContain(297)->not->toContain(298);

    $upload([$song('2026-11-20T11:00:00+01:00', 64, 88), $song('2026-11-20T11:05:00+01:00', 0, 77), $song('2026-11-20T11:10:00+01:00', 0, 50)]);
    expect($titles())->toContain(297, 298);
})->skip(fn () => ! file_exists(config('taiko_green.data_path').'/green/green_title_conditions.json'), 'needs the Green title conditions data file');

it('checks an arcade credit\'s titles when the game reports its end', function (): void {
    [$player, $token] = medal_fixture();
    // Lemon (ynzlmn): J-POP, the FOOD tag; clearing it as the whole credit earns 144 (kigurumi 43) and 181 (kigurumi 44).
    $chart = \App\Models\WdbChart::query()->create(['sha256' => str_repeat('e', 64), 'notes' => 'x', 'title' => 'Lemon', 'course' => 3, 'source' => 'Stock']);
    $songId = DB::table('wdb_songs')->insertGetId(['family' => 'Namco', 'song_key' => 'ynzlmn', 'title' => 'Lemon', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('wdb_chart_song')->insert(['wdb_chart_id' => $chart->id, 'wdb_song_id' => $songId, 'source' => 'Stock', 'release' => '']);
    $credit = (string) Str::uuid();
    $id = (string) Str::uuid();
    \App\Models\WdbPlay::query()->create([
        'id' => $id, 'baid' => $player->baid, 'wdb_chart_id' => $chart->id, 'mode' => 'normal', 'course' => 3, 'score' => 1,
        'great' => 100, 'good' => 0, 'miss' => 0, 'max_combo' => 100, 'rolls' => 0, 'gauge' => 50, 'cleared' => true,
        'scoring_version' => 1, 'engine_version' => 'test', 'played_at' => '2026-11-20T10:00:00+01:00', 'replay' => 'inputs',
    ]);
    $this->withToken($token)->postJson('/api/wdb/medals/songs', ['songs' => [
        medal_song('2026-11-20T10:00:00+01:00', ['id' => $id, 'credit_id' => $credit, 'chart_sha256' => $chart->sha256]),
    ]])->assertOk();

    $rewards = $this->withToken($token)->postJson('/api/wdb/medals/credit-end', ['credit_id' => $credit])->assertOk()->json('rewards');
    expect(collect($rewards)->map(fn (array $reward) => [$reward['type'], $reward['id']])->all())->toContain([3, 43], [3, 44]);
})->skip(fn () => ! file_exists(config('taiko_green.data_path').'/green/green_title_conditions.json'), 'needs the Green title conditions data file');

it('checks the first-song revival titles of an arcade credit', function (): void {
    [$player, $token] = medal_fixture();
    $chart = \App\Models\WdbChart::query()->create(['sha256' => str_repeat('f', 64), 'notes' => 'x', 'title' => 'Lemon', 'course' => 3, 'source' => 'Stock']);
    $songId = DB::table('wdb_songs')->insertGetId(['family' => 'Namco', 'song_key' => 'ynzlmn', 'title' => 'Lemon', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('wdb_chart_song')->insert(['wdb_chart_id' => $chart->id, 'wdb_song_id' => $songId, 'source' => 'Stock', 'release' => '']);
    $credit = (string) Str::uuid();
    $retry = (string) Str::uuid();
    \App\Models\WdbPlay::query()->create([
        'id' => $retry, 'baid' => $player->baid, 'wdb_chart_id' => $chart->id, 'mode' => 'normal', 'course' => 3, 'score' => 1,
        'great' => 90, 'good' => 10, 'miss' => 5, 'max_combo' => 50, 'rolls' => 0, 'gauge' => 30, 'cleared' => true,
        'scoring_version' => 1, 'engine_version' => 'test', 'played_at' => '2026-11-20T10:05:00+01:00', 'replay' => 'inputs',
    ]);
    // The first song failed (no play kept), its revival cleared.
    $this->withToken($token)->postJson('/api/wdb/medals/songs', ['songs' => [
        medal_song('2026-11-20T10:00:00+01:00', ['credit_id' => $credit, 'chart_sha256' => $chart->sha256]),
        medal_song('2026-11-20T10:05:00+01:00', ['id' => $retry, 'credit_id' => $credit, 'chart_sha256' => $chart->sha256]),
    ]])->assertOk();
    $this->withToken($token)->postJson('/api/wdb/medals/credit-end', ['credit_id' => $credit])->assertOk();

    $titles = array_map('intval', \App\Models\PlayerCosmetic::query()->where('baid', $player->baid)->where('game_version', 'waddamburo')->value('unlocked_titles') ?? []);
    expect($titles)->toContain(129)->not->toContain(128);
})->skip(fn () => ! file_exists(config('taiko_green.data_path').'/green/green_title_conditions.json'), 'needs the Green title conditions data file');
