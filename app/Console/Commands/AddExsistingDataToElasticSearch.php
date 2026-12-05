<?php

namespace App\Console\Commands;

use App\Models\Camp;
use App\Models\Nickname;
use App\Models\Search;
use App\Models\Statement;
use App\Models\Topic;
use App\Repository\Search\SearchSyncRepository;
use App\Services\Search\ElasticIndexDefinition;
use App\Services\Search\ElasticIndexGateway;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cron-safe rebuild of the search index (behaviour ported from API UI-UX-Overhaul #1404).
 * - one run at a time per host (non-blocking flock in storage/framework; released by the OS if the process dies)
 * - skips when the index already has documents, unless --force
 * - aborts before touching the index when the stored procedure returns no rows
 */
class AddExsistingDataToElasticSearch extends Command
{
    protected $signature = 'elasticsearch:import {--force : Rebuild even when the index already has documents}';
    protected $description = 'Creates an index and imports all searchable data from MySQL to Elasticsearch';

    public function handle(ElasticIndexGateway $gateway, SearchSyncRepository $repository): int
    {
        $lockPath = storage_path('framework/elasticsearch_import.lock');
        if (!is_dir(dirname($lockPath))) {
            @mkdir(dirname($lockPath), 0775, true);
        }
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) {
            $this->error("Cannot open lock file {$lockPath}.");
            return self::FAILURE;
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            $this->warn('elasticsearch:import is already running. Exiting.');
            Log::warning('elasticsearch:import skipped: another run holds the lock.');
            return self::SUCCESS;
        }

        try {
            return $this->import($gateway, $repository);
        } catch (Throwable $e) {
            Log::error('Elasticsearch import error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            $this->error('An error occurred. Check logs for details.');
            return self::FAILURE;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            Log::info('Elasticsearch import finished at: ' . date('y-m-d-h-i-s'));
        }
    }

    private function import(ElasticIndexGateway $elasticsearch, SearchSyncRepository $repository): int
    {
        Log::info('Starting Elasticsearch import at: ' . date('y-m-d-h-i-s'));
        $indexName = ElasticIndexDefinition::NAME;

        $indexExists = $elasticsearch->exists($indexName);
        if ($indexExists && !$this->option('force')) {
            $count = $elasticsearch->count($indexName);
            if ($count > 0) {
                $this->info("Index '{$indexName}' already has {$count} documents. Skipping (use --force to rebuild).");
                return self::SUCCESS;
            }
        }

        $body = $repository->syncAndFetch();
        Log::info('Fetched ' . $body->count() . ' records from MySQL.');
        if ($body->isEmpty()) {
            $this->warn('The sync procedure returned 0 rows. Aborting; the existing index is left untouched.');
            Log::warning('elasticsearch:import aborted: 0 rows from sp_sync_data_to_elasticsearch.');
            return self::SUCCESS;
        }

        if ($indexExists) {
            $elasticsearch->delete($indexName);
            Log::info("Index '{$indexName}' deleted successfully.");
        }
        $elasticsearch->create(ElasticIndexDefinition::create());
        Log::info("Index '{$indexName}' created successfully.");

        $failed = false;
        $chunks = array_chunk($body->toArray(), 250);

            foreach ($chunks as $chunk) {
                $bulkData = [];
                // Pre-fetch necessary data
                $topicNames = Topic::whereIn("id", array_column($chunk, 'record_id'))->pluck('topic_name', 'id');
                $nickNames =  Nickname::whereIn("id", array_column($chunk, 'record_id'))->pluck('nick_name', 'id');
                $campNames = Camp::whereIn("id", array_column($chunk, 'record_id'))->pluck('camp_name', 'id');
                $statementValues = Statement::whereIn("id", array_column($chunk, 'record_id'))->pluck('parsed_value', 'id');
            
                foreach ($chunk as $val) {
                    $type_value = '';
                    $breadcrumb_data = "";
            
                  
                    
                    switch ($val['type']) {
                        case 'topic':
                            $type_value = $topicNames[$val['record_id']] ?? '';
                            break;
                        
                        case 'nickname':
                            $type_value = $nickNames[$val['record_id']] ?? '';
                            break;
                        
                        case 'camp':
                            $campNum = $val['camp_num'];
                            $topicNum = $val['topic_num'];
                            $type_value = $campNames[$val['record_id']] ?? '';
                            $liveTopic = Topic::getLiveTopic($topicNum);
                            if ($liveTopic) {
                                $breadcrumb_data = Search::getCampBreadCrumbData($liveTopic, $topicNum, $campNum);
                            }else{
                                $breadcrumb_data = "";
                            }
                            break;
                        
                        case 'statement':
                            $campNum = $val['camp_num'];
                            $topicNum = $val['topic_num'];
                            $type_value = substr($statementValues[$val['record_id']] ?? '', 0, 500);
                            $liveTopic = Topic::getLiveTopic($topicNum);
                            if ($liveTopic) {
                                $breadcrumb_data = Search::getCampBreadCrumbData($liveTopic, $topicNum, $campNum);
                            }else{
                                $breadcrumb_data = "";
                            }
                            break;
                    }
                    // **Fix Filtering Condition**
                    if (($val['type'] === 'camp' || $val['type'] === 'statement') && (empty($breadcrumb_data))) {
                        Log::info("Skipping Record ID: {$val['record_id']} {$val['type']} due to empty breadcrumb data.");
                        continue; // Skip this record
                    }
                    $bulkData[] = ['index' => ['_index' => ElasticIndexDefinition::NAME, '_id' => $val['id']]];

                    $bulkData[] = [
                        'id'             => $val['id'],
                        'type_value'     => $type_value,
                        'type'           => $val['type'],
                        'camp_num'       => $val['camp_num'],
                        'topic_num'      => $val['topic_num'],
                        'statement_num'  => $val['statement_num'],
                        'go_live_time'   => $val['go_live_time'],
                        'nick_name_id'   => $val['nick_name_id'],
                        'support_count'  => $val['support_count'],
                        'namespace'      => $val['namespace'],
                        'link'           => $val['link'],
                        'is_live'        => $val['is_live'],
                        'is_archive'     => $val['is_archive'],
                        'breadcrumb_data'=> $breadcrumb_data,
                        'record_id'      => $val['record_id']
                    ];
                }
                
                Log::info('Payload size: ' . strlen(json_encode($bulkData)) . ' bytes');
                if (empty($bulkData)) {
                    continue;
                }
                $maxRetries = 3;
                for ($retries = 1; $retries <= $maxRetries; $retries++) {
                    try {
                        $response = $elasticsearch->bulk($bulkData);
                        if (!empty($response['errors'])) {
                            throw new Exception('Bulk indexing encountered errors.');
                        }
                        break;
                    } catch (Exception $e) {
                        Log::warning("Bulk indexing attempt {$retries} failed: " . $e->getMessage());
                        if ($retries >= $maxRetries) {
                            Log::error('Bulk indexing failed after ' . $maxRetries . ' attempts.');
                            $this->error('Some records failed to index. Check logs.');
                            $failed = true;
                        }
                    }
                }
                $elasticsearch->refresh($indexName);
            }

        if ($failed) {
            return self::FAILURE;
        }
        Log::info('Bulk indexing completed successfully.');
        $this->info('Bulk indexing completed successfully.');
        return self::SUCCESS;
    }
}
