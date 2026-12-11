<?php

namespace App\Jobs;

use App\Facades\Util;
use App\Models\ProcessedJob;
use App\Services\Api\v1\TreeService;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;

class CanonizerService implements ShouldQueue, ShouldBeUnique
{
    use InteractsWithQueue, Queueable, SerializesModels;

    private $canonizerData;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($data)
    {
        $this->canonizerData = $data;
    }

    public function uniqueId()
    {
        if (isset($this->canonizerData['isUniqueJob']) && $this->canonizerData['isUniqueJob']) {
            return $this->canonizerData['topic_num']. '_' .$this->canonizerData['camp_num'];
        } else {
            return null;
        }
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        // Get payload of the job to log
        $jobPayload = $this->job?->getRawBody();
        $updateAll = 0;

        if(!$this->validateRequestData($this->canonizerData)) {
            return;
        }
        if(array_key_exists('updateAll', $this->canonizerData)) {
            $updateAll = $this->canonizerData['updateAll'];
        }

        if(array_key_exists('model_id', $this->canonizerData['additional_info']) && array_key_exists('model_type', $this->canonizerData['additional_info']) ) {
            if($this->canonizerData['additional_info']['model_type'] == 'camp')
                Util::parentCampChangedBasedOnCampChangeId($this->canonizerData['additional_info']['model_id']);
                sleep(1);
        }

        $requestBody = [
            'topic_num'         => $this->canonizerData['topic_num'],
            'asofdate'          => $this->canonizerData['asOfDate'],
            'algorithm'         => $this->canonizerData['algorithm'],
            'update_all'        => $updateAll,
            'model_id'          => $this->canonizerData['additional_info']['model_id'] ?? NULL,
            'model_type'        => $this->canonizerData['additional_info']['model_type'] ?? NULL,
            'job_type'          => $this->canonizerData['additional_info']['job_type'] ?? NULL,
            'event_type'        => $this->canonizerData['additional_info']['event_type'] ?? NULL,
            'pre_LiveId'        => $this->canonizerData['additional_info']['pre_LiveId'] ?? NULL,
            'camp_num'      => $this->canonizerData['camp_num']
        ];
        try {
            $result = app(TreeService::class)->storeTree($requestBody + ['asOf' => $this->canonizerData['asOf'] ?? 'default']);
        } catch (\Throwable $e) {
            $this->recordException($jobPayload, $e);
            throw $e;
        }
        $this->recordResult($jobPayload, $result);
    }

    /**
     * Write the processed_jobs row from an in-process service result.
     * An array with status_code >= 400 (tree envelope) or success === false
     * (legacy shape, still used by TimelineService) is a failure.
     */
    private function recordResult($jobPayload, $result): void
    {
        $failed = is_array($result)
            && (((int) ($result['status_code'] ?? 200)) >= 400 || ($result['success'] ?? null) === false);
        ProcessedJob::create([
            'payload'   => $jobPayload,
            'status'    => $failed ? 'Failed' : 'Success',
            'code'      => $failed ? (int) ($result['status_code'] ?? $result['code'] ?? 500) : 200,
            'response'  => $failed || $result === null ? null : (is_string($result) ? $result : json_encode($result)),
            'topic_num' => $this->canonizerData['topic_num'],
        ]);
    }

    private function recordException($jobPayload, \Throwable $e): void
    {
        Log::error(static::class . ' failed: ' . $e->getMessage());
        ProcessedJob::create([
            'payload'   => $jobPayload,
            'status'    => 'Failed',
            'code'      => 500,
            'response'  => null,
            'topic_num' => $this->canonizerData['topic_num'],
        ]);
    }

    /**
     * Validate request data
     * @param array $data
     * @return boolean
     */
    private function validateRequestData($data) {
        
        if(!isset($data)) {
            Log::error("Empty request data");
            return false;
        }
        if(!is_array($data)) {
            Log::error("Empty request data");
            return false;
        }

        if(empty($data['topic_num'])) {
            Log::error("Empty value for topic number");
            return false;
        }

        if(empty($data['algorithm'])) {
            Log::error("Empty value for algorithm ");
            return false;
        }

        if(empty($data['asOfDate'])) {
            Log::error("Empty value for asOfDate");
            return false;
        }
        return true;
    }

    public function failed($e) {
        Log::error("Job Failed!");
    }
}
