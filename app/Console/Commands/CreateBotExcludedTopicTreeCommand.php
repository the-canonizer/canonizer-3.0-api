<?php

namespace App\Console\Commands;

use App\Models\{CommandHistory, Topic};
use App\Services\Api\v1\TreeService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pre-computes the bot-free score variant (*_excl_bots fields) on existing Mongo tree
 * documents, so tree/get with exclude_bots=1 does not compute it on request.
 * Port of canonizer-service 0b3d054 CreateBotExcludedTopicTreeCommand.
 */
class CreateBotExcludedTopicTreeCommand extends Command
{
    protected $signature = 'tree:bot:all {asOfTime?} {--topic=* : Limit to these topic numbers}';

    protected $description = 'Store the bot-excluded score variant on the tree of all topics';

    public function handle(): int
    {
        $asOfTime = (int) ($this->argument('asOfTime') ?: time());
        $commandHistory = CommandHistory::create([
            'name' => 'tree:bot:all',
            'parameters' => ['asOfTime' => $asOfTime],
            'started_at' => Carbon::now()->timestamp,
        ]);

        try {
            $topicNumbers = array_map('intval', (array) $this->option('topic'));
            if (empty($topicNumbers)) {
                $topicNumbers = Topic::query()->distinct()->pluck('topic_num')->map(fn ($n) => (int) $n)->all();
            }
            $treeService = app(TreeService::class);
            foreach ($topicNumbers as $topicNumber) {
                $treeService->upsertTree($topicNumber, 'blind_popularity', $asOfTime, 1, [], true);
            }
            Log::info('tree:bot:all processed ' . count($topicNumbers) . ' topics');
        } catch (Throwable $th) {
            Log::error('tree:bot:all crashed: ' . $th->getMessage());
            $commandHistory->error_output = $th->getMessage();
            $commandHistory->finished_at = Carbon::now()->timestamp;
            $commandHistory->save();
            return self::FAILURE;
        }

        $commandHistory->finished_at = Carbon::now()->timestamp;
        $commandHistory->save();
        return self::SUCCESS;
    }
}
