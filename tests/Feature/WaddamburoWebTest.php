<?php

use App\Models\Player;
use App\Models\User;
use App\Models\WdbChart;
use App\Models\WdbPlay;
use App\Models\WdbSong;
use App\Services\WaddamburoRankAggregateService;
use App\Services\WaddamburoSongs;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function wdb_web_player(): Player
{
    $user = User::factory()->create();

    return Player::query()->create(['user_id' => $user->id, 'mydon_name' => 'どん'])->fresh('user');
}

/** A chart in its song (by title unless a song key is given), as uploads and imports file it. */
function wdb_web_chart(array $attributes, ?string $songKey = null): WdbChart
{
    $chart = WdbChart::query()->create($attributes);
    WaddamburoSongs::attach([['wdb_chart_id' => $chart->id, 'song_key' => $songKey, ...$attributes]]);

    return $chart;
}

function wdb_web_play(Player $player, WdbChart $chart, int $score, bool $cleared = true, int $good = 5, int $miss = 0): void
{
    WdbPlay::query()->create([
        'id' => (string) Str::uuid(), 'baid' => $player->baid, 'wdb_chart_id' => $chart->id, 'mode' => 'normal',
        'course' => $chart->course, 'score' => $score, 'great' => 100, 'good' => $good, 'miss' => $miss,
        'max_combo' => 100, 'rolls' => 0, 'gauge' => 40, 'cleared' => $cleared, 'scoring_version' => 1,
        'engine_version' => 'test', 'played_at' => now(), 'replay' => 'inputs', 'rescored_at' => now(),
    ]);
}

it('shows Waddamburo songs, leaderboards and boards, counting only ranked charts in the rankings', function (): void {
    $player = wdb_web_player();
    $oni = wdb_web_chart(['sha256' => str_repeat('a', 64), 'title' => 'Song', 'source' => 'TJA', 'course' => 3]);
    $hard = wdb_web_chart(['sha256' => str_repeat('b', 64), 'title' => 'Song', 'source' => 'TJA', 'course' => 2]);
    wdb_web_play($player, $oni, 800000);
    wdb_web_play($player, $oni, 900000, good: 0);
    wdb_web_play($player, $hard, 700000, cleared: false);

    $this->actingAs($player->user)->get('/waddamburo/songs')->assertSuccessful()->assertInertia(fn (Assert $page) => $page
        ->component('Songs')->where('gameVersion.value', 'waddamburo')->has('songs.data', 1)
        ->where('songs.data.0.play_count', 3));
    $this->actingAs($player->user)->get("/waddamburo/songs/{$oni->songs()->value('wdb_songs.id')}")->assertSuccessful()->assertInertia(fn (Assert $page) => $page
        ->component('SongDetail')->where('song.title', 'Song')->has('difficulties', 2)
        ->where('difficulties.1.level', 4)->where('difficulties.1.entries.0.score', 900000)
        ->where('difficulties.1.entries.0.crown', 3)
        // The best play's own counts (its 900000 had no Ok).
        ->where('difficulties.1.entries.0.counts.good', 100)->where('difficulties.1.entries.0.counts.ok', 0)
        ->where('difficulties.1.entries.0.counts.combo', 100));

    // Nothing is ranked yet: no standings, and the board keeps unranked plays for the owner only.
    auth()->logout();
    $this->get('/waddamburo/rankings')->assertInertia(fn (Assert $page) => $page->has('entries', 0));
    $this->get("/waddamburo/users/{$player->user_id}/board")->assertInertia(fn (Assert $page) => $page
        ->has('bestPerformances', 0));
    $this->actingAs($player->user)->get("/waddamburo/users/{$player->user_id}/board")
        ->assertInertia(fn (Assert $page) => $page->has('bestPerformances', 2)
            ->where('bestPerformances.0.counts_for_leaderboard', false));

    $oni->update(['ranked_at' => now()]);
    app(WaddamburoRankAggregateService::class)->recomputeChart($oni->id);
    $this->get('/waddamburo/rankings')->assertInertia(fn (Assert $page) => $page
        ->component('Rankings')->has('entries', 1)->where('entries.0.total_score', 900000)
        ->where('entries.0.crown_counts.dondaful', 1));
});

it('ranks players by their best plays\' pp, the same chart of several games once, and by total score on its own tab', function (): void {
    [$skilled, $busy] = [wdb_web_player(), wdb_web_player()];
    $chart = fn (string $id, string $title, string $source, ?string $pattern = null, ?string $song = null): WdbChart => wdb_web_chart(['sha256' => str_repeat($id, 64),
        'title' => $title, 'source' => $source, 'course' => 3, 'note_pattern' => $pattern, 'ranked_at' => now()], $song);
    $play = function (Player $player, WdbChart $chart, float $pp): void {
        wdb_web_play($player, $chart, 900000);
        WdbPlay::query()->where('baid', $player->baid)->where('wdb_chart_id', $chart->id)->update(['pp' => $pp]);
    };
    $hard = $chart('a', 'Hard', 'Stock', str_repeat('1', 32), 'hard');
    $copy = $chart('b', 'Hard on another game', 'Wii', str_repeat('1', 32));
    $retimed = $chart('c', 'Hard', 'Nijiiro', str_repeat('2', 32), 'hard');
    $second = $chart('d', 'Second', 'Stock');
    $unranked = $chart('e', 'Unranked', 'TJA');
    $unranked->update(['ranked_at' => null]);
    foreach ([[$hard, 300], [$copy, 290], [$retimed, 280], [$second, 100], [$unranked, 999]] as [$on, $pp]) {
        $play($skilled, $on, $pp);
    }
    foreach (range(0, 5) as $index) {
        $play($busy, $chart((string) $index, "Easy {$index}", 'Stock'), 50);
    }
    foreach ([$skilled, $busy] as $player) {
        app(WaddamburoRankAggregateService::class)->recompute($player);
    }
    // Precision weighs the best plays as pp does: 100 % on Hard, 50 % on Second; a bad retry does not count.
    WdbPlay::query()->where('baid', $skilled->baid)->where('wdb_chart_id', $hard->id)->update(['good' => 0]);
    WdbPlay::query()->where('baid', $skilled->baid)->where('wdb_chart_id', $second->id)->update(['great' => 0, 'good' => 100]);
    wdb_web_play($skilled, $hard, 100000, miss: 500);
    app(WaddamburoRankAggregateService::class)->recompute($skilled);

    $this->get('/waddamburo/rankings')->assertInertia(fn (Assert $page) => $page->where('by', 'pp')->where('entries.0.precision', 75.64)
        ->where('entries.0.user_id', $skilled->user_id)->where('entries.0.pp', 395)
        ->where('entries.1.pp', 264.91));
    $this->get('/waddamburo/rankings?by=score')->assertInertia(fn (Assert $page) => $page->where('by', 'score')
        ->where('entries.0.user_id', $busy->user_id));
    // The board lists what counts: Hard once.
    $this->actingAs($skilled->user)->get("/waddamburo/users/{$skilled->user_id}/board")->assertInertia(fn (Assert $page) => $page
        ->where('bestPerformances', fn ($bests): bool => collect($bests)->pluck('pp')->all() == [300, 100, 0]));
});

it('pages the rankings by 100 and always shows the viewer their own row', function (): void {
    $chart = wdb_web_chart(['sha256' => str_repeat('a', 64), 'title' => 'Song', 'course' => 3, 'ranked_at' => now()]);
    $last = null;
    foreach (range(1, 101) as $place) {
        $last = wdb_web_player();
        wdb_web_play($last, $chart, 1000000 - $place * 10);
    }
    app(WaddamburoRankAggregateService::class)->recomputeChart($chart->id);

    $this->get('/waddamburo/rankings')->assertInertia(fn (Assert $page) => $page->has('entries', 100)->where('own', null)
        ->where('pages', ['current' => 1, 'last' => 2, 'total' => 101]));
    $this->actingAs($last->user)->get('/waddamburo/rankings')->assertInertia(fn (Assert $page) => $page->has('entries', 100)
        ->where('own.rank', 101)->where('own.user_id', $last->user_id));
    // Past the end is the last page.
    $this->get('/waddamburo/rankings?page=9')->assertInertia(fn (Assert $page) => $page->has('entries', 1)
        ->where('entries.0.rank', 101)->where('pages.current', 2));
});

it('no longer serves the retired Extra pages', function (): void {
    $this->get('/extra/rankings')->assertNotFound();
});

it('lets admins rank a chart, which recomputes its players\' standings', function (): void {
    $admin = User::factory()->admin()->create();
    $player = wdb_web_player();
    $chart = wdb_web_chart(['sha256' => str_repeat('c', 64), 'title' => 'Ranked', 'course' => 3]);
    wdb_web_play($player, $chart, 850000);

    $this->actingAs($admin)->get('/waddamburo/admin/waddamburo-charts')->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->component('admin/WaddamburoCharts')->where('songs.data.0.charts.0.ranked', false));
    $this->actingAs($admin)->patch("/waddamburo/admin/waddamburo-charts/{$chart->id}", ['ranked' => true])->assertRedirect();

    expect($chart->fresh()->ranked_at)->not->toBeNull();
    $this->get('/waddamburo/rankings')->assertInertia(fn (Assert $page) => $page->where('entries.0.total_score', 850000));

    $this->actingAs($player->user)->patch("/waddamburo/admin/waddamburo-charts/{$chart->id}", ['ranked' => false])->assertForbidden();
});

it('lists Waddamburo songs with their charts for ranking, filtered by source and ranking state', function (): void {
    $admin = User::factory()->admin()->create();
    $player = wdb_web_player();
    $hard = wdb_web_chart(['sha256' => str_repeat('d', 64), 'title' => 'Song', 'source' => 'Stock', 'course' => 2, 'level' => 5], 'song');
    $oni = wdb_web_chart(['sha256' => str_repeat('e', 64), 'title' => 'Song', 'source' => 'Stock', 'course' => 3, 'level' => 8, 'ranked_at' => now()], 'song');
    $custom = wdb_web_chart(['sha256' => str_repeat('f', 64), 'title' => 'Custom', 'source' => 'Tja', 'course' => 3]);
    WdbChart::query()->create(['sha256' => str_repeat('0', 64)]);
    wdb_web_play($player, $oni, 850000);
    $song = $hard->songs()->value('wdb_songs.id');

    $this->actingAs($admin)->get('/waddamburo/admin/waddamburo-charts?source=Stock')->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->component('admin/WaddamburoCharts')
            ->where('sources', ['Stock', 'Tja'])->where('unlinkedCharts', 1)
            ->has('songs.data', 1)->where('songs.data.0.id', $song)
            ->where('songs.data.0.chart_count', 2)->where('songs.data.0.ranked_count', 1)->where('songs.data.0.plays_count', 1)
            ->where('songs.data.0.charts.0.id', $hard->id)->where('songs.data.0.charts.1.ranked', true));
    $this->actingAs($admin)->get('/waddamburo/admin/waddamburo-charts?ranked=none')
        ->assertInertia(fn (Assert $page) => $page->has('songs.data', 1)->where('songs.data.0.title', 'Custom'));
    $this->actingAs($admin)->get('/waddamburo/admin/waddamburo-charts?q='.str_repeat('d', 8))
        ->assertInertia(fn (Assert $page) => $page->has('songs.data', 1)->where('songs.data.0.id', $song));

    // Ranking the song ranks every chart of it, and its plays count.
    $this->actingAs($admin)->patch("/waddamburo/admin/waddamburo-songs/{$song}", ['ranked' => true])->assertRedirect();
    expect($hard->fresh()->ranked_at)->not->toBeNull()->and($custom->fresh()->ranked_at)->toBeNull();
    $this->get('/waddamburo/rankings')->assertInertia(fn (Assert $page) => $page->where('entries.0.total_score', 850000));
    $this->actingAs($player->user)->patch("/waddamburo/admin/waddamburo-songs/{$song}", ['ranked' => false])->assertForbidden();
});

it('imports and ranks exported stock and Nijiiro charts, skipping lines whose notes do not match', function (): void {
    $player = wdb_web_player();
    $notes = 'WDBC canonical notes';
    $sha256 = hash('sha256', $notes);
    // Uploaded before songs had keys, with a subtitle another machine's table did not have.
    $played = wdb_web_chart(['sha256' => $sha256, 'title' => '千本桜', 'subtitle' => '', 'source' => 'Stock', 'course' => 3]);
    wdb_web_play($player, $played, 900000);
    $line = fn (string $sha, string $source, string $key, ?string $subtitle = null): string => json_encode([
        'sha256' => $sha, 'notes' => base64_encode(gzencode($notes)), 'title' => '千本桜', 'song_key' => $key,
        'subtitle' => $subtitle, 'title_en' => 'Senbonzakura', 'source' => $source, 'course' => 3, 'level' => 9,
    ]);
    $export = tempnam(sys_get_temp_dir(), 'wdb');
    file_put_contents($export, gzencode(implode("\n", [
        $line($sha256, 'Stock', 'senbon', '黒うさP feat.初音ミク'),
        $line($sha256, 'Nijiiro', 'senbon'), // the same chart in Nijiiro
        $line(str_repeat('9', 64), 'Stock', 'forged'),
    ])."\n"));

    $this->artisan('app:import-waddamburo-charts', ['files' => [$export]])
        ->expectsOutput('Imported 2 charts, 2 official and ranked (1 invalid lines skipped).')->assertSuccessful();

    expect(WdbChart::query()->count())->toBe(1)
        ->and($played->fresh())->level->toBe(9)->ranked_at->not->toBeNull()->is_stock->toBeTrue()->title_en->toBe('Senbonzakura')
        // One song shipping the chart from both sources; the title-grouped song it came with is gone.
        ->and(WdbSong::query()->count())->toBe(1)
        ->and($played->songs()->orderBy('source')->pluck('source')->all())->toBe(['Nijiiro', 'Stock'])
        ->and(WdbSong::query()->value('subtitle'))->toBe('黒うさP feat.初音ミク');
    $this->get('/waddamburo/rankings')->assertInertia(fn (Assert $page) => $page->where('entries.0.total_score', 900000));
    $this->get('/waddamburo/songs?q=senbon')->assertInertia(fn (Assert $page) => $page->has('songs.data', 1)
        ->where('songs.data.0.play_count', 1)->where('songs.data.0.genre.label', 'Stock · Nijiiro'));
    $this->get('/waddamburo/songs?source=Nijiiro')->assertInertia(fn (Assert $page) => $page->has('songs.data', 1));
});

it('edits the Green Don-chan from the Waddamburo scope', function (): void {
    $player = wdb_web_player();

    $this->actingAs($player->user)->get('/waddamburo/settings/costumes')->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->component('settings/DonChan')->where('supported', true)
            ->where('taikoVersion.current.supports.costumeSlots', true));
});

it('finds songs by English title, filters by source and names osu! difficulties with their osu! links', function (): void {
    $player = wdb_web_player();
    $stock = wdb_web_chart(['sha256' => str_repeat('1', 64), 'title' => '千本桜', 'title_en' => 'Senbonzakura',
        'subtitle' => '黒うさP feat.初音ミク', 'source' => 'Stock', 'is_stock' => true, 'course' => 3]);
    $osu = wdb_web_chart(['sha256' => str_repeat('2', 64), 'title' => 'Osu Song', 'source' => 'OsuLazer',
        'course' => 3, 'difficulty' => 'Inner Oni', 'osu_beatmap_id' => 123, 'osu_beatmapset_id' => 45], 'set:45');
    wdb_web_play($player, $stock, 800000);
    wdb_web_play($player, $osu, 700000);

    $this->actingAs($player->user);
    $this->get('/waddamburo/songs?q=senbon')->assertInertia(fn (Assert $page) => $page
        ->has('songs.data', 1)->where('songs.data.0.title_en', 'Senbonzakura')
        ->where('songs.data.0.genre.label', 'Stock')->has('sources', 7));
    // Ranked songs are listed before anyone plays them.
    wdb_web_chart(['sha256' => str_repeat('3', 64), 'title' => 'Unplayed', 'source' => 'Nijiiro', 'is_stock' => true, 'course' => 3, 'ranked_at' => now()]);
    $this->get('/waddamburo/songs?source=Nijiiro')->assertInertia(fn (Assert $page) => $page
        ->has('songs.data', 1)->where('songs.data.0.title', 'Unplayed'));
    // Wii songs are official too, their own source.
    wdb_web_chart(['sha256' => str_repeat('4', 64), 'title' => 'さいたま２０００', 'source' => 'Wii', 'is_stock' => true, 'course' => 3, 'ranked_at' => now()]);
    $this->get('/waddamburo/songs?source=Wii')->assertInertia(fn (Assert $page) => $page
        ->has('songs.data', 1)->where('songs.data.0.genre.label', 'Wii'));
    $this->get('/waddamburo/songs?source=OsuLazer')->assertInertia(fn (Assert $page) => $page
        ->has('songs.data', 1)->where('songs.data.0.genre.label', 'osu!lazer')->where('filters.source', 'OsuLazer'));
    $this->get("/waddamburo/songs/{$osu->songs()->value('wdb_songs.id')}")->assertInertia(fn (Assert $page) => $page
        ->where('song.external_url', 'https://osu.ppy.sh/beatmapsets/45')
        ->where('difficulties.0.name', 'Inner Oni')
        ->where('difficulties.0.external_url', 'https://osu.ppy.sh/beatmapsets/45#taiko/123')
        ->where('recentPlays.0.difficulty', 'Inner Oni'));
});

it('merges stock and Nijiiro songs by song id, marking the charts only one of them ships', function (): void {
    $stockOni = wdb_web_chart(['sha256' => str_repeat('4', 64), 'title' => 'Ｄｒｅａｄｎｏｕｇｈｔ', 'source' => 'Stock', 'is_stock' => true, 'course' => 3, 'ranked_at' => now()], 'dreadn');
    WaddamburoSongs::attach([['wdb_chart_id' => $stockOni->id, 'song_key' => 'dreadn', 'source' => 'Nijiiro', 'title' => 'Dreadnought']]);
    wdb_web_chart(['sha256' => str_repeat('5', 64), 'title' => 'Dreadnought', 'source' => 'Nijiiro', 'is_stock' => true, 'course' => 4, 'ranked_at' => now()], 'dreadn');

    $song = WdbSong::query()->sole();
    expect($song->title)->toBe('Dreadnought');
    $this->get("/waddamburo/songs/{$song->id}")->assertInertia(fn (Assert $page) => $page
        ->where('song.sources', ['Stock', 'Nijiiro'])->has('difficulties', 2)
        ->where('difficulties.0.sources', ['Stock', 'Nijiiro'])
        ->where('difficulties.1.sources', ['Nijiiro']));
});

it('shows custom charts only to the players who played them, with everyone\'s scores on them', function (): void {
    $player = wdb_web_player();
    $rival = wdb_web_player();
    $stranger = wdb_web_player();
    $stock = wdb_web_chart(['sha256' => str_repeat('6', 64), 'title' => 'Official', 'source' => 'Nijiiro', 'course' => 3,
        'is_stock' => true, 'ranked_at' => now()], 'offic');
    // A chart added to the same song by a modded install, and a song of custom charts only.
    $extra = wdb_web_chart(['sha256' => str_repeat('7', 64), 'title' => 'Official', 'source' => 'Nijiiro', 'course' => 4], 'offic');
    $custom = wdb_web_chart(['sha256' => str_repeat('8', 64), 'title' => 'Community', 'source' => 'Nijiiro', 'course' => 3], 'commun');
    wdb_web_play($player, $stock, 800000);
    wdb_web_play($player, $extra, 700000);
    wdb_web_play($player, $custom, 900000);
    wdb_web_play($rival, $custom, 950000);
    $official = $stock->songs()->value('wdb_songs.id');
    $community = $custom->songs()->value('wdb_songs.id');

    // Guests and players who never played them see the stock charts alone.
    foreach ([null, $stranger->user] as $viewer) {
        $request = $viewer === null ? $this : $this->actingAs($viewer);
        $request->get('/waddamburo/songs')->assertInertia(fn (Assert $page) => $page
            ->has('songs.data', 1)->where('songs.data.0.title', 'Official')->where('songs.data.0.play_count', 1));
        $request->get("/waddamburo/songs/{$official}")->assertInertia(fn (Assert $page) => $page
            ->has('difficulties', 1)->where('difficulties.0.level', 4)->has('recentPlays', 1)->where('summary.total_plays', 1));
        $request->get("/waddamburo/songs/{$community}")->assertNotFound();
        $request->get("/waddamburo/users/{$player->user_id}/board")->assertInertia(fn (Assert $page) => $page
            ->has('bestPerformances', 1)->has('recentPlays', 1));
    }

    // Guests can't find the custom chart under its badge either.
    $this->get('/waddamburo/songs?source=Custom')->assertInertia(fn (Assert $page) => $page->has('songs.data', 0));

    // A player who played a custom chart sees it, as Custom, with its other players' scores and their plays of it.
    $this->actingAs($rival->user)->get('/waddamburo/songs')->assertInertia(fn (Assert $page) => $page->has('songs.data', 2));
    $this->actingAs($rival->user)->get('/waddamburo/songs?source=Nijiiro')->assertInertia(fn (Assert $page) => $page
        ->has('songs.data', 1)->where('songs.data.0.title', 'Official'));
    $this->actingAs($rival->user)->get('/waddamburo/songs?source=Custom')->assertInertia(fn (Assert $page) => $page
        ->has('songs.data', 1)->where('songs.data.0.genre.label', 'Custom'));
    $this->actingAs($rival->user)->get("/waddamburo/songs/{$community}")->assertInertia(fn (Assert $page) => $page
        ->where('song.sources', ['Custom'])->where('difficulties.0.sources', ['Custom'])
        ->has('difficulties.0.entries', 2)->where('difficulties.0.entries.1.user_id', $player->user_id));
    // The player sees the custom difficulty beside the official one on the official song.
    $this->actingAs($player->user)->get("/waddamburo/songs/{$official}")->assertInertia(fn (Assert $page) => $page
        ->where('song.sources', ['Nijiiro', 'Custom'])->where('difficulties.1.sources', ['Custom']));
    $this->actingAs($rival->user)->get("/waddamburo/songs/{$official}")->assertInertia(fn (Assert $page) => $page->has('difficulties', 1));
    $this->actingAs($rival->user)->get("/waddamburo/users/{$player->user_id}/board")->assertInertia(fn (Assert $page) => $page
        ->has('bestPerformances', 2)->where('bestPerformances.0.counts_for_leaderboard', false));

    // Admins see every played chart.
    $this->actingAs(User::factory()->admin()->create())->get("/waddamburo/songs/{$official}")
        ->assertInertia(fn (Assert $page) => $page->has('difficulties', 2));

    // Ranking a custom chart publishes it.
    $custom->update(['ranked_at' => now()]);
    $this->get("/waddamburo/songs/{$community}")->assertSuccessful();
});

it('makes only the charts of the Nijiiro dumps official, keeping every other chart\'s plays', function (): void {
    $player = wdb_web_player();
    $notes = fn (string $name): string => 'WDBC '.$name;
    $sha = fn (string $name): string => hash('sha256', $notes($name));
    $line = fn (string $name, string $source, string $key): string => json_encode(['sha256' => $sha($name),
        'notes' => base64_encode(gzencode($notes($name))), 'title' => $name, 'song_key' => $key, 'source' => $source, 'course' => 3, 'level' => 9]);
    // An earlier import from a repack made these official: its own chart of a stock song, and a Green chart it ships.
    $repack = wdb_web_chart(['sha256' => str_repeat('a', 64), 'title' => 'Repack', 'source' => 'Nijiiro', 'course' => 3, 'is_stock' => true, 'ranked_at' => now()], 'stock1');
    wdb_web_play($player, $repack, 700000);
    $green = wdb_web_chart(['sha256' => str_repeat('b', 64), 'title' => 'Old', 'source' => 'Stock', 'course' => 3, 'is_stock' => true, 'ranked_at' => now()], 'oldsng');
    WaddamburoSongs::attach([['wdb_chart_id' => $green->id, 'song_key' => 'oldsng', 'source' => 'Nijiiro', 'title' => 'Old']]);
    $file = function (array $lines): string {
        $export = tempnam(sys_get_temp_dir(), 'wdb');
        file_put_contents($export, gzencode(implode("\n", $lines)."\n"));

        return $export;
    };
    $old = $file([$line('in08', 'Nijiiro', 'removd')]);
    $new = $file([$line('in39', 'Nijiiro', 'stock1'), $line('both', 'Stock', 'bothsg'), $line('both', 'Nijiiro', 'bothsg')]);

    $this->artisan('app:import-waddamburo-charts', ['files' => [$old, $new], '--nijiiro-dumps' => true])
        ->expectsOutput("Nijiiro dumps: 3 charts official, 1 others made custom, 1 marked as Green's only.")->assertSuccessful();

    $chart = fn (string $name): WdbChart => WdbChart::query()->where('sha256', $sha($name))->firstOrFail();
    $sources = fn (WdbChart $chart) => DB::table('wdb_chart_song')->where('wdb_chart_id', $chart->id)->pluck('source')->sort()->values()->all();
    foreach (['in08', 'in39', 'both'] as $official) {
        expect($chart($official))->is_stock->toBeTrue()->ranked_at->not->toBeNull();
    }
    expect($repack->fresh())->is_stock->toBeFalse()->ranked_at->toBeNull()
        ->and($repack->plays()->count())->toBe(1)
        ->and($green->fresh())->is_stock->toBeTrue()->ranked_at->not->toBeNull()
        ->and($sources($green))->toBe(['Stock'])
        ->and($sources($chart('both')))->toBe(['Nijiiro', 'Stock']);
});

it('leaves Nijiiro charts alone without --nijiiro-dumps, whose lines are then not official', function (): void {
    $kept = wdb_web_chart(['sha256' => str_repeat('a', 64), 'title' => 'Kept', 'source' => 'Nijiiro', 'course' => 3, 'is_stock' => true, 'ranked_at' => now()], 'kept');
    $notes = 'WDBC plain';
    $export = tempnam(sys_get_temp_dir(), 'wdb');
    file_put_contents($export, gzencode(json_encode(['sha256' => hash('sha256', $notes), 'notes' => base64_encode(gzencode($notes)),
        'title' => 'Plain', 'song_key' => 'plain', 'source' => 'Nijiiro', 'course' => 3])."\n"));

    $this->artisan('app:import-waddamburo-charts', ['files' => [$export]])
        ->expectsOutput('Imported 1 charts, 0 official and ranked (0 invalid lines skipped).')->assertSuccessful();

    expect($kept->fresh())->is_stock->toBeTrue()->ranked_at->not->toBeNull()
        ->and(WdbChart::query()->where('sha256', hash('sha256', $notes))->sole())->is_stock->toBeFalse()->ranked_at->toBeNull();
});

it('refuses a chart export it cannot read', function (): void {
    $this->artisan('app:import-waddamburo-charts', ['files' => ['/nonexistent/export.jsonl.gz']])
        ->expectsOutput('Cannot read /nonexistent/export.jsonl.gz.')->assertFailed();
});

it('dates a board\'s last play from the charts its viewer may see', function (): void {
    $player = wdb_web_player();
    $rival = wdb_web_player();
    $stock = wdb_web_chart(['sha256' => str_repeat('1', 64), 'title' => 'Official', 'source' => 'Nijiiro', 'course' => 3,
        'is_stock' => true, 'ranked_at' => now()], 'offic');
    $custom = wdb_web_chart(['sha256' => str_repeat('2', 64), 'title' => 'Community', 'source' => 'Nijiiro', 'course' => 3], 'commun');
    $this->travelTo('2026-10-01 12:00:00');
    wdb_web_play($player, $stock, 800000);
    $this->travelTo('2026-10-02 12:00:00');
    wdb_web_play($player, $custom, 900000);
    wdb_web_play($rival, $custom, 900000);

    $this->get("/waddamburo/users/{$player->user_id}/board")->assertInertia(fn (Assert $page) => $page
        ->where('profile.last_played_at', fn ($playedAt) => str_starts_with((string) $playedAt, '2026-10-01')));
    $this->actingAs($rival->user)->get("/waddamburo/users/{$player->user_id}/board")->assertInertia(fn (Assert $page) => $page
        ->where('profile.last_played_at', fn ($playedAt) => str_starts_with((string) $playedAt, '2026-10-02')));
});

it('keeps custom charts ranked when the unranking is not confirmed', function (): void {
    $custom = wdb_web_chart(['sha256' => str_repeat('a', 64), 'title' => 'Community', 'source' => 'Nijiiro', 'course' => 3, 'ranked_at' => now()], 'commun');
    $export = tempnam(sys_get_temp_dir(), 'wdb');
    file_put_contents($export, gzencode(''));

    $this->artisan('app:import-waddamburo-charts', ['files' => [$export], '--unrank-custom' => true])
        ->expectsConfirmation('Unrank 1 ranked charts that are not official, including any an admin ranked by hand?', 'no')
        ->expectsOutput('Unranked 0 charts that are not stock.')->assertSuccessful();
    expect($custom->fresh()->ranked_at)->not->toBeNull();

    $this->artisan('app:import-waddamburo-charts', ['files' => [$export], '--unrank-custom' => true, '--force' => true])
        ->expectsOutput('Unranked 1 charts that are not stock.')->assertSuccessful();
    expect($custom->fresh()->ranked_at)->toBeNull();
});

it('lets admins mark charts and songs official, which ranks them, or custom, which keeps their ranking', function (): void {
    $admin = User::factory()->admin()->create();
    $player = wdb_web_player();
    $oni = wdb_web_chart(['sha256' => str_repeat('a', 64), 'title' => 'Late', 'source' => 'Nijiiro', 'course' => 3], 'late');
    $ura = wdb_web_chart(['sha256' => str_repeat('b', 64), 'title' => 'Late', 'source' => 'Nijiiro', 'course' => 4, 'ranked_at' => now()], 'late');
    wdb_web_play($player, $oni, 800000);
    $song = $oni->songs()->value('wdb_songs.id');

    $this->actingAs($admin)->patch("/waddamburo/admin/waddamburo-charts/{$oni->id}", ['official' => true])->assertRedirect();
    expect($oni->fresh())->is_stock->toBeTrue()->ranked_at->not->toBeNull();
    $this->get('/waddamburo/rankings')->assertInertia(fn (Assert $page) => $page->where('entries.0.total_score', 800000));
    $this->actingAs($admin)->get('/waddamburo/admin/waddamburo-charts?official=some')->assertInertia(fn (Assert $page) => $page
        ->has('songs.data', 1)->where('songs.data.0.official_count', 1)->where('songs.data.0.charts.0.stock', true));

    $this->actingAs($admin)->patch("/waddamburo/admin/waddamburo-songs/{$song}", ['official' => true])->assertRedirect();
    $this->actingAs($admin)->patch("/waddamburo/admin/waddamburo-songs/{$song}", ['official' => false])->assertRedirect();
    expect($oni->fresh())->is_stock->toBeFalse()->ranked_at->not->toBeNull()
        ->and($ura->fresh())->is_stock->toBeFalse()->ranked_at->not->toBeNull();

    $this->actingAs($admin)->patch("/waddamburo/admin/waddamburo-charts/{$oni->id}", [])->assertSessionHasErrors(['ranked', 'official']);
    $this->actingAs($player->user)->patch("/waddamburo/admin/waddamburo-charts/{$oni->id}", ['official' => true])->assertForbidden();
});

it('marks the charts a branched chart replaces legacy, unranked for good, their plays shown under the new chart', function (): void {
    $player = wdb_web_player();
    // What older clients uploaded and an earlier import ranked: the 譜面分岐 chart read as its normal route.
    $oldNotes = 'WDBC normal route';
    $old = wdb_web_chart(['sha256' => hash('sha256', $oldNotes), 'notes' => gzencode($oldNotes), 'title' => '十露盤２０００',
        'source' => 'Stock', 'course' => 3, 'is_stock' => true, 'ranked_at' => now()], 'soroba');
    wdb_web_play($player, $old, 990000);
    $newNotes = 'WDBC with BRCH';
    $line = fn (string $notes, ?string $legacy): string => json_encode(array_filter([
        'sha256' => hash('sha256', $notes), 'legacy_sha256' => $legacy, 'notes' => base64_encode(gzencode($notes)),
        'title' => '十露盤２０００', 'song_key' => 'soroba', 'source' => 'Stock', 'course' => 3, 'level' => 9,
    ]));
    $export = tempnam(sys_get_temp_dir(), 'wdb');
    file_put_contents($export, gzencode($line($newNotes, $old->sha256)."\n"));

    $this->artisan('app:import-waddamburo-charts', ['files' => [$export]])
        ->expectsOutput('Marked 1 charts legacy (older clients\' reading of a branched chart).')->assertSuccessful();

    $new = WdbChart::query()->where('sha256', hash('sha256', $newNotes))->firstOrFail();
    expect($old->fresh())->legacy_at->not->toBeNull()->ranked_at->toBeNull()
        ->and($new->ranked_at)->not->toBeNull();
    // An older export listing the legacy chart again does not rank it back.
    file_put_contents($export, gzencode($line($oldNotes, null)."\n"));
    $this->artisan('app:import-waddamburo-charts', ['files' => [$export]])->assertSuccessful();
    expect($old->fresh()->ranked_at)->toBeNull();

    // The new chart's board, its legacy one folded under it; out of the rankings.
    auth()->logout();
    $this->get("/waddamburo/songs/{$new->songs()->value('wdb_songs.id')}")->assertInertia(fn (Assert $page) => $page
        ->has('difficulties', 1)->where('difficulties.0.id', $new->id)->has('difficulties.0.entries', 0)
        ->where('difficulties.0.legacy.0.id', $old->id)->where('difficulties.0.legacy.0.entries.0.score', 990000));
    $this->get('/waddamburo/rankings')->assertInertia(fn (Assert $page) => $page->has('entries', 0));
});

it('identifies AI battles from the displayed best play on the board', function (int $options, string $entries): void {
    $chart = wdb_web_chart(['sha256' => str_repeat('a', 64), 'title' => 'Synthetic battle', 'course' => 3, 'ranked_at' => now()]);
    $normalWinner = wdb_web_player();
    $aiWinner = wdb_web_player();
    wdb_web_play($normalWinner, $chart, 900000);
    wdb_web_play($normalWinner, $chart, 800000);
    wdb_web_play($aiWinner, $chart, 850000);
    wdb_web_play($aiWinner, $chart, 700000);
    WdbPlay::query()->whereIn('score', [800000, 850000])->update(['mode' => 'ai_battle']);
    WdbPlay::query()->update(['options' => $options]);
    $song = $chart->songs()->value('wdb_songs.id');

    $this->get("/waddamburo/songs/{$song}")->assertInertia(fn (Assert $page) => $page
        ->has("difficulties.0.{$entries}", 2)
        ->where("difficulties.0.{$entries}.0.user_id", $normalWinner->user_id)
        ->where("difficulties.0.{$entries}.0.mode", 'normal')
        ->where("difficulties.0.{$entries}.1.user_id", $aiWinner->user_id)
        ->where("difficulties.0.{$entries}.1.mode", 'ai_battle'));
})->with(['standard scores' => [0, 'entries'], 'Shin-uchi scores' => [2, 'entries']]);

it('files Wii and Wii U charts under the game\'s song, Standard and the outlier versions when the systems chart it differently', function (): void {
    $chart = fn (string $sha, int $course, string $source = 'Stock') => WdbChart::query()->create(
        ['sha256' => str_repeat($sha, 64), 'title' => 'アンパンマン', 'source' => $source, 'is_stock' => true, 'course' => $course, 'ranked_at' => now()]);
    $link = fn (WdbChart $chart, string $source, string $key, string $title = 'アンパンマンのマーチ') => WaddamburoSongs::attach(
        [['wdb_chart_id' => $chart->id, 'song_key' => $key, 'source' => $source, 'title' => $title]]);
    // Easy: one chart everywhere. Oni: the arcade's, also on Wii U and two Wii discs; another on the 2008 Wii disc.
    $easy = $chart('1', 0);
    $oni = $chart('2', 3);
    $wiiOni = $chart('3', 3, 'Wii');
    // A Wii disc's title (full-width, first) does not replace the arcade's.
    $link($easy, 'Wii', 'wii4:anp', 'ＡＮＰ　Ｗｉｉ');
    $link($easy, 'Stock', 'anp');
    $link($easy, 'Wii', 'wiiu3:anp', 'ＡＮＰ　Ｗｉｉ');
    $link($oni, 'Stock', 'anp');
    $link($oni, 'Wii', 'wiiu3:anp', 'ＡＮＰ　Ｗｉｉ');
    $link($oni, 'Wii', 'wii4:anp');
    $link($oni, 'Wii', 'wii5:anp');
    $link($wiiOni, 'Wii', 'wii1:anp');

    $song = WdbSong::query()->sole();
    expect($song)->family->toBe('Namco')->song_key->toBe('anp')->title->toBe('アンパンマンのマーチ')
        ->and(DB::table('wdb_chart_song')->where('wdb_chart_id', $oni->id)->orderBy('release')->pluck('source', 'release')->all())
        ->toBe(['' => 'Stock', 'wii4' => 'Wii', 'wii5' => 'Wii', 'wiiu3' => 'WiiU']);
    $this->get("/waddamburo/songs/{$song->id}")->assertInertia(fn (Assert $page) => $page
        ->where('song.sources', ['Stock', 'Wii', 'Wii U'])->has('difficulties', 2)
        ->where('difficulties.0.id', $easy->id)
        ->where('difficulties.1.id', $oni->id)
        // Standard: the systems sharing every chart they have; the 2008 disc's other Oni is the one outlier.
        ->where('versions', [
            ['key' => 'standard', 'label' => 'Standard: Stock · Wii Ketteiban · Wii Chou Goukaban · Wii U',
                'charts' => [1 => $easy->id, 4 => $oni->id], 'differs' => []],
            ['key' => 'wii1', 'label' => 'Wii (2008)', 'charts' => [4 => $wiiOni->id], 'differs' => [4]],
        ])
        ->has('boards', 3)->where("boards.{$wiiOni->id}.id", $wiiOni->id));
    // Wii and Wii U each filter the song list.
    $this->get('/waddamburo/songs?source=WiiU')->assertInertia(fn (Assert $page) => $page->has('songs.data', 1));
});

it('drops Stock links to arcade charts an export no longer lists, keeping played and legacy ones', function (): void {
    $player = wdb_web_player();
    $stock = fn (string $sha, array $extra = []) => wdb_web_chart(['sha256' => str_repeat($sha, 64), 'title' => 'Song', 'source' => 'Stock', 'is_stock' => true, 'course' => 3, ...$extra], 'song');
    $older = $stock('1');
    $played = $stock('2');
    $retired = $stock('3', ['legacy_at' => now()]);
    wdb_web_play($player, $played, 900000);
    $notes = 'WDBC green';
    $export = tempnam(sys_get_temp_dir(), 'wdb');
    file_put_contents($export, gzencode(json_encode(['sha256' => hash('sha256', $notes), 'notes' => base64_encode(gzencode($notes)),
        'title' => 'Song', 'song_key' => 'song', 'source' => 'Stock', 'course' => 3, 'level' => 9])."\n"));

    $this->artisan('app:import-waddamburo-charts', ['files' => [$export], '--prune-stock' => true])
        ->expectsOutput('Dropped 1 Stock links to arcade charts the game no longer plays.')->assertSuccessful();

    expect($older->songs()->count())->toBe(0)
        ->and($played->songs()->count())->toBe(1)
        ->and($retired->songs()->count())->toBe(1);
});

it('rates the ranked charts not rated yet and shows their most pp', function (): void {
    config(['services.waddamburo.scorer' => PHP_BINARY]); // any executable: the process is faked
    Process::fake(fn (PendingProcess $process) => Process::result(collect(explode("\n", trim((string) $process->input)))
        ->map(fn (string $line): array => json_decode($line, true))
        ->map(fn (array $chart): string => json_encode(['id' => $chart['id'],
            ...($chart['notes'] === base64_encode('bad') ? ['error' => 'Unreadable'] : ['pp_max' => 512.5])]))->implode("\n")));
    $chart = fn (string $id, string $notes, bool $ranked = true): WdbChart => wdb_web_chart(['sha256' => str_repeat($id, 64),
        'title' => "Song {$id}", 'source' => 'Stock', 'course' => 3, 'notes' => $notes, 'ranked_at' => $ranked ? now() : null]);
    [$good, $bad, $unranked] = [$chart('a', 'good'), $chart('b', 'bad'), $chart('c', 'good', false)];

    $this->artisan('app:rate-waddamburo-charts')->expectsOutput('Rated 2 chart(s).')->assertSuccessful();
    $this->artisan('app:rate-waddamburo-charts')->expectsOutput('Rated 0 chart(s).')->assertSuccessful();

    expect($bad->fresh()->pp_max)->toEqual(0)->and($unranked->fresh()->pp_max)->toBeNull();
    $this->get("/waddamburo/songs/{$good->songs()->value('wdb_songs.id')}")
        ->assertInertia(fn (Assert $page) => $page->where('difficulties.0.pp_max', 512.5));
});
