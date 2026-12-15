<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TimelineFindRequest;
use App\Http\Requests\TimelineStoreRequest;
use App\Http\Resources\TimelineResource;
use App\Services\Api\v1\TimelineService;
use App\Services\Api\v1\TopicService;
use App\Helpers\UtilHelper;
use App\Models\Topic;
use App\Models\Camp;
use App\Models\Statement;
use App\Facades\Repositories\TimelineRepositoryFacade as TimelineRepository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Artisan;
use Throwable;

class TimelineController extends Controller
{
    public function store(TimelineStoreRequest $request)
    {
        try{
            $topicNumber = (int) $request->input('topic_num');
            $asOfTime = (int) $request->input('asofdate');
            $updateAll = (int) $request->input('update_all', 0);
            $message = $request->input('message');
            $type = $request->input('type');
            $id = $request->input('id');
            $old_parent_id = $request->input('old_parent_id');
            $new_parent_id = $request->input('new_parent_id');
            $url = $request->input('url');

            app(TimelineService::class)->releaseGracePeriods($topicNumber);

            $timeline = app(TimelineService::class)->upsertTimeline($topicNumber, '', $asOfTime, $message, $type, $id, $old_parent_id, $new_parent_id, '', '', '', $updateAll, $request, '', 0, $url);

            return new TimelineResource(array($timeline));
        } catch (Throwable $e) {
            return response()->json((new UtilHelper())->exceptionResponse($e, $request->input('tracing') ?? false), 500);
        }
    }

    public function find(TimelineFindRequest $request)
    {
        try{
            $topicNumber = (int) $request->input('topic_num');
            $algorithm = $request->input('algorithm');
            $asOfTime = time();

            $conditions = (new TimelineService())->getConditions($topicNumber, $algorithm);
            $mongoTree = TimelineRepository::findTimeline($conditions);
            $topicExistInMySql = TopicService::checkTopicInMySql($topicNumber, $asOfTime);

            if ((!$mongoTree || !count($mongoTree)) && $topicExistInMySql) {
                // Artisan::call returns the exit code (0 on success), so refetch unconditionally.
                Artisan::call('timeline:all', ['topic_num' => $topicNumber, 'algorithm_id' => $algorithm]);
                $mongoTree = TimelineRepository::findTimeline($conditions);
            }
       
            $tree = ($mongoTree && count($mongoTree)) ? collect([$mongoTree[0]]) : [];
 
            $response = new TimelineResource($tree);
        
            return $response;
        } catch (Throwable $e) {
            return response()->json((new UtilHelper())->exceptionResponse($e, $request->input('tracing') ?? false), 500);
        }
    }
}
