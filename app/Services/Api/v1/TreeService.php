<?php

namespace App\Services\Api\v1;

use App\Facades\Services\CampServiceFacade as CampService;
use App\Facades\Repositories\TreeRepositoryFacade as TreeRepository;
use App\Helpers\DateTimeHelper;
use App\Services\Api\v1\TopicService;
use App\Services\Api\v1\AlgorithmService;
use Illuminate\Support\Facades\Log;
use App\Services\ChangeLiveService;
use App\Models\Topic;
use App\Models\Tree;
use App\Models\Camp;
use App\Models\Statement;
use Exception;

class TreeService
{
    public function prepareMongoArr($tree, $topic = null, $reviewTopic = null, $asOfDate = null, $algorithm = null, $topicCreatedByNickId = null, bool $excludeBots = false)
    {
        if ($excludeBots) {
            // Bot-free variant: only these fields, merged into the existing document.
            return [
                "tree_structure_excl_bots" => $tree,
                "topic_score_excl_bots" => isset($tree[1]['score']) && !is_string($tree[1]['score']) ? $tree[1]['score'] : 0,
                "topic_full_score_excl_bots" => isset($tree[1]['full_score']) && !is_string($tree[1]['full_score']) ? $tree[1]['full_score'] : 0,
            ];
        }
        $namespaceId = isset($topic->namespace_id) ? $topic->namespace_id : '';
        $reviewNamespaceId = isset($reviewTopic->namespace_id) ? $reviewTopic->namespace_id : '';
        $topicScore = isset($tree[1]['score']) && !is_string($tree[1]['score']) ? $tree[1]['score'] : 0;
        $topicFullScore = isset($tree[1]['full_score']) && !is_string($tree[1]['full_score']) ? $tree[1]['full_score'] : 0;
        $topicTitle = isset($tree[1]['title']) ? $tree[1]['title'] :  '';
        $topicNumber = isset($tree[1]['topic_id']) ? $tree[1]['topic_id'] :  '';
        $submitter_nick_id = isset($tree[1]['submitter_nick_id']) ? $tree[1]['submitter_nick_id'] :  '';

        $mongoArr = [
        "topic_id" => $topicNumber,
        "topic_name" => $topicTitle,
        "algorithm_id" => $algorithm,
        "tree_structure" => $tree,
        "namespace_id" => $namespaceId,
        "review_namespace_id" => $reviewNamespaceId,
        "topic_score" => $topicScore,
        "topic_full_score" => $topicFullScore,
        "as_of_date" => $asOfDate,
        "submitter_nick_id" =>$submitter_nick_id,
        "created_by_nick_id"=>$topicCreatedByNickId
        ];

        return $mongoArr;
    }

    public function getConditions($topicNumber, $algorithm, $asOfDate)
    {
        return [
            'topic_id' => $topicNumber,
            'algorithm_id' => $algorithm,
            'as_of_date' => $asOfDate
        ];
    }

    /**
     * Store the tree for a topic: commit changes whose grace period is over, upsert the
     * Mongo tree, then agree to a live-time change. Same steps as POST api/v1/tree/store,
     * shared with the CanonizerService queued job so both run in-process.
     */
    public function storeTree(array $input)
    {
        $topicNumber = (int) ($input['topic_num'] ?? 0);
        $algorithm = $input['algorithm'] ?? null;
        $asOfTime = (int) ($input['asofdate'] ?? 0);
        $updateAll = (int) ($input['update_all'] ?? 0);
        $model_id = $input['model_id'] ?? NULL;
        $model_type = $input['model_type'] ?? NULL;
        $job_type = $input['job_type'] ?? NULL;
        $camp_num = (int) ($input['camp_num'] ?? 0);
        $event_type = $input['event_type'] ?? NULL;
        $pre_LiveId = $input['pre_LiveId'] ?? NULL;

        $currentTime = time();

        $topics = Topic::select('id', 'submit_time')->where('topic_num', $topicNumber)->where('grace_period', '1')->where('objector_nick_id', NULL)->orderBy('submit_time', 'asc')->get();
        foreach ($topics as $topic) {
            if ($currentTime > ($topic->submit_time + env('COMMIT_TIME_DELAY_IN_SECONDS'))) {
                if (!$this->commitTheChange($topic->id, 'topic')) {
                    throw new Exception('Authentication Issue!', 401);
                }
            }
        }

        $camps = Camp::select('id', 'submit_time')->where('topic_num', $topicNumber)->where('grace_period', '1')->where('objector_nick_id', NULL)->orderBy('submit_time', 'asc')->get();
        foreach ($camps as $camp) {
            if ($currentTime > ($camp->submit_time + env('COMMIT_TIME_DELAY_IN_SECONDS'))) {
                if (!$this->commitTheChange($camp->id, 'camp', $camp->old_parent_camp_num, $camp->parent_camp_num)) {
                    throw new Exception('Authentication Issue!', 401);
                }
            }
        }

        $statements = Statement::select('id', 'submit_time')->where('topic_num', $topicNumber)->where('grace_period', '1')->where('objector_nick_id', NULL)->orderBy('submit_time', 'asc')->get();
        foreach ($statements as $statement) {
            if ($currentTime > ($statement->submit_time + env('COMMIT_TIME_DELAY_IN_SECONDS'))) {
                if (!$this->commitTheChange($statement->id, 'statement')) {
                    throw new Exception('Authentication Issue!', 401);
                }
            }
        }

        $tree = $this->upsertTree($topicNumber, $algorithm, $asOfTime, $updateAll, $input);

        if ($job_type == "live-time-job" && !empty($model_id) && !empty($model_type)) {
            $this->agreeToChange($model_id, $topicNumber, $camp_num, $event_type, $pre_LiveId, $model_type);
        }

        return $tree;
    }

    public function upsertTree($topicNumber, $algorithm, $asOfTime, $updateAll = 0, $request = [], bool $excludeBots = false)
    {
        $algorithms = (new AlgorithmService())->getCacheAlgorithms($updateAll, $algorithm,"tree");
        $rootUrl =  $this->getRootUrl($request);
        $asOf = $request['asOf'] ?? 'default';
        $startCamp = 1;
        $topicCreatedByNickId = (new TopicService())->getTopicAuthor($topicNumber);
        $rtnTree = '';
        foreach ($algorithms as $algo) {
            Log::info('Processing algorithm: ' . $algo);
            try {
                $tree = CampService::prepareCampTree($algo, $topicNumber, $asOfTime, $startCamp, $rootUrl, null, $asOf, 0, $excludeBots);
                Log::info('Tree prepared for algorithm: ' . $algo);
                $topic = (new TopicService())->getLiveTopic($topicNumber, $asOfTime, ['nofilter' => false]);
                $topicInReview = (new TopicService())->getReviewTopic($topicNumber);
                $asOfDate = (new DateTimeHelper())->getAsOfDate($asOfTime);
                $mongoArr = $this->prepareMongoArr($tree, $topic, $topicInReview, $asOfDate, $algo, $topicCreatedByNickId, $excludeBots);
                $conditions = $this->getConditions($topicNumber, $algo, $asOfDate);
                Log::info('Conditions and MongoArr prepared for algorithm: ' . $algo);

            } catch (\Exception $th) {
                Log::error('Error in upsertTree loop: ' . $th->getMessage());
                return ["status_code" => 401, "message" => "Unauthorized", "data" => [], "error" => $th->getMessage()];
            }

            if ($excludeBots && !Tree::where($conditions)->exists()) {
                // Never create a document that has only the bot-free fields: default
                // readers expect tree_structure. Return the computed tree unsaved.
                if ($algorithm == $algo) {
                    $rtnTree = array_merge($conditions, $mongoArr);
                }
                continue;
            }
            Log::info('Calling TreeRepository::upsertTree for algorithm: ' . $algo);
            $tree = TreeRepository::upsertTree($mongoArr, $conditions);
            if ($algorithm == $algo) {
                $rtnTree = $tree;
            }
        }

        return $rtnTree;
    }

    public function getTopicTreeFromMysql($topicNumber, $algorithm, $asOfTime, $updateAll = 0, $request = [], $fetchTopicHistory = 0, bool $excludeBots = false){

        $rootUrl =  $this->getRootUrl($request);
        $asOf = $request->asOf ?? 'default';
        $startCamp = 1;
        try {
           $tree = CampService::prepareCampTree($algorithm, $topicNumber, $asOfTime, $startCamp, $rootUrl, $nickNameId = null, $asOf, (int) $fetchTopicHistory, $excludeBots);
        }
        catch (\Exception $th) {
            return ["status_code" => 401, "message" => "Unauthorized", "data" => [], "error" => $th->getMessage()];
        }

        return $tree;
    }

    public function getRootUrl($request){
         $url = rtrim((string) request()->headers->get('referer'), "/");
         $rootUrl = $url !== '' ? $url : (string) config('services.canonizer.referer_url', '');
         return $rootUrl;
    }

    private function agreeToChange($changeId, $topic_num, $camp_num, $event_type, $pre_LiveId, $change_for = "")
    {
        $result = app(ChangeLiveService::class)->agreeForLive([
            'record_id' => $changeId,
            'topic_num' => $topic_num,
            'camp_num'  => $camp_num,
            'change_for'=> $change_for,
            'event_type'=> $event_type,
            'pre_LiveId'=> $pre_LiveId,
        ]);
        $this->throwIfUnauthorized($result);
        return true;
    }

    private function commitTheChange($id, $type, $oldParentCampNum = null, $parentCampNum = null)
    {
        $result = app(ChangeLiveService::class)->commit([
            "id" => $id,
            "type" => $type,
            "old_parent_camp_num" => $oldParentCampNum,
            "parent_camp_num" => $parentCampNum,
        ]);
        $this->throwIfUnauthorized($result);
        return true;
    }

    private function throwIfUnauthorized(array $result): void
    {
        if (($result['status_code'] ?? null) == 401) {
            throw new Exception('Authentication Issue!', 401);
        }
    }
}
