<?php

namespace App\Console\Commands;

use App\Services\WaddamburoTitles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('app:import-waddamburo-ai-challenge {file : Latest Green localaitaskboard.xml} {--dry-run}')]
#[Description('Replace the shared rank 10 AI Battle challenge songs')]
class ImportWaddamburoAiChallenge extends Command
{
    public function handle(WaddamburoTitles $titles): int
    {
        $path = $this->argument('file');
        $xml = is_file($path) ? @simplexml_load_file($path, options: LIBXML_NONET) : false;
        $folders = $xml ? $xml->xpath('/boost_serialization/localaitaskboard/airank[.=10]/following-sibling::*[1][self::folder]') : [];
        $folder = $folders[0] ?? null;
        if (count($folders) !== 1 || (int) $folder->size < 1 || count($folder->data) !== (int) $folder->size) {
            $this->error('Missing or incomplete rank 10 folder.');

            return self::FAILURE;
        }
        $ids = [];
        foreach ($titles->musicInfo() as $key => $song) {
            $ids[$song['uid']] = (string) $key;
        }
        $rows = [];
        foreach ($folder->data as $entry) {
            $id = $ids[(string) $entry] ?? null;
            if ($id === null || isset($rows[$id])) {
                $this->error('Unknown or duplicate song in rank 10 folder.');

                return self::FAILURE;
            }
            $rows[$id] = ['music_id' => $id];
        }
        if (! $this->option('dry-run')) {
            DB::transaction(function () use ($rows): void {
                DB::table('wdb_ai_challenge_songs')->delete();
                DB::table('wdb_ai_challenge_songs')->insert(array_values($rows));
            });
        }
        $this->info(count($rows).' rank 10 challenge songs resolved.');

        return self::SUCCESS;
    }
}
