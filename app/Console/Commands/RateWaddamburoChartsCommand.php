<?php

namespace App\Console\Commands;

use App\Models\WdbChart;
use App\Services\WaddamburoScorer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/** Asks the scorer how much pp each ranked chart can give (wdb_charts.pp_max); scheduled, so newly ranked charts get theirs. */
#[Signature('app:rate-waddamburo-charts {--all : Rate every ranked chart again, after the scorer\'s pp rules change}')]
#[Description('Work out the most pp the ranked Waddamburo charts can give')]
class RateWaddamburoChartsCommand extends Command
{
    public function handle(WaddamburoScorer $scorer): int
    {
        $rated = 0;
        WdbChart::query()->whereNotNull('ranked_at')->whereNotNull('notes')
            ->when(! $this->option('all'), fn ($charts) => $charts->whereNull('pp_max'))
            ->select(['id', 'notes', 'source'])
            ->chunkById(1000, function (Collection $charts) use ($scorer, &$rated): void {
                $rated += $scorer->rate($charts);
            });
        $this->info("Rated {$rated} chart(s).");

        return self::SUCCESS;
    }
}
