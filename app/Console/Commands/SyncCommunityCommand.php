<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Http\Controllers\WaddamburoController;
use App\Http\Controllers\WaddamburoDanController;
use App\Models\Player;
use App\Models\User;
use App\Models\WdbPlay;
use App\Notifications\WaddamburoNotice;
use App\Services\WaddamburoCommunity;
use App\Services\WaddamburoRankAggregateService;
use App\Services\WaddamburoScorer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/** Follows the community chart repository (see WaddamburoCommunity), daily: its charts are ranked, each difficulty on one board whatever its edits. */
#[Signature('app:sync-community
    {--force : Apply even when many songs were removed}
    {--reread : Read every file again, after a Waddamburo that reads some charts differently}
    {--repository= : Another repository to follow (tests)}')]
#[Description('Rank the community repository\'s charts and file them under their songs')]
class SyncCommunityCommand extends Command
{
    public function handle(WaddamburoCommunity $community, WaddamburoScorer $scorer, WaddamburoRankAggregateService $aggregates): int
    {
        if (blank($this->option('repository') ?? config('services.waddamburo.community_repository'))) {
            $this->error('WADDAMBURO_COMMUNITY_REPOSITORY is not set.');

            return self::FAILURE;
        }
        // The whole repository's titles and slots are held at once on a first sync.
        ini_set('memory_limit', '1G');
        File::ensureDirectoryExists(config('services.waddamburo.community'));
        try {
            $result = $community->sync((bool) $this->option('force'), $this->option('repository'), (bool) $this->option('reread'));
            // Every time: a chart import or the song database can bring the song a community one was missing.
            $links = $community->link();
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());
            User::query()->where('role', UserRole::Admin)->get()
                ->each(fn (User $admin) => $admin->notify(new WaddamburoNotice('Community sync failed: '.mb_substr($exception->getMessage(), 0, 300), 'warning')));

            return self::FAILURE;
        }

        // Plays that waited for a chart's notes score now, and everyone on a changed board counts again.
        WdbPlay::query()->whereNull('rescored_at')->whereIn('wdb_chart_id', DB::table('wdb_charts')->select('id')->whereNotNull('community_slot_id'))
            ->chunkById(500, fn ($plays) => $scorer->rescore($plays));
        Player::query()->whereIn('baid', $links['players'])->get()->each(fn (Player $player) => $aggregates->recompute($player));
        // An edited chart is a new one, with a most pp of its own; plays keep the pp of the notes they were played on.
        $this->call('app:rate-waddamburo-charts');
        Cache::forget(WaddamburoDanController::CATALOGUE_KEY);
        Cache::forget(WaddamburoController::RANKED_CHARTS_KEY);
        if ($result === null) {
            $this->info('The community repository has nothing new.');
        } else {
            $this->info("Synced {$result['files']} versions of files, ".count($result['charts'])." charts filed; {$result['left']} from branches have no song.");
            foreach ($result['unreadable'] as $error) {
                $this->warn($error);
            }
        }
        $this->info("{$links['linked']} songs filed under the game's, {$links['unlinked']} on their own. {$links['dropped']} charts without the game's note count left out.");

        return self::SUCCESS;
    }
}
