<?php

namespace App\Services;

use App\Models\WdbChart;
use App\Models\WdbCommunitySlot;
use App\Models\WdbCommunitySong;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Normalizer;
use RuntimeException;

/**
 * A community chart repository (the official songs as TJA files; WADDAMBURO_COMMUNITY_REPOSITORY), ranked. It is followed
 * commit by commit, without its audio: each file is a song and each of its difficulties a slot, whose board every version of the chart shares, so an
 * edit or a rename never splits scores. Notes and hashes come from the game's own reader (the scorer binary's --read-tja).
 * Songs are matched to the game's songs by title and note counts, with the taiko-song-database for the ones no
 * imported game has, then by their notes. The files of one folder (genre/song/file) are one song in several versions.
 */
class WaddamburoCommunity
{
    private const SONG_DATABASE = 'https://raw.githubusercontent.com/taikowiki/taiko-song-database/main/database.json';

    /** The commit the database stands at, kept in the clone itself. */
    private const SYNCED = 'refs/waddamburo/synced';

    /** A sync removing more songs than this share stops: more likely a broken repository than an edit. */
    private const MOST_REMOVED = 0.05;

    private const FILES_PER_RUN = 200;

    /** The fewest notes whose sequence tells a song: every short beginner chart has another's. */
    private const TELLING_NOTES = 50;

    private const COURSES = ['easy' => 0, 'normal' => 1, 'hard' => 2, 'oni' => 3, 'ura' => 4];

    /** The changed charts' ids: their players' standings move. @var array<int, true> */
    private array $touched = [];

    /** Where this sync's files have been, and their songs' ids. @var array<string, int> */
    private array $paths = [];

    /**
     * Brings the database to the repository's head. Returns what changed, or null when nothing did.
     *
     * @param  bool  $reread  also read every file of today again: a newer game may read a chart differently, which is a new
     *                        chart on the same board
     * @return array{files: int, left: int, unreadable: list<string>, charts: list<int>}|null
     */
    public function sync(bool $force = false, ?string $repository = null, bool $reread = false): ?array
    {
        $this->touched = [];
        $this->paths = [];
        $this->fetch($repository ?? (string) config('services.waddamburo.community_repository'));
        $head = $this->git(['rev-parse', 'FETCH_HEAD']);
        $synced = $this->tryGit(['rev-parse', '--verify', '-q', self::SYNCED]);
        if ($synced === $head && ! $reread) {
            return null;
        }
        [$steps, $older] = $synced === $head ? [[], []] : $this->steps($synced, $head);
        $this->checkRemovals($steps, $force);
        if ($reread) {
            $steps[] = $this->tree($head);
        }
        $files = $this->read($this->blobs($steps));

        $left = 0;
        DB::transaction(function () use ($steps, $older, &$files, &$left): void {
            foreach ($steps as $changes) {
                $this->apply($changes, $files);
            }
            $songs = array_filter(array_map($this->songAt(...), $older));
            $left = count($older) - count($songs);
            foreach ($this->read(array_keys($songs)) as $blob => $file) {
                $this->addOlder($songs[$blob], $file);
                $files[$blob] = $file;
            }
        });
        $this->git(['update-ref', self::SYNCED, $head]);

        return [
            'files' => count($files),
            'left' => $left,
            'unreadable' => array_values(array_filter(array_map(fn (array $file): ?string => $file['error'] ?? null, $files))),
            'charts' => array_keys($this->touched),
        ];
    }

    private function directory(): string
    {
        return config('services.waddamburo.community').'/repository';
    }

    private function fetch(string $repository): void
    {
        if (! is_dir($this->directory())) {
            Process::timeout(60)->run(['git', 'init', '-q', '--bare', $this->directory()])->throw();
        }
        $this->tryGit(['config', 'remote.origin.url', $repository]);
        $this->tryGit(['config', 'remote.origin.promisor', 'true']);
        $this->tryGit(['config', 'remote.origin.partialclonefilter', 'blob:none']);
        $this->git(['fetch', '-q', '--no-tags', '--filter=blob:none', 'origin', 'HEAD'], timeout: 900);
    }

    /**
     * The changes to apply, oldest first, each a list of {status, path, from, blob}. A first sync starts with the
     * repository's first commit; a later one with the commit it stands at. The steps follow the main line. When
     * that does not lead back to the last sync (history rewritten, or merged the other way round), it is one step from the
     * old state to the new. The versions only other branches had come apart, by blob, with their file's path.
     *
     * @return array{list<list<array{status: string, path: string, from: ?string, blob: string}>>, array<string, string>}
     */
    private function steps(?string $synced, string $head): array
    {
        $steps = [];
        $base = $synced;
        if ($base === null) {
            // From the very first commit: players' older copies count too.
            $base = $this->git(['rev-list', '--first-parent', '--max-parents=0', $head]);
            $steps[] = $this->tree($base);
        }
        // Renames are found by the files' contents: have them all before asking.
        $objects = $this->git(['rev-list', '--objects', '--no-object-names', '--filter=object:type=blob', '--filter-provided-objects',
            '--missing=allow-any', $head, "^{$base}", '--', '*.tja'], timeout: 300, allowFailure: true);
        $this->fetchBlobs($objects === '' ? [] : explode("\n", $objects));

        $diff = ['--raw', '--no-abbrev', '-z', '-M70%', '-l0', '--diff-filter=ADMR'];
        $line = explode("\n", $this->git(['rev-list', '--first-parent', '--reverse', $head, "^{$base}"]));
        if ($base === $head) {
            $log = '';
        } elseif ($this->tryGit(['rev-parse', '--verify', '-q', $line[0].'^1']) === $base) {
            $log = $this->git(['log', '--reverse', '--first-parent', '--diff-merges=first-parent', '--format=%x01', ...$diff, "{$base}..{$head}", '--', '*.tja'], timeout: 600);
        } else {
            $log = $this->git(['diff', ...$diff, $base, $head, '--', '*.tja'], timeout: 600);
        }
        foreach (array_filter(explode("\x01", $log)) as $commit) {
            if (($changes = $this->changes($commit)) !== []) {
                $steps[] = $changes;
            }
        }
        $all = $this->changes($this->git(['log', '--reverse', '-m', '--format=', '--raw', '--no-abbrev', '-z', '--no-renames', '--diff-filter=AM',
            "{$base}..{$head}", '--', '*.tja'], timeout: 600));

        return [$steps, array_diff_key(array_column($all, 'path', 'blob'), array_flip($this->blobs($steps)))];
    }

    /** @return list<array{status: string, path: string, from: ?string, blob: string}> every file of a commit */
    private function tree(string $commit): array
    {
        $tree = [];
        foreach (explode("\0", $this->git(['ls-tree', '-r', '-z', $commit])) as $entry) {
            if (preg_match('/^\d+ blob ([0-9a-f]{40})\t(.+\.tja)$/su', $entry, $match) === 1) {
                $tree[] = ['status' => 'A', 'path' => $match[2], 'from' => null, 'blob' => $match[1]];
            }
        }

        return $tree;
    }

    /** @return list<array{status: string, path: string, from: ?string, blob: string}> git's raw -z diff */
    private function changes(string $raw): array
    {
        $changes = [];
        $tokens = explode("\0", $raw);
        for ($index = 0; $index < count($tokens); $index++) {
            if (preg_match('/:\d+ \d+ [0-9a-f]{40} ([0-9a-f]{40}) ([ADMR])\d*$/', $tokens[$index], $match) !== 1) {
                continue;
            }
            $from = $match[2] === 'R' ? $tokens[++$index] : null;
            $changes[] = ['status' => $match[2], 'path' => $tokens[++$index], 'from' => $from, 'blob' => $match[1]];
        }

        // Paths freed first, so a file can take the place another left in the same commit.
        usort($changes, fn (array $a, array $b): int => strpos('DRMA', $a['status']) <=> strpos('DRMA', $b['status']));

        return $changes;
    }

    /** @param  list<list<array{status: string, path: string, from: ?string, blob: string}>>  $steps */
    private function checkRemovals(array $steps, bool $force): void
    {
        $known = WdbCommunitySong::query()->whereNull('removed_at')->pluck('path')->flip()->all();
        $total = count($known);
        if ($force || $total === 0) {
            return;
        }
        $left = $known;
        foreach (array_merge(...$steps) as $change) {
            if ($change['status'] === 'D') {
                unset($left[$change['path']]);
            } elseif ($change['from'] !== null && isset($left[$change['from']])) {
                unset($left[$change['from']]);
                $left[$change['path']] = true;
            } elseif ($change['status'] === 'A') {
                $left[$change['path']] = true;
            }
        }
        $removed = $total - count($left);
        if ($removed > max(20, $total * self::MOST_REMOVED)) {
            throw new RuntimeException("The community repository lost {$removed} of {$total} songs: nothing changed here. Check it, then run app:sync-community --force.");
        }
    }

    /** @return list<string> */
    private function blobs(array $steps): array
    {
        return array_values(array_unique(array_column(array_filter(array_merge(...$steps),
            fn (array $change): bool => $change['status'] !== 'D'), 'blob')));
    }

    /** @param  list<string>  $blobs */
    private function fetchBlobs(array $blobs): void
    {
        if ($blobs === []) {
            return;
        }
        // Only the ones not here: git would fetch missing ones too, but one by one.
        $here = explode("\n", $this->git(['cat-file', '--batch-all-objects', '--batch-check=%(objectname)'], timeout: 300));
        foreach (array_chunk(array_keys(array_diff_key(array_flip($blobs), array_flip($here))), 5000) as $chunk) {
            $this->git(['fetch', '-q', '--no-tags', '--no-write-fetch-head', '--filter=blob:none', '--stdin', 'origin'], implode("\n", $chunk)."\n", 900);
        }
    }

    /**
     * Each blob's titles and charts, their notes stored (ranked, not official) on the way.
     *
     * @param  list<string>  $blobs
     * @return array<string, array<string, mixed>>
     */
    private function read(array $blobs): array
    {
        $scorer = config('services.waddamburo.scorer');
        if (! is_string($scorer) || $scorer === '' || ! is_executable($scorer)) {
            throw new RuntimeException('WADDAMBURO_SCORER is not set to an executable: nothing can read the charts.');
        }
        $this->fetchBlobs($blobs);
        $files = [];
        foreach (array_chunk($blobs, self::FILES_PER_RUN) as $chunk) {
            $lines = [];
            $batch = $this->git(['cat-file', '--batch'], implode("\n", $chunk)."\n", 300, trim: false);
            for ($at = 0; $at < strlen($batch);) {
                $end = strpos($batch, "\n", $at);
                [$id, , $size] = [...explode(' ', substr($batch, $at, $end - $at)), 0];
                $lines[] = json_encode(['id' => $id, 'tja' => base64_encode(substr($batch, $end + 1, (int) $size))], JSON_THROW_ON_ERROR);
                $at = $end + 2 + (int) $size;
            }
            $run = Process::input(implode("\n", $lines)."\n")->timeout(600)->path(sys_get_temp_dir())->run([$scorer, '--read-tja'])->throw();
            foreach (preg_split('/\R/', trim($run->output()), flags: PREG_SPLIT_NO_EMPTY) as $line) {
                $file = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                $files[$file['id']] = $this->store($file);
            }
        }
        if (count($files) !== count($blobs)) {
            throw new RuntimeException('The chart reader left files out: '.count($files).' of '.count($blobs).' read.');
        }

        return $files;
    }

    /**
     * Stores a file's charts; what is left of it is what apply() needs.
     *
     * @param  array<string, mixed>  $file
     * @return array<string, mixed>
     */
    private function store(array $file): array
    {
        $now = now();
        $rows = [];
        foreach ($file['charts'] ?? [] as $chart) {
            $notes = @gzdecode(base64_decode($chart['notes'], true));
            if ($notes === false || ! hash_equals($chart['sha256'], hash('sha256', $notes))) {
                throw new RuntimeException("The chart reader gave notes that do not match their hash ({$file['title']}).");
            }
            $rows[$chart['sha256']] = [
                'sha256' => $chart['sha256'], 'notes' => '\x'.bin2hex(gzencode($notes)),
                'title' => self::text($file['title']), 'subtitle' => self::text($file['subtitle']),
                'title_en' => self::text($file['title_en']), 'subtitle_en' => self::text($file['subtitle_en']),
                // The kind of chart it is played as (its hit windows); its link says it is community's.
                'source' => 'Tja', 'is_stock' => false, 'course' => $chart['course'], 'level' => $chart['level'],
                'note_count' => $chart['note_count'], 'note_pattern' => WdbChart::judgedNotes($notes)[1] ?? null,
                'ranked_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        if ($rows !== []) {
            // A chart a player uploaded first keeps its row; a retired one stays unranked.
            DB::table('wdb_charts')->upsert(array_values($rows), ['sha256'], [
                ...collect(['notes', 'title', 'subtitle', 'title_en', 'subtitle_en', 'source', 'course', 'level', 'note_count', 'note_pattern'])
                    ->mapWithKeys(fn (string $column): array => [$column => DB::raw("COALESCE(wdb_charts.{$column}, excluded.{$column})")])->all(),
                'ranked_at' => DB::raw('CASE WHEN wdb_charts.legacy_at IS NULL THEN COALESCE(wdb_charts.ranked_at, excluded.ranked_at) END'),
                'updated_at' => $now,
            ]);
        }

        return [
            ...array_map(self::text(...), array_intersect_key($file, array_flip(['title', 'subtitle', 'title_en', 'subtitle_en']))),
            'charts' => array_column($file['charts'] ?? [], 'sha256', 'course'),
            ...(isset($file['error']) ? ['error' => $file['id'].': '.$file['error']] : []),
        ];
    }

    /**
     * One commit's changes. A file keeps its song through edits and renames; a removed one keeps its board, and comes
     * back to it when the file does (at its path, or anywhere with a chart it had).
     *
     * @param  list<array{status: string, path: string, from: ?string, blob: string}>  $changes
     * @param  array<string, array<string, mixed>>  $files
     */
    private function apply(array $changes, array $files): void
    {
        foreach ($changes as $change) {
            if ($change['status'] === 'D') {
                WdbCommunitySong::query()->where('path', $change['path'])->update(['removed_at' => now()]);

                continue;
            }
            $file = $files[$change['blob']];
            if ($file['charts'] === []) {
                // A dan course, a tower, or a file broken by this commit: a song it was keeps its last charts.
                WdbCommunitySong::query()->where('path', $change['from'] ?? $change['path'])->update(['path' => $change['path']]);

                continue;
            }
            $charts = WdbChart::query()->whereIn('sha256', $file['charts'])->get(['id', 'course', 'community_slot_id', 'is_stock', 'legacy_at'])->keyBy('course');
            $song = WdbCommunitySong::query()->where('path', $change['from'] ?? $change['path'])->first()
                ?? WdbCommunitySong::query()->whereNotNull('removed_at')
                    ->whereHas('slots', fn ($slots) => $slots->whereIn('id', $charts->pluck('community_slot_id')->filter()))->first()
                ?? new WdbCommunitySong;
            if ($song->path !== $change['path']) {
                // A removed file's song may still hold the path.
                WdbCommunitySong::query()->where('path', $change['path'])->update(['path' => null, 'removed_at' => now()]);
            }
            $song->fill([...array_diff_key($file, ['charts' => true, 'error' => true]), 'path' => $change['path'], 'removed_at' => null])->save();
            $this->paths[$change['path']] = $song->id;
            if ($change['from'] !== null) {
                $this->paths[$change['from']] = $song->id;
            }
            foreach ($charts as $course => $chart) {
                $this->fill(WdbCommunitySlot::query()->firstOrCreate(['wdb_community_song_id' => $song->id, 'course' => $course]), $chart);
            }
        }
    }

    /**
     * The id of the song whose file is, or was during this sync, at a path.
     * ponytail: not where it was before an earlier sync; keep every path if branches older than a rename matter.
     */
    private function songAt(string $path): ?int
    {
        return $this->paths[$path] ?? WdbCommunitySong::query()->where('path', $path)->value('id');
    }

    /**
     * Puts a version only a branch had on its song's boards, leaving the current charts as they are.
     *
     * @param  array<string, mixed>  $file
     */
    private function addOlder(int $songId, array $file): void
    {
        $charts = WdbChart::query()->whereIn('sha256', $file['charts'])->whereNull('community_slot_id')->where('is_stock', false)->get(['id', 'course']);
        foreach ($charts as $chart) {
            $slot = WdbCommunitySlot::query()->firstOrCreate(['wdb_community_song_id' => $songId, 'course' => $chart->course]);
            $chart->update(['community_slot_id' => $slot->id]);
            if ($slot->wdb_chart_id === null) {
                $slot->update(['wdb_chart_id' => $chart->id]);
            }
            $this->touched[(int) $chart->id] = true;
        }
    }

    /** Makes a chart the slot's current one. */
    private function fill(WdbCommunitySlot $slot, WdbChart $chart): void
    {
        if ((int) $slot->wdb_chart_id === (int) $chart->id) {
            $slot->update(['refused_note_count' => null]);

            return;
        }
        if ($chart->community_slot_id === null && ! $chart->is_stock) {
            $chart->update(['community_slot_id' => $slot->id]);
        } elseif ($chart->community_slot_id !== null && (int) $chart->community_slot_id !== (int) $slot->id) {
            // The same chart in two files is one board: this slot's earlier ones join it.
            WdbChart::query()->where('community_slot_id', $slot->id)->update(['community_slot_id' => $chart->community_slot_id]);
        } elseif ($chart->community_slot_id === null && $slot->charts()->exists()) {
            // An official chart's own hash (its board is the official one): the slot's board stays where it is.
            return;
        }
        $slot->update(['wdb_chart_id' => $chart->id, 'refused_note_count' => null]);
        $this->touched[(int) $chart->id] = true;
    }

    /**
     * Links every community song (or one) to the game's song it charts and files its charts there, or under a song of its own.
     * Songs an admin linked by hand keep their link. Charts whose note count is not the game's are dropped.
     *
     * @return array{linked: int, unlinked: int, dropped: int, players: list<int>} players: with scores on a board this or the sync before it changed
     */
    public function link(?WdbCommunitySong $only = null): array
    {
        $this->countGameNotes();
        $this->restoreRefused($only);
        $byTitle = $this->gameSongs(refresh: $only === null);
        $songs = WdbCommunitySong::query()->with('slots.chart:id,note_count,note_pattern')->when($only !== null, fn ($query) => $query->whereKey($only->id))->get();
        $automatic = $songs->where('linked_by_hand', false);
        $automatic->each(fn (WdbCommunitySong $song) => $song->song_key = null);
        // The unofficial songs only say which song a file is, never which of its charts are right: dropWrongCounts() is not given them.
        foreach ([$byTitle, $this->imported(official: false)] as $known) {
            foreach ($automatic->whereNull('song_key') as $song) {
                $song->song_key = $this->match($song, $known);
            }
            // A file none of the game's songs matches is the song the others of its folder are, when they agree.
            $folders = $songs->whereNotNull('song_key')->groupBy(fn (WdbCommunitySong $song): string => self::folder($song) ?? '')
                ->map(fn (Collection $files): Collection => $files->pluck('song_key')->unique());
            foreach ($automatic->whereNull('song_key') as $song) {
                $keys = ($folder = self::folder($song)) !== null ? $folders->get($folder) : null;
                if ($keys?->count() === 1) {
                    $song->song_key = $keys->first();
                }
            }
        }
        $automatic->filter(fn (WdbCommunitySong $song): bool => $song->isDirty('song_key'))->each->save();
        [$dropped, $players] = $this->dropWrongCounts($songs, $byTitle);
        $this->file($only);
        $slots = WdbChart::query()->whereIn('id', array_keys($this->touched))->whereNotNull('community_slot_id')->distinct()->pluck('community_slot_id');
        $players = DB::table('wdb_plays')->whereIn('wdb_chart_id', WdbChart::query()->select('id')->whereIn('community_slot_id', $slots))
            ->distinct()->pluck('baid')->concat($players)->map(intval(...))->unique()->values()->all();
        $linked = $songs->whereNotNull('song_key')->count();

        return ['linked' => $linked, 'unlinked' => $songs->count() - $linked, 'dropped' => $dropped, 'players' => $players];
    }

    /**
     * Reads the refused files' charts again: the game's count, or the song's link, may have been what was wrong.
     */
    private function restoreRefused(?WdbCommunitySong $only): void
    {
        $songs = WdbCommunitySong::query()->whereNull('removed_at')->whereHas('slots', fn ($slots) => $slots->whereNotNull('refused_note_count'))
            ->when($only !== null, fn ($query) => $query->whereKey($only->id))->get()->keyBy('path');
        if ($songs->isEmpty()) {
            return;
        }
        $blobs = [];
        foreach (explode("\0", $this->git(['ls-tree', '-r', '-z', self::SYNCED])) as $entry) {
            if (preg_match('/^\d+ blob ([0-9a-f]{40})\t(.+)$/su', $entry, $match) === 1 && $songs->has($match[2])) {
                $blobs[$match[2]] = $match[1];
            }
        }
        $files = $this->read(array_values(array_unique($blobs)));
        foreach ($blobs as $path => $blob) {
            foreach (WdbChart::query()->whereIn('sha256', $files[$blob]['charts'])->get(['id', 'course', 'community_slot_id', 'is_stock', 'legacy_at']) as $chart) {
                $this->fill(WdbCommunitySlot::query()->firstOrCreate(['wdb_community_song_id' => $songs[$path]->id, 'course' => $chart->course]), $chart);
            }
        }
    }

    /**
     * Drops the charts, of today or older, whose note count is none of those the game has for the difficulty: they are
     * not the official chart. One with plays becomes a custom chart again, unranked; the others are deleted. The slot goes
     * back to its newest right chart, and remembers the count refused. Where no count is known, every chart stays.
     *
     * @param  Collection<int, WdbCommunitySong>  $songs
     * @return array{int, list<int>} how many, and the players with scores on them
     */
    private function dropWrongCounts(Collection $songs, array $byTitle): array
    {
        $byKey = [];
        foreach ($byTitle as $candidates) {
            foreach ($candidates as $candidate) {
                $byKey[$candidate['key']][] = $candidate;
            }
        }
        $dan = [];
        foreach (DB::table('wdb_dan_course_songs')->distinct()->get(['song_key', 'course', 'notes']) as $asked) {
            $dan[$asked->song_key][] = ['counts' => [(int) $asked->course => [(int) $asked->notes]]];
        }
        $charts = DB::table('wdb_charts')->join('wdb_community_slots', fn ($join) => $join->on('wdb_community_slots.id', '=', 'wdb_charts.community_slot_id')
            ->orOn('wdb_community_slots.wdb_chart_id', '=', 'wdb_charts.id'))
            ->whereIn('wdb_community_slots.wdb_community_song_id', $songs->pluck('id'))->where('wdb_charts.is_stock', false)->whereNotNull('wdb_charts.note_count')
            ->get(['wdb_charts.id', 'wdb_charts.note_count', 'wdb_community_slots.wdb_community_song_id', 'wdb_community_slots.course'])->groupBy('wdb_community_song_id');
        $files = WdbCommunitySong::query()->whereNull('removed_at')->whereIn('song_key', $songs->pluck('song_key')->filter()->unique())
            ->groupBy('song_key')->selectRaw('song_key, COUNT(*) AS files')->pluck('files', 'song_key');
        $right = [];
        $wrong = [];
        foreach ($songs as $song) {
            $known = $song->song_key === null ? [] : [...$this->titled($song, $byTitle), ...$byKey[$song->song_key] ?? [], ...$dan[$song->song_key] ?? []];
            $several = $song->removed_at === null && ($files[$song->song_key] ?? 0) > 1;
            $current = self::counts($song);
            foreach ($charts->get($song->id, []) as $chart) {
                $counts = array_merge(...array_map(fn (array $candidate): array => $candidate['counts'][(int) $chart->course] ?? [], $known));
                // A song with several files has a chart of another of the game's generations in each, whose counts may not
                // be known: their charts of today stay, with the older ones of as many notes.
                $today = $several && ($current[(int) $chart->course] ?? null) === (int) $chart->note_count;
                if ($today || $counts === [] || in_array((int) $chart->note_count, $counts, true)) {
                    // Right for one of the files sharing it is enough.
                    $right[$chart->id] = true;
                } else {
                    $wrong[$chart->id] = true;
                }
            }
        }
        $ids = array_keys(array_diff_key($wrong, $right));
        $players = [];
        DB::transaction(function () use ($ids, &$players): void {
            foreach (array_chunk($ids, 1000) as $chunk) {
                $players = [...$players, ...DB::table('wdb_plays')->whereIn('wdb_chart_id', $chunk)->distinct()->pluck('baid')->all()];
                $slots = WdbCommunitySlot::query()->with('chart:id,note_count')->whereIn('wdb_chart_id', $chunk)->get();
                DB::table('wdb_charts')->whereIn('id', $chunk)->update(['community_slot_id' => null, 'ranked_at' => null]);
                foreach ($slots as $slot) {
                    $slot->update(['refused_note_count' => $slot->chart->note_count,
                        'wdb_chart_id' => $slot->charts()->whereNull('legacy_at')->whereNotIn('id', $ids)->max('id')]);
                }
                $used = fn (string $table) => fn ($query) => $query->from($table)->whereColumn("{$table}.wdb_chart_id", 'wdb_charts.id');
                DB::table('wdb_charts')->whereIn('id', $chunk)->whereNotExists($used('wdb_plays'))
                    ->whereNotExists($used('wdb_dan_play_songs'))->whereNotExists($used('wdb_ai_battles'))->delete();
                // The rest are custom charts again, as an upload files them.
                DB::table('wdb_chart_song')->whereIn('wdb_chart_id', $chunk)->where('source', 'Community')->delete();
                WaddamburoSongs::attach(DB::table('wdb_charts')->whereIn('id', $chunk)
                    ->whereNotExists($used('wdb_chart_song'))->get(['id', 'title', 'subtitle', 'title_en', 'subtitle_en'])
                    ->map(fn (object $chart): array => ['wdb_chart_id' => $chart->id, 'source' => 'Tja', 'title' => $chart->title,
                        'subtitle' => $chart->subtitle, 'title_en' => $chart->title_en, 'subtitle_en' => $chart->subtitle_en])->all());
            }
        });

        return [count($ids), array_values(array_unique($players))];
    }

    /** Files the charts of one community song, or of all, under the songs they are linked to. */
    private function file(?WdbCommunitySong $only = null): void
    {
        // The first file of a folder last: a song several of them share is titled as it is.
        $songs = WdbCommunitySong::query()->with('slots.chart:id,note_count')->when($only !== null, fn ($query) => $query->whereKey($only->id))->orderByDesc('id')->get();
        $own = $songs->whereNull('song_key')->where('linked_by_hand', false)->groupBy(fn (WdbCommunitySong $song): string => self::folder($song) ?? "\0{$song->id}")
            ->flatMap(fn (Collection $files): array => $files->map(fn (WdbCommunitySong $song): array => [$song->id, $files->min('id')])->all())->pluck(1, 0);
        $charts = DB::table('wdb_charts')->join('wdb_community_slots', 'wdb_community_slots.id', '=', 'wdb_charts.community_slot_id')
            ->whereIn('wdb_community_slots.wdb_community_song_id', $songs->pluck('id'))
            ->get(['wdb_charts.id', 'wdb_community_slots.wdb_community_song_id'])->groupBy('wdb_community_song_id');
        $rows = [];
        foreach ($songs as $song) {
            // A chart two files share is filed under both songs.
            $ids = $charts->get($song->id, collect())->pluck('id')->concat($song->slots->pluck('wdb_chart_id')->filter())->unique();
            foreach ($ids as $id) {
                $rows[] = [
                    'wdb_chart_id' => $id, 'source' => 'Community', 'family' => $song->song_key === null ? 'Community' : 'Namco',
                    'song_key' => $song->song_key ?? (string) ($own[$song->id] ?? $song->id), ...$song->only(['title', 'subtitle', 'title_en', 'subtitle_en']),
                ];
            }
        }
        DB::transaction(function () use ($rows, $only): void {
            $filed = fn () => DB::table('wdb_chart_song')
                ->when($only !== null, fn ($query) => $query->whereIn('wdb_chart_id', array_column($rows, 'wdb_chart_id')));
            $filed()->where('source', 'Community')->delete();
            // Uploads filed them as custom songs before the repository was followed.
            $filed()->where('source', 'Tja')
                ->whereIn('wdb_chart_id', DB::table('wdb_charts')->select('id')->whereNotNull('community_slot_id'))->delete();
            WaddamburoSongs::attach($rows);
        });
    }

    /** The note counts of the game's charts, official or not, to compare with. */
    private function countGameNotes(): void
    {
        WdbChart::query()->whereNull('note_count')->whereNotNull('notes')
            ->where(fn ($query) => $query->where('is_stock', true)->orWhereHas('songs', fn ($songs) => $songs->where('family', 'Namco')))
            ->chunkById(500, function (Collection $charts): void {
                foreach ($charts as $chart) {
                    $counted = WdbChart::judgedNotes((string) @gzdecode((string) $chart->notes));
                    if ($counted !== null) {
                        WdbChart::query()->whereKey($chart->id)->update(['note_count' => $counted[0], 'note_pattern' => $counted[1]]);
                    }
                }
            });
    }

    /**
     * The game's songs by plain title: the imported ones, then the song database's others ("taikowiki-<number>", as the
     * dan courses name songs no import has). Each: its key and note counts by course, and the
     * imported ones' note patterns (see WdbChart::judgedNotes).
     *
     * @return array<string, list<array{key: string, counts: array<int, list<int>>, patterns: list<string>}>>
     */
    private function gameSongs(bool $refresh): array
    {
        $byTitle = $this->imported(official: true);
        foreach ($this->songDatabase($refresh) as $song) {
            $byCourse = [];
            foreach (self::COURSES as $name => $course) {
                if ((int) ($song['courses'][$name]['maxCombo'] ?? 0) > 0) {
                    $byCourse[$course] = [(int) $song['courses'][$name]['maxCombo']];
                }
            }
            $byTitle[self::plain($song['title'])][] = ['key' => 'taikowiki-'.$song['songNo'], 'counts' => $byCourse, 'patterns' => []];
        }
        unset($byTitle['']);

        return $byTitle;
    }

    /**
     * The imported songs of the game, as gameSongs() has them: those with official charts, or those with none, which are
     * mostly old songs players put back into Nijiiro. Those keep the game's song id, but anyone may have uploaded them.
     *
     * @return array<string, list<array{key: string, counts: array<int, list<int>>, patterns: list<string>}>>
     */
    private function imported(bool $official): array
    {
        $byTitle = [];
        $charts = fn () => DB::table('wdb_chart_song')->join('wdb_charts', 'wdb_charts.id', '=', 'wdb_chart_song.wdb_chart_id');
        $counts = $charts()->where('wdb_charts.is_stock', $official)->where('wdb_chart_song.source', '!=', 'Community')->whereNotNull('wdb_charts.note_count')
            ->distinct()->get(['wdb_song_id', 'course', 'note_count', 'note_pattern'])->groupBy('wdb_song_id');
        $stock = $charts()->whereColumn('wdb_chart_song.wdb_song_id', 'wdb_songs.id')->where('wdb_charts.is_stock', true);
        $songs = DB::table('wdb_songs')->where('family', 'Namco')->whereExists($stock, not: ! $official)->orderBy('id')->get(['id', 'song_key', 'title']);
        foreach ($songs as $song) {
            $rows = $counts->get($song->id, collect());
            $byTitle[self::plain($song->title)][] = ['key' => $song->song_key,
                'counts' => $rows->groupBy('course')->map(fn (Collection $rows): array => $rows->pluck('note_count')->map(intval(...))->unique()->values()->all())->all(),
                'patterns' => $rows->pluck('note_pattern')->filter()->unique()->values()->all()];
        }
        unset($byTitle['']);

        return $byTitle;
    }

    /** @return list<array<string, mixed>> the last copy when today's cannot be had */
    private function songDatabase(bool $refresh): array
    {
        $path = config('services.waddamburo.community').'/song-database.json';
        $songs = null;
        try {
            $songs = $refresh ? Http::timeout(60)->get(self::SONG_DATABASE)->throw()->json() : null;
        } catch (\Throwable $exception) {
            Log::warning('The taiko-song-database could not be fetched.', ['error' => $exception->getMessage()]);
        }
        if (is_array($songs) && count($songs) > 1000) {
            file_put_contents($path, json_encode($songs, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } else {
            $songs = is_readable($path) ? json_decode((string) file_get_contents($path), true) : [];
        }

        return array_values(array_filter($songs ?? [], fn (mixed $song): bool => is_array($song) && isset($song['title'], $song['songNo'])));
    }

    /**
     * The game's song of the same title with the most difficulties of the same note count: at least one, since different
     * songs share titles. An imported one first; failing that, whatever its title (imports have romanized ones, community its
     * "-New Audio-"), the only imported song with the same note counts in every shared difficulty, at least four; then the song
     * database's; then the imported song with the most difficulties of the very same notes.
     */
    private function match(WdbCommunitySong $song, array $byTitle): ?string
    {
        $counts = self::counts($song);
        $titled = $this->titled($song, $byTitle);
        $imported = fn (array $candidate): bool => ! str_starts_with($candidate['key'], 'taikowiki-');
        if (($match = collect($titled)->first($imported)) !== null) {
            return $match['key'];
        }
        $patterns = $song->slots->pluck('chart')->where('note_count', '>=', self::TELLING_NOTES)->pluck('note_pattern')->filter()->unique()->all();
        $twins = $alike = [];
        foreach ($byTitle as $candidates) {
            foreach ($candidates as $candidate) {
                $alike[$candidate['key']] = count(array_intersect($patterns, $candidate['patterns']));
                $shared = count(array_intersect_key($candidate['counts'], $counts));
                if (count($counts) >= 4 && $shared >= 4 && $imported($candidate) && self::same($counts, $candidate) === $shared) {
                    $twins[$candidate['key']] = true;
                }
            }
        }

        if (count($twins) === 1) {
            return (string) array_key_first($twins);
        }
        $alike = array_filter($alike);
        arsort($alike);

        return $titled[0]['key'] ?? ($alike === [] ? null : (string) array_key_first($alike));
    }

    /** @return list<array{key: string, counts: array<int, list<int>>}> the game's songs of its title sharing a note count, the most alike first */
    private function titled(WdbCommunitySong $song, array $byTitle): array
    {
        $counts = self::counts($song);

        return collect([self::plain($song->title), self::plain($song->title_en)])->unique()
            ->flatMap(fn (string $title): array => $byTitle[$title] ?? [])
            ->filter(fn (array $candidate): bool => self::same($counts, $candidate) > 0)
            ->sortByDesc(fn (array $candidate): int => self::same($counts, $candidate))->values()->all();
    }

    /**
     * The folder whose files chart one song, a file's own: genre/song/file. Null for one that is on its own there: removed,
     * a chart for two players (【双打】, which the game has as another song), or too short to tell.
     */
    private static function folder(WdbCommunitySong $song): ?string
    {
        $alone = $song->removed_at !== null || substr_count((string) $song->path, '/') < 2
            || str_contains((string) $song->title, '双打') || max([0, ...self::counts($song)]) < self::TELLING_NOTES;

        return $alone ? null : dirname($song->path);
    }

    /** @return array<int, int> its current charts' note counts by course */
    private static function counts(WdbCommunitySong $song): array
    {
        return $song->slots->filter(fn (WdbCommunitySlot $slot): bool => $slot->chart?->note_count !== null)
            ->mapWithKeys(fn (WdbCommunitySlot $slot): array => [(int) $slot->course => (int) $slot->chart->note_count])->all();
    }

    /** In how many courses a candidate has the same note count. */
    private static function same(array $counts, array $candidate): int
    {
        return count(array_filter($candidate['counts'],
            fn (array $notes, int $course): bool => in_array($counts[$course] ?? null, $notes, true), ARRAY_FILTER_USE_BOTH));
    }

    /** A title without width, case, spaces and punctuation, which every source writes its own way. */
    public static function plain(?string $title): string
    {
        $title = mb_strtolower((string) Normalizer::normalize($title ?? '', Normalizer::FORM_KC));

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $title);
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 255) : null;
    }

    private function git(array $arguments, string $input = '', int $timeout = 120, bool $trim = true, bool $allowFailure = false): string
    {
        // Never git's prompts, nor the audio (LFS).
        $run = Process::path($this->directory())->timeout($timeout)->input($input)
            ->env(['GIT_TERMINAL_PROMPT' => '0', 'GIT_LFS_SKIP_SMUDGE' => '1'])
            ->run(['git', ...$arguments]);
        if ($run->failed() && ! $allowFailure) {
            throw new RuntimeException('git '.$arguments[0].' failed: '.trim($run->errorOutput()));
        }

        return $trim ? trim($run->output()) : $run->output();
    }

    /** null when git fails. */
    private function tryGit(array $arguments): ?string
    {
        $run = Process::path($this->directory())->timeout(120)->run(['git', ...$arguments]);

        return $run->successful() ? trim($run->output()) : null;
    }
}
