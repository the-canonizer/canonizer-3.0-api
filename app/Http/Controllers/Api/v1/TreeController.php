<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TreeStoreRequest;
use App\Http\Requests\TreeFindRequest;
use App\Exceptions\Camp\InvalidAlgorithmException;
use App\Http\Resources\TreeResource;
use App\Services\Api\v1\TreeService;
use App\Services\Api\v1\CampService;
use App\Services\Api\v1\TopicService;
use App\Services\Api\v1\AlgorithmService;
use App\Helpers\UtilHelper;
use App\Helpers\Helpers;
use App\Models\Topic;
use App\Models\Camp;
use App\Models\Statement;
use App\Models\TopicSupport;
use App\Events\IncreaseTopicViewCountEvent;
use App\Facades\Repositories\TreeRepositoryFacade as TreeRepository;
use App\Facades\Services\TopicServiceFacade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Throwable;
use Exception;

class TreeController extends Controller
{
    public function store(TreeStoreRequest $request)
    {
        $tree = app(TreeService::class)->storeTree($request->all());

        return new TreeResource(array($tree));
    }

    public function find(TreeFindRequest $request)
    {
        try {
            $topicNumber = (int) $request->input('topic_num');
            $algorithm = $request->input('algorithm');
            $asOf = $request->input('asOf');
            $asOfTime = ($asOf == "default" || $asOf == "review") ? time() : ceil($request->input('asofdate'));
            $updateAll = (int) $request->input('update_all', 0);
            $fetchTopicHistory = $request->input('fetch_topic_history');
            $asOfDate = Helpers::getStartOfTheDay($asOfTime);
            $campNumber = (int) $request->input('camp_num', 1);
            $topicId = $topicNumber . '_' . $campNumber;
            $currentUserNickIds = $request->input('current_user') ? Helpers::getNickNamesByEmail($request->input('current_user')) : [];

            $excludeBots = $request->boolean('exclude_bots');
            $commandSignature = $excludeBots ? "tree:bot:all" : "tree:all";
            $commandStatement = "php artisan " . $commandSignature;
            $algorithms = (new AlgorithmService())->getAlgorithmKeyList("tree");
            $commandStatus = (new UtilHelper())->getCommandRuningStatus($commandStatement, $commandSignature);

            if ($excludeBots) {
                // Bot-free variant: use the pre-computed Mongo fields (tree:bot:all) when
                // present for this exact date, otherwise compute from MySQL.
                $mongoTree = (in_array($algorithm, $algorithms) && !$fetchTopicHistory && !$commandStatus && $asOf != "review")
                    ? TreeRepository::findTree((new TreeService())->getConditions($topicNumber, $algorithm, $asOfDate))
                    : null;
                if ($mongoTree && count($mongoTree) && !empty($mongoTree[0]['tree_structure_excl_bots'])) {
                    $tree = collect([$mongoTree[0]['tree_structure_excl_bots']]);
                } else {
                    $tree = array((new TreeService())->getTopicTreeFromMysql($topicNumber, $algorithm, $asOfTime, $updateAll, $request, (int) $fetchTopicHistory, true));
                }
            } elseif (in_array($algorithm, $algorithms) && !$fetchTopicHistory && !$commandStatus) {
                $conditions = (new TreeService())->getConditions($topicNumber, $algorithm, $asOfDate);
                $isLastJobPending = DB::table('jobs')->where('queue', config('services.canonizer.queue_name'))->where('model_id', $topicNumber)->orWhere('unique_id', $topicId)->first();
                $latestProcessedJobStatus = DB::table('processed_jobs')->where('topic_num', $topicNumber)->orderBy('id', 'desc')->first();

                if ($isLastJobPending || $asOf == "review") {
                    $tree = array((new TreeService())->getTopicTreeFromMysql($topicNumber, $algorithm, $asOfTime, $updateAll, $request));
                } else {
                    if (($latestProcessedJobStatus && $latestProcessedJobStatus->status == 'Success') || !$latestProcessedJobStatus) {
                        $mongoTree = TreeRepository::findLatestTree($conditions);
                        if ($mongoTree && count($mongoTree)) {
                            if ($asOfDate < $mongoTree[0]->as_of_date) {
                                $mongoTree = TreeRepository::findTree($conditions);
                                if (!$mongoTree || !count($mongoTree)) {
                                    if (TopicService::checkTopicInMySql($topicNumber, $asOfTime)) {
                                        $mongoTree = array((new TreeService())->upsertTree($topicNumber, $algorithm, $asOfTime, $updateAll, $request));
                                    }
                                }
                            }
                            if ($mongoTree && count($mongoTree)) {
                                $tree = collect([$mongoTree[0]['tree_structure']]);
                                if (!$tree[0][1]['title'] || ($request->asOf == "review" && !$tree[0][1]['review_title'])) {
                                    $tree = array((new TreeService())->getTopicTreeFromMysql($topicNumber, $algorithm, $asOfTime, $updateAll, $request));
                                }
                            } else {
                                $tree = array((new TreeService())->getTopicTreeFromMysql($topicNumber, $algorithm, $asOfTime, $updateAll, $request));
                            }
                        } else {
                            $tree = array((new TreeService())->getTopicTreeFromMysql($topicNumber, $algorithm, $asOfTime, $updateAll, $request));
                        }
                    } else {
                        $tree = array((new TreeService())->getTopicTreeFromMysql($topicNumber, $algorithm, $asOfTime, $updateAll, $request));
                    }
                }
            } else {
                $tree = array((new TreeService())->getTopicTreeFromMysql($topicNumber, $algorithm, $asOfTime, $updateAll, $request, $fetchTopicHistory));
            }

            $response = new TreeResource($tree);
            $responseArray = json_decode(json_encode($response), true);

            if (array_key_exists('data', $responseArray) && count($responseArray['data'])) {
                if ($asOf == 'bydate') {
                    $topicCreatedDate = TopicService::getTopicCreatedDate($topicNumber);
                    $campCreatedDate = CampService::getCampCreatedDate($campNumber, $topicNumber);
                    $responseArray['data'][0][1]['is_valid_as_of_time'] = $asOfTime >= $topicCreatedDate;
                    if ($campNumber != 1 && $asOfTime < $campCreatedDate) {
                        $responseArray['data'][] = ['camp_exist' => $asOfDate >= $campCreatedDate, 'created_at' => $campCreatedDate];
                    }
                }
                $responseArray['data'][0][1]['collapsedTreeCampIds'] = array_reverse(Helpers::renderParentsCampTree($topicNumber, $campNumber));
            }

            if ($request->has('view')) {
                event(new IncreaseTopicViewCountEvent($topicNumber, $campNumber, ceil($request->input('asofdate')), $request->view));
            }

            // Error envelopes (e.g. status_code 401/404) carry no camp or tree data.
            if (($responseArray['status_code'] ?? 200) !== 200) {
                $responseArray['data'] = [];
                return $responseArray;
            }

            $responseArray['data'][0][1]['camp_views'] = intval(Helpers::getCampViewsByDate($topicNumber, $campNumber));
            $liveTopic = TopicServiceFacade::getLiveTopic($topicNumber, time());

            if ($liveTopic->is_rank_hidden) {
                if (!TopicSupport::checkIfAnySupportExists($topicNumber, $currentUserNickIds)) {
                    $responseArray['data'][0][1]['rank_hidden'] = true;
                    $this->removeSupportTree($responseArray['data'][0][1]);
                }
            }

            return $responseArray;
        } catch (InvalidAlgorithmException $e) {
            return TreeFindRequest::invalidAlgorithmResponse(['algorithm' => [$e->getMessage()]]);
        } catch (Throwable $e) {
            return response()->json((new UtilHelper())->exceptionResponse($e, $request->input('tracing') ?? false), 500);
        }
    }

    function removeSupportTree(&$node)
    {
        if (isset($node['support_tree'])) unset($node['support_tree']);
        if (isset($node['children'])) {
            foreach ($node['children'] as &$child) $this->removeSupportTree($child);
        }
    }
}
