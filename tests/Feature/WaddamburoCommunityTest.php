<?php

use App\Models\Player;
use App\Models\PlayerVersionStats;
use App\Models\User;
use App\Models\WdbChart;
use App\Models\WdbCommunitySlot;
use App\Models\WdbCommunitySong;
use App\Models\WdbDanCourse;
use App\Models\WdbPlay;
use App\Models\WdbSong;
use App\Services\WaddamburoCommunity;
use App\Services\WaddamburoRankAggregateService;
use App\Services\WaddamburoSongs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->root = storage_path('framework/testing/community-'.Str::uuid());
    File::ensureDirectoryExists("{$this->root}/repository");
    File::put("{$this->root}/reader", community_reader());
    chmod("{$this->root}/reader", 0755);
    config(['services.waddamburo.scorer' => "{$this->root}/reader", 'services.waddamburo.community' => "{$this->root}/data"]);
    Http::fake(['*' => Http::response([], 500)]);
    community_git('init', '-q');
    // As the real server: any object can be asked for by its id.
    community_git('config', 'uploadpack.allowFilter', 'true');
    community_git('config', 'uploadpack.allowAnySHA1InWant', 'true');
});

afterEach(fn () => File::deleteDirectory($this->root));

function community_git(string ...$arguments): void
{
    Process::path(test()->root.'/repository')->run(['git', '-c', 'user.name=community', '-c', 'user.email=community@example.com', ...$arguments])->throw();
}

/** Stands in for the game's --read-tja: a test file is "title|offset|notes" (1 don, 2 ka), one Oni chart. */
function community_reader(): string
{
    return <<<'PHP'
        #!/usr/bin/env php
        <?php
        while (($line = fgets(STDIN)) !== false) {
            $file = json_decode($line, true);
            if (! isset($file['tja'])) { continue; }
            [$title, $offset, $hits] = explode('|', trim(strtok(base64_decode($file['tja']), "\n")));
            $notes = 'WDBC'.chr(1).chr(3).pack('VVVP', 8, 0, 0, (int) $offset).pack('V', strlen($hits));
            foreach (str_split($hits) as $index => $hit) { $notes .= pack('P', $index * 500000).chr((int) $hit).chr(0); }
            $notes .= str_repeat(pack('V', 0), 5);
            echo json_encode(['id' => $file['id'], 'title' => $title, 'title_en' => null, 'subtitle' => null, 'subtitle_en' => null, 'skipped' => [],
                'charts' => [['sha256' => hash('sha256', $notes), 'notes' => base64_encode(gzencode($notes)), 'course' => 3, 'level' => 8, 'note_count' => strlen($hits)]]]), "\n";
        }
        PHP;
}

/** Commits a song's file (null: removes it). The padding is what a real file keeps through an edit, so git sees renames. */
function community_commit(string $path, ?string $song): void
{
    $file = test()->root."/repository/{$path}";
    if ($song === null) {
        File::delete($file);
    } else {
        File::ensureDirectoryExists(dirname($file));
        File::put($file, $song."\n".implode("\n", array_map(fn (int $line): string => md5($path === 'x' ? '' : strtok($song, '|').$line), range(1, 40))));
    }
    community_git('add', '-A');
    community_git('commit', '-q', '-m', 'Edit');
}

function community_sync(bool $force = false): void
{
    test()->artisan('app:sync-community', ['--repository' => test()->root.'/repository', '--force' => $force])->assertSuccessful();
}

function community_player(): Player
{
    return Player::query()->create(['user_id' => User::factory()->create()->id, 'mydon_name' => 'どん'])->fresh('user');
}

function community_play(Player $player, WdbChart $chart, int $score): WdbPlay
{
    return WdbPlay::query()->create([
        'id' => (string) Str::uuid(), 'baid' => $player->baid, 'wdb_chart_id' => $chart->id, 'mode' => 'normal',
        'course' => 3, 'score' => $score, 'great' => 4, 'good' => 0, 'miss' => 0, 'max_combo' => 4, 'rolls' => 0, 'gauge' => 40,
        'cleared' => true, 'scoring_version' => 1, 'engine_version' => 'test', 'played_at' => now(), 'replay' => 'inputs', 'rescored_at' => now(),
    ]);
}

function community_current(string $title = 'Song'): WdbChart
{
    return WdbCommunitySlot::query()->whereRelation('song', 'title', $title)->firstOrFail()->chart;
}

/** An official chart of a Namco song with these notes. */
function community_official(string $key, string $title, int $notes, string $sha = 'f'): WdbChart
{
    $chart = WdbChart::query()->create(['sha256' => str_repeat($sha, 64), 'title' => $title, 'source' => 'Stock', 'course' => 3,
        'is_stock' => true, 'ranked_at' => now(), 'note_count' => $notes]);
    WaddamburoSongs::attach([['wdb_chart_id' => $chart->id, 'song_key' => $key, 'source' => 'Stock', 'title' => $title]]);

    return $chart;
}

it('keeps one board through edits, a rename, a removal and a return', function (): void {
    [$first, $second, $third] = [community_player(), community_player(), community_player()];
    community_commit('Pop/Song/Song.tja', 'Song|0|1212');
    community_sync();
    $original = community_current();
    community_play($first, $original, 900000);

    community_commit('Pop/Song/Song.tja', 'Song|70|1212');
    community_sync();
    $moved = community_current();
    community_play($second, $moved, 950000);
    community_git('mv', 'Pop/Song', 'Pop/Renamed');
    community_git('mv', 'Pop/Renamed/Song.tja', 'Pop/Renamed/Renamed.tja');
    community_commit('other.tja', 'Other|0|1');
    community_commit('Pop/Renamed/Renamed.tja', 'Song|70|12121');
    community_sync();
    $edited = community_current();
    community_play($third, $edited, 800000);

    expect([$original->id, $moved->id, $edited->id])->toBe(array_unique([$original->id, $moved->id, $edited->id]))
        ->and(WdbCommunitySong::query()->where('title', 'Song')->pluck('path')->all())->toBe(['Pop/Renamed/Renamed.tja'])
        ->and($edited->boardIds())->toBe([$original->id, $moved->id, $edited->id])
        ->and($edited->ranked_at)->not->toBeNull()->and($edited->is_stock)->toBeFalse();
    // Asked with any version's hash, the whole board answers.
    Sanctum::actingAs($first->user, ['wdb']);
    foreach ([$original, $edited] as $chart) {
        $this->getJson("/api/wdb/charts/{$chart->sha256}/scores")->assertOk()
            ->assertJsonPath('scores.*.score', [950000, 900000, 800000]);
    }
    $this->getJson('/api/wdb/bests')->assertOk()->assertJsonCount(3, 'bests');

    $this->actingAs($first->user)->get('/waddamburo/songs/'.$edited->songs()->value('wdb_songs.id'))->assertInertia(fn (Assert $page) => $page
        ->has('difficulties', 1)->where('song.sources', ['Community'])->has('difficulties.0.entries', 3)
        // Marked only where the notes were others.
        ->where('difficulties.0.entries.0.older_chart', true)->where('difficulties.0.entries.2.older_chart', false));

    community_commit('Pop/Renamed/Renamed.tja', null);
    community_sync(force: true);
    expect(WdbCommunitySong::query()->where('title', 'Song')->sole()->removed_at)->not->toBeNull()
        ->and($edited->fresh()->ranked_at)->not->toBeNull();
    community_commit('Anime/Song/Song.tja', 'Song|70|12121');
    community_sync();
    expect(WdbCommunitySong::query()->where('title', 'Song')->sole()->only(['path', 'removed_at']))->toBe(['path' => 'Anime/Song/Song.tja', 'removed_at' => null])
        ->and(community_current()->boardIds())->toHaveCount(3);
});

it('follows a merge made the other way round, with the versions only its branch had', function (): void {
    community_commit('Song.tja', 'Song|0|1212');
    community_commit('Other.tja', 'Other|0|1');
    community_git('branch', '-M', 'main');
    community_git('checkout', '-q', '-b', 'side');
    community_commit('Song.tja', 'Song|0|12121');
    community_commit('Song.tja', 'Song|0|121212');
    community_git('checkout', '-q', 'main');
    community_git('mv', 'Other.tja', 'Moved.tja');
    community_git('commit', '-q', '-m', 'Move');
    community_sync();
    $other = WdbCommunitySong::query()->where('title', 'Other')->sole();

    community_git('checkout', '-q', 'side');
    community_git('merge', '-q', '--no-edit', 'main');
    community_sync();

    expect(WdbCommunitySong::query()->where('title', 'Other')->sole()->only(['id', 'path', 'removed_at']))->toBe(['id' => $other->id, 'path' => 'Moved.tja', 'removed_at' => null])
        ->and(community_current()->note_count)->toBe(6)
        ->and(community_current()->boardIds())->toHaveCount(3);
});

it('reads every file again when a newer game reads some charts differently, keeping their boards', function (): void {
    community_commit('Pop/Song/Song.tja', 'Song|0|1212');
    community_commit('Pop/Other/Other.tja', 'Other|0|11');
    community_sync();
    [$before, $other] = [community_current(), community_current('Other')];
    community_play(community_player(), $before, 900000);

    File::put("{$this->root}/reader", str_replace('(int) $offset', "(int) \$offset + (\$title === 'Song' ? 70 : 0)", community_reader()));
    community_sync();
    expect(community_current()->id)->toBe($before->id);

    $this->artisan('app:sync-community', ['--repository' => $this->root.'/repository', '--reread' => true])->assertSuccessful();
    $after = community_current();
    expect($after->id)->not->toBe($before->id)->and($after->ranked_at)->not->toBeNull()
        ->and($after->boardIds())->toBe([$before->id, $after->id])
        ->and($before->fresh()->ranked_at)->not->toBeNull()
        ->and(community_current('Other')->id)->toBe($other->id)
        ->and(WdbCommunitySong::query()->count())->toBe(2);
});

it('ranks a chart players uploaded before the sync, and files it as community\'s', function (): void {
    $player = community_player();
    community_commit('Song.tja', 'Song|0|1212');
    community_sync();
    $sha = community_current()->sha256;
    WdbCommunitySong::query()->delete();
    WdbChart::query()->delete();
    $chart = WdbChart::query()->create(['sha256' => $sha, 'title' => 'Mine', 'source' => 'Tja', 'course' => 3]);
    WaddamburoSongs::attach([['wdb_chart_id' => $chart->id, 'source' => 'Tja', 'title' => 'Mine']]);
    community_play($player, $chart, 700000);
    File::deleteDirectory("{$this->root}/data");

    community_sync();

    expect(community_current()->id)->toBe($chart->id)
        ->and($chart->songs()->pluck('family')->all())->toBe(['Community'])
        ->and((int) PlayerVersionStats::query()->where('baid', $player->baid)->where('game_version', 'waddamburo')->value('total_score'))->toBe(700000);
});

it('files a song under the game\'s by title and notes, counting the better score once', function (): void {
    $player = community_player();
    $official = community_official('gamesong', 'Ｓｏｎｇ！', 4);
    community_official('namesake', 'Song', 99, 'e');
    community_commit('Song.tja', 'Song|0|1212');
    community_sync();
    $community = community_current();

    expect(WdbCommunitySong::query()->sole()->song_key)->toBe('gamesong')
        ->and(WdbSong::query()->where('song_key', 'gamesong')->value('title'))->toBe('Song!')
        ->and($official->boardIds())->toBe([$official->id]);
    community_play($player, $official, 900000);
    community_play($player, $community, 950000);
    app(WaddamburoRankAggregateService::class)->recompute($player);
    $stats = PlayerVersionStats::query()->where('baid', $player->baid)->where('game_version', 'waddamburo')->sole();
    expect((int) $stats->total_score)->toBe(950000)->and((int) $stats->ranked_song_count)->toBe(1)->and((int) $stats->played_song_count)->toBe(1);

    $this->actingAs($player->user)->get('/waddamburo/songs/'.$official->songs()->value('wdb_songs.id'))->assertInertia(fn (Assert $page) => $page
        ->has('versions', 2)->where('versions.1.label', 'Community')->where('difficulties.0.entries.0.score', 900000)
        ->where("boards.{$community->id}.entries.0.score", 950000));
});

it('leaves out versions without the game\'s note count, once it is known', function (): void {
    $player = community_player();
    community_commit('Song.tja', 'Song|0|1212');
    community_sync();
    $right = community_current();
    community_commit('Song.tja', 'Song|0|12');
    community_commit('Song.tja', 'Song|0|121');
    community_sync();
    community_play($player, community_current(), 900000);
    $wrong = community_current();
    // Nothing to compare with: every version stays.
    expect(community_current()->boardIds())->toHaveCount(3);

    community_official('gamesong', 'Song', 4);
    WdbCommunitySong::query()->sole()->update(['song_key' => 'gamesong', 'linked_by_hand' => true]);
    community_sync();
    community_sync();

    $slot = WdbCommunitySlot::query()->sole();
    expect((int) $slot->wdb_chart_id)->toBe($right->id)->and($slot->refused_note_count)->toBe(3)
        ->and($right->boardIds())->toBe([$right->id])
        ->and(WdbChart::query()->where('note_count', 2)->exists())->toBeFalse()
        ->and($wrong->fresh()->only(['ranked_at', 'community_slot_id']))->toBe(['ranked_at' => null, 'community_slot_id' => null])
        ->and($wrong->songs()->pluck('family')->all())->toBe(['Tja'])
        ->and(WdbPlay::query()->count())->toBe(1)
        ->and((int) PlayerVersionStats::query()->where('baid', $player->baid)->where('game_version', 'waddamburo')->value('total_score'))->toBe(0);

    $this->actingAs(User::factory()->admin()->create())->get('/waddamburo/admin/waddamburo-community?show=differs')->assertInertia(fn (Assert $page) => $page
        ->has('songs.data', 1)->where('songs.data.0.courses.0.refused', 3)->where('songs.data.0.courses.0.official', [4]));

    // The game's count was what was wrong: the file's chart comes back, and its scores.
    community_official('gamesong', 'Song', 3, 'e');
    community_sync();
    expect(community_current()->id)->toBe($wrong->id)->and($slot->fresh()->refused_note_count)->toBeNull()
        ->and($wrong->fresh()->ranked_at)->not->toBeNull()
        ->and((int) PlayerVersionStats::query()->where('baid', $player->baid)->where('game_version', 'waddamburo')->value('total_score'))->toBe(900000);
});

it('keeps the charts of today of a song with several files', function (): void {
    community_official('gamesong', 'Song', 4);
    community_commit('New.tja', 'Song|0|1212');
    community_commit('Old.tja', 'Song|5|12');
    community_commit('Old.tja', 'Song|5|121');
    community_sync();
    WdbCommunitySong::query()->where('path', 'Old.tja')->sole()->update(['song_key' => 'gamesong', 'linked_by_hand' => true]);
    community_sync();

    expect(WdbCommunitySlot::query()->whereRelation('song', 'path', 'Old.tja')->sole()->chart->note_count)->toBe(3)
        ->and(WdbChart::query()->where('source', 'Tja')->orderBy('note_count')->pluck('note_count')->all())->toBe([3, 4]);
});

it('lists the ranked charts by the start of their hashes', function (): void {
    community_commit('Song.tja', 'Song|0|1212');
    community_sync();
    WdbChart::query()->create(['sha256' => str_repeat('9', 64), 'title' => 'Mine', 'source' => 'Tja', 'course' => 3]);

    $this->get('/api/wdb/ranked-charts')->assertOk()->assertHeader('Content-Type', 'application/octet-stream')
        ->assertContent(hex2bin(substr(community_current()->sha256, 0, 16)));
});

it('keeps the pages everyone sees alike, and shows a new play at once', function (): void {
    [$player, $other] = [community_player(), community_player()];
    community_commit('Song.tja', 'Song|0|1212');
    community_sync();
    $chart = community_current();
    $url = '/waddamburo/songs/'.$chart->songs()->value('wdb_songs.id');
    $entries = fn (int $count) => fn (Assert $page) => $page->has('difficulties.0.entries', $count);
    $this->actingAs($player->user)->get($url)->assertInertia($entries(0));
    $list = function (Player $viewer): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($viewer->user)->get('/waddamburo/songs')->assertInertia(fn (Assert $page) => $page->has('songs.data', 1));

        return collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'play_count'))->count();
    };
    expect([$list($player), $list($other)])->toBe([1, 0]);

    community_play($player, $chart, 900000);
    $this->actingAs($other->user)->get($url)->assertInertia($entries(1));

    // One's own unranked chart is on one's own list only.
    $own = WdbChart::query()->create(['sha256' => str_repeat('9', 64), 'title' => 'Mine', 'source' => 'Tja', 'course' => 3]);
    WaddamburoSongs::attach([['wdb_chart_id' => $own->id, 'source' => 'Tja', 'title' => 'Mine']]);
    community_play($player, $own, 1);
    $this->actingAs($player->user)->get('/waddamburo/songs')->assertInertia(fn (Assert $page) => $page->has('songs.data', 2));
    $this->actingAs($other->user)->get('/waddamburo/songs')->assertInertia(fn (Assert $page) => $page->has('songs.data', 1));
});

it('files a song under another title when all its notes are the same', function (): void {
    foreach ([[0, 50], [1, 100], [2, 200], [3, 300]] as [$course, $notes]) {
        $official = WdbChart::query()->create(['sha256' => str_repeat((string) $course, 64), 'title' => 'Romaji', 'source' => 'Stock', 'course' => $course,
            'is_stock' => true, 'note_count' => $notes]);
        WaddamburoSongs::attach([['wdb_chart_id' => $official->id, 'song_key' => 'romaji', 'source' => 'Stock', 'title' => 'Romaji']]);
        foreach (['Same' => $notes, 'Near' => $course === 3 ? 299 : $notes] as $title => $count) {
            $chart = WdbChart::query()->create(['sha256' => hash('sha256', $title.$course), 'source' => 'Tja', 'course' => $course, 'note_count' => $count]);
            $slot = WdbCommunitySong::query()->firstOrCreate(['path' => $title], ['title' => $title])->slots()->create(['course' => $course, 'wdb_chart_id' => $chart->id]);
            $chart->update(['community_slot_id' => $slot->id]);
        }
    }
    File::ensureDirectoryExists("{$this->root}/data");
    app(WaddamburoCommunity::class)->link();

    expect(WdbCommunitySong::query()->pluck('song_key', 'title')->all())->toEqual(['Same' => 'romaji', 'Near' => null]);
});

it('files a song under the one whose very notes it has, and a folder\'s files under one song', function (): void {
    [$a, $b, $c, $d] = array_map(fn (string $hits): string => str_repeat($hits, 15), ['1212', '1122', '1222', '2221']);
    community_official('gamesong', 'Game song', 60)->update(['note_pattern' => md5(strtr($a, '12', "\x01\x02"))]);
    community_official('short', 'Short', 4, 'e')->update(['note_pattern' => md5("\x01\x02\x01\x02")]);
    foreach (['Pop/Song/New.tja' => "Other title|0|{$a}", 'Pop/Song/Old.tja' => "Other title -Old-|0|{$b}22", 'Pop/Song/Two.tja' => "【双打】 Other title|9|{$c}",
        'Pop/Own/New.tja' => "Own|0|{$c}", 'Pop/Own/Old.tja' => "Own -Old-|0|{$d}", 'Pop/Tiny/Tiny.tja' => 'Tiny|0|1212', 'Pop/Loose.tja' => "Loose|0|{$d}1"] as $path => $file) {
        community_commit($path, $file);
    }
    community_sync();

    $filed = fn (string $path): WdbSong => WdbCommunitySlot::query()->whereRelation('song', 'path', $path)->sole()->chart->songs()->sole();
    expect($filed('Pop/Song/New.tja')->song_key)->toBe('gamesong')->and($filed('Pop/Song/Old.tja')->song_key)->toBe('gamesong')
        ->and(WdbCommunitySlot::query()->whereNotNull('refused_note_count')->exists())->toBeFalse()
        ->and($filed('Pop/Own/New.tja')->id)->toBe($filed('Pop/Own/Old.tja')->id)
        ->and($filed('Pop/Own/New.tja')->title)->toBe('Own')
        ->and(WdbCommunitySong::query()->whereNull('song_key')->orderBy('path')->pluck('path')->all())
        ->toBe(['Pop/Loose.tja', 'Pop/Own/New.tja', 'Pop/Own/Old.tja', 'Pop/Song/Two.tja', 'Pop/Tiny/Tiny.tja']);
});

it('files a song under one of the game no official chart is known of, whose note counts refuse nothing', function (): void {
    community_official('unofficial', 'Song', 4, 'e')->update(['is_stock' => false, 'ranked_at' => null]);
    community_commit('Song.tja', 'Song|0|1212');
    community_sync();
    expect(WdbCommunitySong::query()->sole()->song_key)->toBe('unofficial');

    // Linked by hand, so that only the count could refuse it.
    WdbCommunitySong::query()->sole()->update(['linked_by_hand' => true]);
    community_commit('Song.tja', 'Song|0|12121');
    community_sync();
    expect(community_current()->note_count)->toBe(5)->and(community_current()->ranked_at)->not->toBeNull();
    // An official song of that title goes first.
    community_official('gamesong', 'Song', 5);
    WdbCommunitySong::query()->sole()->update(['linked_by_hand' => false]);
    community_sync();
    expect(WdbCommunitySong::query()->sole()->song_key)->toBe('gamesong');
});

it('plays a dan course with community charts that have the notes it asks for', function (): void {
    community_commit('Song.tja', 'Song|0|1212');
    community_sync();
    $right = community_current();
    community_commit('Song.tja', 'Song|0|12121');
    community_sync();
    WdbCommunitySong::query()->sole()->update(['song_key' => 'dansong', 'linked_by_hand' => true]);
    $course = WdbDanCourse::query()->create(['series' => 'green', 'level' => 1, 'name' => '初級', 'requirements' => [], 'content_hash' => str_repeat('c', 64)]);
    $course->songs()->create(['position' => 0, 'song_key' => 'dansong', 'course' => 3, 'notes' => 4]);

    $this->getJson('/api/wdb/dan')->assertOk()->assertJsonPath('series.0.courses.0.songs.0.charts', [$right->sha256]);
});

it('stops when the repository loses many songs, until forced', function (): void {
    foreach (range(1, 30) as $index) {
        community_commit("{$index}.tja", "Song {$index}|{$index}|12");
    }
    community_sync();
    foreach (range(1, 30) as $index) {
        File::delete("{$this->root}/repository/{$index}.tja");
    }
    community_commit('new.tja', 'New|0|1');

    $this->artisan('app:sync-community', ['--repository' => "{$this->root}/repository"])->assertFailed();
    expect(WdbCommunitySong::query()->whereNull('removed_at')->count())->toBe(30);
    community_sync(force: true);
    expect(WdbCommunitySong::query()->whereNull('removed_at')->count())->toBe(1);
});

it('lets admins retire an old version and link a song by hand', function (): void {
    $admin = User::factory()->admin()->create();
    $player = community_player();
    community_commit('Song.tja', 'Song|0|1212');
    community_sync();
    $old = community_current();
    community_play($player, $old, 990000);
    community_commit('Song.tja', 'Song|0|12121');
    community_sync();
    $current = community_current();
    community_official('gamesong', 'Another name', 5);

    $this->actingAs($admin)->patch("/waddamburo/admin/waddamburo-charts/{$current->id}", ['retired' => true])->assertStatus(422);
    $this->patch("/waddamburo/admin/waddamburo-charts/{$old->id}", ['retired' => true])->assertRedirect();
    expect($current->fresh()->boardIds())->toBe([$current->id])
        ->and((int) PlayerVersionStats::query()->where('baid', $player->baid)->where('game_version', 'waddamburo')->value('total_score'))->toBe(0);
    community_commit('Other.tja', 'Other|0|1');
    community_sync();
    expect($old->fresh()->ranked_at)->toBeNull();

    $song = WdbCommunitySong::query()->where('title', 'Song')->sole();
    $this->get('/waddamburo/admin/waddamburo-community')->assertInertia(fn (Assert $page) => $page->component('admin/WaddamburoCommunity')->has('songs.data', 2));
    $this->patch("/waddamburo/admin/waddamburo-community/{$song->id}", ['song_key' => 'nothing'])->assertSessionHasErrors('song_key');
    $this->patch("/waddamburo/admin/waddamburo-community/{$song->id}", ['song_key' => 'gamesong'])->assertSessionHasNoErrors();
    community_sync();
    expect($song->fresh()->song_key)->toBe('gamesong')
        ->and($current->songs()->pluck('song_key')->all())->toBe(['gamesong']);
    $this->get('/waddamburo/admin/waddamburo-community?show=differs')->assertInertia(fn (Assert $page) => $page->has('songs.data', 0));
});
