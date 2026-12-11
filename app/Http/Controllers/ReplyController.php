<?php

namespace App\Http\Controllers;

use App\Http\Requests\PerPageRequest;
use stdClass;
use Exception;
use Throwable;
use App\Models\Camp;
use App\Facades\Util;
use App\Models\Reply;
use App\Models\Topic;
use App\Models\Thread;
use App\Models\Nickname;
use App\Helpers\CampForum;
use Illuminate\Http\Request;
use App\Events\CampForumEvent;
use App\Http\Request\Validate;
use App\Jobs\ActivityLoggerJob;
use App\Helpers\ResponseInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Http\Request\ValidationRules;
use App\Http\Resources\ErrorResource;
use Illuminate\Support\Facades\Event;
use App\Http\Request\ValidationMessages;
use App\Facades\GetPushNotificationToSupporter;

class ReplyController extends Controller
{

    private ValidationRules $rules;

    private ValidationMessages $validationMessages;

    public function __construct(ResponseInterface $resProvider)
    {
        $this->rules = new ValidationRules;
        $this->validationMessages = new ValidationMessages;
        $this->resProvider = $resProvider;
    }

    /**
     * @OA\Post(
     *   path="/post/save",
     *   tags={"Post"},
     *   summary="Save thread",
     *   description="This API is used to save a post",
     *   operationId="postSave",
     *   security={{"loginAuthToken":{}}},
     *   @OA\RequestBody(
     *     required=true,
     *     description="Request Body JSON Parameter",
     *     @OA\MediaType(
     *          mediaType="application/json",
     *          @OA\Schema(
     *               required={"body", "nick_name", "thread_id", "camp_num", "topic_num"},
     *               @OA\Property(
     *                  property="body",
     *                  type="string",
     *                  description="Content of the post"
     *              ),
     *               @OA\Property(
     *                  property="nick_name",
     *                  type="integer",
     *                  description="Nickname ID"
     *              ),
     *               @OA\Property(
     *                  property="thread_id",
     *                  type="integer",
     *                  description="Thread ID"
     *              ),
     *               @OA\Property(
     *                  property="camp_num",
     *                  type="integer",
     *                  description="Camp Number"
     *              ),
     *               @OA\Property(
     *                  property="topic_num",
     *                  type="integer",
     *                  description="Topic Number"
     *              ),
     *               @OA\Property(
     *                  property="topic_name",
     *                  type="string",
     *                  description="Topic Name"
     *              )
     *          )
     *     )
     *   ),
     *   @OA\Response(
     *     response=200,
     *     description="Successful operation",
     *     @OA\JsonContent(
     *         type="object",
     *         @OA\Property(property="status_code", type="integer"),
     *         @OA\Property(property="message", type="string"),
     *         @OA\Property(property="error", type="string"),
     *         @OA\Property(
     *             property="data",
     *             type="object",
     *             @OA\Property(property="user_id", type="integer"),
     *             @OA\Property(property="thread_id", type="integer"),
     *             @OA\Property(property="body", type="string"),
     *             @OA\Property(property="created_at", type="string", format="date-time"),
     *             @OA\Property(property="updated_at", type="string", format="date-time"),
     *             @OA\Property(property="id", type="integer")
     *         )
     *     )
     *   ),
     *   @OA\Response(
     *     response=400,
     *     description="Something went wrong",
     *     @OA\JsonContent(
     *          oneOf={@OA\Schema(ref="#/components/schemas/ExceptionRes")}
     *     )
     *   )
     * )
     */

    public function store(Request $request, Validate $validate)
    {

        $validationErrors = $validate->validate($request, $this->rules->getPostStoreValidationRules(), $this->validationMessages->getPostStoreValidationMessages());
        if ($validationErrors) {
            return (new ErrorResource($validationErrors))->response()->setStatusCode(400);
        }
        $body_text = trim(html_entity_decode($request->body));
        if (!preg_replace('/\s+/u', '', $body_text)) {
            $status = 400;
            $message = trans('message.post.body_regex');
            return $this->resProvider->apiJsonResponse($status, $message, null, null);
        }
        try {

            if (! Gate::allows('nickname-check', $request->nick_name)) {
                return $this->resProvider->apiJsonResponse(403, trans('message.error.invalid_data'), '', '');
            }
            
            $thread = Reply::create([
                'user_id'  => $request->nick_name,
                'body'     => $request->body,
                'c_thread_id'  => $request->thread_id,
            ]);
            $nickName = '';
            $nicknameModel = Nickname::getNickName($request->nick_name);
            if (!empty($nicknameModel)) {
                $nickName = $nicknameModel->nick_name;
            }
            if ($thread) {
                $data = $thread;
                $status = 200;
                $message = trans('message.post.create_success');
                $return_url =  config('global.APP_URL_FRONT_END') .'/forum/' . $request->topic_num . '-' . Util::replaceSpecialCharacters($request->topic_name) . '/' . $request->camp_num.'-'. Util::replaceSpecialCharacters($request->camp_name) . '/threads/' . $request->thread_id;
                CampForum::notifySupportersForumPost($request->topic_num, $request->camp_num, $return_url, $request->body, $request->thread_id, $request->nick_name, $request->topic_name, "", $nickName, config('global.notification_type.Post'), config('global.notify.both'));
                $this->createOrUpdatePostActivityLog($thread, $nickName, $return_url, $request);
            
            } else {
                $data = null;
                $status = 400;
                $message = trans('message.post.create_failed');
            }
            return $this->resProvider->apiJsonResponse($status, $message, $data, null);
        } catch (Throwable $e) {
            $status = 400;
            $message = trans('message.error.exception');
            return $this->resProvider->apiJsonResponse($status, $message, null, $e->getMessage());
        }
    }

    private function createOrUpdatePostActivityLog($thread, $nickName, $link, $request, $update = false)
    {
        $threadTitle = Thread::where("id", $request->thread_id)->pluck("title")->toArray();
        
        $activitLogData = [
            'log_type' =>  "threads",
            'activity' => trans('message.activity_log_message.post_create', ['nick_name' => $nickName]),
            'url' => $link,
            'model' => $thread,
            'topic_num' => $request->topic_num,
            'camp_num' => $request->camp_num,
            'user' => $request->user(),
            'nick_name' => $nickName,
            'description' =>  $request->body,
            'thread_name' => $threadTitle[0] ?? null
        ];

        if($update) {
            $activitLogData['activity'] = trans('message.activity_log_message.post_update', ['nick_name' => $nickName]);
        }

        dispatch(new ActivityLoggerJob($activitLogData))->onQueue(env('ACTIVITY_LOG_QUEUE'));
    }

    /**
     * @OA\GET(
     *   path="/post/list/{id}",
     *   tags={"Post"},
     *   summary="List posts",
     *   description="Retrieves a list of posts for a given thread ID",
     *   operationId="postList",
     *   security={{"clientAuth":{}}},
     *   @OA\Parameter(
     *       name="id",
     *       in="path",
     *       required=true,
     *       description="Thread ID",
     *       @OA\Schema(type="integer")
     *   ),
     *   @OA\Parameter(
     *       name="page",
     *       in="query",
     *       required=false,
     *       description="Page number for pagination",
     *       @OA\Schema(type="integer", default=1)
     *   ),
     *   @OA\Parameter(
     *       name="per_page",
     *       in="query",
     *       required=false,
     *       description="Number of posts per page",
     *       @OA\Schema(type="integer", default=10)
     *   ),
     *   @OA\Response(
     *       response=200,
     *       description="Successful operation",
     *       @OA\JsonContent(
     *           type="object",
     *           @OA\Property(property="status_code", type="integer"),
     *           @OA\Property(property="message", type="string"),
     *           @OA\Property(property="error", type="string"),
     *           @OA\Property(
     *               property="data",
     *               type="object",
     *               @OA\Property(
     *                   property="items",
     *                   type="array",
     *                   @OA\Items(
     *                       type="object",
     *                       @OA\Property(property="id", type="integer"),
     *                       @OA\Property(property="user_id", type="integer"),
     *                       @OA\Property(property="camp_id", type="integer"),
     *                       @OA\Property(property="topic_id", type="integer"),
     *                       @OA\Property(property="title", type="string"),
     *                       @OA\Property(property="body", type="string"),
     *                       @OA\Property(property="created_at", type="string", format="date-time"),
     *                       @OA\Property(property="updated_at", type="string", format="date-time"),
     *                       @OA\Property(property="nick_name", type="string"),
     *                       @OA\Property(property="post_updated_at", type="string", format="date-time"),
     *                       @OA\Property(property="post_count", type="integer")
     *                   )
     *               ),
     *               @OA\Property(property="current_page", type="integer"),
     *               @OA\Property(property="per_page", type="integer"),
     *               @OA\Property(property="last_page", type="integer"),
     *               @OA\Property(property="total_rows", type="integer"),
     *               @OA\Property(property="from", type="integer"),
     *               @OA\Property(property="to", type="integer")
     *           )
     *       )
     *   ),
     *   @OA\Response(
     *       response=400,
     *       description="Something went wrong",
     *       @OA\JsonContent(
     *           oneOf={@OA\Schema(ref="#/components/schemas/ExceptionRes")}
     *       )
     *   )
     * )
    */

    public function postList(PerPageRequest $request, $id)
    {

        try {
            $per_page = !empty($request->per_page) ? $request->per_page : config('global.per_page');

            $result = Reply::leftJoin('nick_name', 'nick_name.id', '=', 'post.user_id')
            ->Join('thread as t', 't.id', '=', 'post.c_thread_id')
            ->select('post.*','nick_name.nick_name','t.topic_id')
            ->where('c_thread_id', $id)->where('is_delete','0')->latest()->paginate($per_page);


            $response = Util::getPaginatorResponse($result);
            if (empty($response)) {
                $status = 400;
                $message = trans('message.error.exception');
                return $this->resProvider->apiJsonResponse($status, $message, null, null);
            }

            foreach ($response->items as $value) {
                $isMyPost = false;
                $allNicname = Nickname::personNicknameArray();
                if (in_array($value->user_id, $allNicname)) {
                    $isMyPost = true;
                }
                $value->is_my_post = $isMyPost;
                $namspaceId =  Topic::select('namespace_id')->where('topic_num',$value->topic_id)->get();
                foreach($namspaceId as $nId){
                    $value->namespace_id = $nId->namespace_id;
                }
            }
            $status = 200;
            $message = trans('message.success.success');
            return $this->resProvider->apiJsonResponse($status, $message, $response, null);
        } catch (Throwable $ex) {
            $status = 400;
            $message = trans('message.error.exception');
            return $this->resProvider->apiJsonResponse($status, $message, null, $ex->getMessage());
        }
    }

    /**
     * @OA\Put(
     *   path="/post/update/{id}",
     *   tags={"Post"},
     *   summary="Update a post",
     *   description="This endpoint updates a post's content.",
     *   operationId="updateSave",
     *   security={{"loginAuthToken":{}}},
     *   @OA\Parameter(
     *       name="id",
     *       in="path",
     *       required=true,
     *       description="ID of the post to update",
     *       @OA\Schema(type="integer")
     *   ),
     *   @OA\RequestBody(
     *     required=true,
     *     description="Request Body JSON Parameters",
     *     @OA\JsonContent(
     *         required={"body", "thread_id", "camp_num", "topic_num"},
     *         @OA\Property(property="body", type="string"),
     *         @OA\Property(property="nick_name", type="integer"),
     *         @OA\Property(property="thread_id", type="integer"),
     *         @OA\Property(property="camp_num", type="integer"),
     *         @OA\Property(property="topic_num", type="integer"),
     *         @OA\Property(property="topic_name", type="string")
     *     )
     *   ),
     *   @OA\Response(
     *     response=200,
     *     description="Post updated successfully",
     *     @OA\JsonContent(
     *         type="object",
     *         @OA\Property(property="status_code", type="integer"),
     *         @OA\Property(property="message", type="string"),
     *         @OA\Property(property="data", type="object",
     *             @OA\Property(property="id", type="integer"),
     *             @OA\Property(property="user_id", type="integer"),
     *             @OA\Property(property="thread_id", type="integer"),
     *             @OA\Property(property="body", type="string"),
     *             @OA\Property(property="created_at", type="string"),
     *             @OA\Property(property="updated_at", type="string"),
     *             @OA\Property(property="is_delete", type="integer")
     *         )
     *     )
     *   ),
     *   @OA\Response(
     *     response=400,
     *     description="Validation error or post not found",
     *     @OA\JsonContent(
     *         oneOf={@OA\Schema(ref="#/components/schemas/ExceptionRes")}
     *     )
     *   )
     * )
    */
    public function update(Request $request, Validate $validate, $id)
    {

        $validationErrors = $validate->validate($request, $this->rules->getPostUpdateValidationRules(), $this->validationMessages->getPostUpdateValidationMessages());
        if ($validationErrors) {
            return (new ErrorResource($validationErrors))->response()->setStatusCode(400);
        }

        $body_text = trim(html_entity_decode($request->body));
        if (!preg_replace('/\s+/u', '', $body_text)) {
            $status = 400;
            $message = trans('message.post.body_regex');
            return $this->resProvider->apiJsonResponse($status, $message, null, null);
        }

        try {
            $update = ["body" => $request->body];
            $post = Reply::find($id);
            if (!$post) {
                $status = 400;
                $message = trans('message.post.post_not_exist');
                return $this->resProvider->apiJsonResponse($status, $message, null, null);
            }
            unset($post->thread_id);
            $post->update($update);
            $status = 200;
            $nickName = '';
            $nicknameModel = Nickname::getNickName($post->user_id);
            if (!empty($nicknameModel)) {
                $nickName = $nicknameModel->nick_name;
            }
            $message = trans('message.post.update_success');
            // Return Url after creating post Successfully
            $return_url = config('global.APP_URL_FRONT_END') .'/forum/' . $request->topic_num . '-' . $request->topic_name . '/' . $request->camp_num.'-'.$request->camp_name . '/threads/' . $request->thread_id;
            CampForum::notifySupportersForumPost($request->topic_num, $request->camp_num, $return_url, $request->body, $request->thread_id, $request->nick_name, $request->topic_name, $id, $nickName, 'updatePost', config('global.notify.both'));

            $this->createOrUpdatePostActivityLog($post, $nickName, $return_url, $request, true);

            return $this->resProvider->apiJsonResponse($status, $message, $post, null);
        } catch (Throwable $e) {
            $status = 400;
            $message = trans('message.error.exception');
            return $this->resProvider->apiJsonResponse($status, $message, null, $e->getMessage());
        }
    }

    /**
     * @OA\Delete(
     *   path="/post/delete/{id}",
     *   tags={"Post"},
     *   summary="Delete a post",
     *   description="This API is used to delete a post (soft delete).",
     *   operationId="deletePost",
     *   security={{"loginAuthToken":{}}},
     *   @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="ID of the post to delete",
     *         @OA\Schema(type="integer")
     *   ),
     *   @OA\Response(
     *       response=200,
     *       description="Success",
     *       @OA\JsonContent(
     *           type="object",
     *           @OA\Property(property="status_code", type="integer"),
     *           @OA\Property(property="message", type="string"),
     *           @OA\Property(property="error", type="string", nullable=true),
     *           @OA\Property(property="data", type="null")
     *       )
     *   ),
     *   @OA\Response(
     *       response=400,
     *       description="Something went wrong",
     *       @OA\JsonContent(
     *           oneOf={@OA\Schema(ref="#/components/schemas/ExceptionRes")}
     *       )
     *   ),
     *   @OA\Response(
     *       response=403,
     *       description="Exception Throwable",
     *       @OA\JsonContent(
     *           oneOf={@OA\Schema(ref="#/components/schemas/ExceptionRes")}
     *       )
     *   )
     * )
    */

    public function deletePost($id)
    {

        try {
            $update = ["is_delete" => '1'];
            $post = Reply::find($id);
            if (!$post) {
                $status = 400;
                $message = trans('message.post.post_not_exist');
                return $this->resProvider->apiJsonResponse($status, $message, null, null);
            }
            unset($post->thread_id);
            $post->update($update);
            $status = 200;
            $message = trans('message.post.delete_success');

            return $this->resProvider->apiJsonResponse($status, $message, $post, null);
        } catch (Throwable $e) {
            $status = 400;
            $message = trans('message.error.exception');
            return $this->resProvider->apiJsonResponse($status, $message, null, $e->getMessage());
        }
    }
}