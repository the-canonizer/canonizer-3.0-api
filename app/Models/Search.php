<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Helpers\ElasticSearch;
use DB;
use App\Models\Topic;
use App\Models\Camp;
use App\Helpers\SupportAndScoreCount;
use App\Facades\Util;

class Search extends Model
{
    protected $table = 'elasticsearch_data';
    public $timestamps = false;

    protected $casts = [
        'id' => 'string',
        'type' => 'string',
        'type_value' => 'string',
        'topic_num' => 'integer',
        'camp_num' => 'integer',
        'go_live_time' => 'integer',
        'nick_name_id' => 'integer',
        'namespace' => 'string',
        'link' => 'string',
        'statement_num' => 'integer',
        'breadcrumb_data' => 'json',
        'support_count' => 'double',
        'is_live' => 'boolean',
        'is_archive' => 'boolean',
        'record_id' => 'integer'
    ];

    protected $fillable = ['id', 'type', 'type_value','topic_num','camp_num', 'go_live_time', 'nick_name_id', 'namespace', 'link','statement_num', 'breadcrum_data', 'support_count'];
    
    public static function getSearchData($search, $type, $size, $from, $isLive, $asof = 'default', $asofdate = '')
    {
        try {
            $elasticsearch = (new Elasticsearch())->elasticsearchClient;
            if ($elasticsearch) {
                ElasticSearch::ensureIndexExists($elasticsearch);
            }
            $size = intval($size) ? $size: 20 ;
            $from = $size * ((intval($from) ? : 1) - 1);
            $searchFields = ['type_value'];
            $indexName = 'canonizer_elastic_search';
            $rangeValue = '';
            if($asof === 'bydate'){
                $rangeValue = intval($asofdate);
            }
            $response = $elasticsearch->search([
                'index' => $indexName,
                'body' => [
                    'query' => [
                        'bool' => [
                            'must' => [
                                [
                                    'bool' => [
                                        'should' => [
                                            [
                                                'multi_match' => [
                                                    'query' => $search,
                                                    'fields' => $searchFields,
                                                ],
                                            ],
                                            [
                                                'multi_match' => [
                                                    'query' => $search,
                                                    'type' => 'phrase_prefix',
                                                    'fields' => $searchFields,
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                            'filter' => array_merge(
                                [
                                    [
                                        'term' => [
                                            'is_live' => $isLive,
                                        ],
                                    ],
                                    [
                                        'term' => [
                                            'is_archive' => false,
                                        ],
                                    ],
                                    [
                                        'terms' => [
                                            'type' => $type,
                                        ],
                                    ],
                                ],
                                $rangeValue ? [
                                    [
                                        'range' => [
                                            'go_live_time' => [
                                                'lte' => $rangeValue,
                                            ],
                                        ],
                                    ]
                                ] : []
                            ),
                        ],
                    ],
                    'size' => $size,
                    'from' => $from,
                    'aggs' => [
                        'type_counts' => [
                            'terms' => [
                                'field' => 'type.keyword'
                            ],
                        ],
                    ],
                ],
            ]);

            if (isset($response['hits']['hits']) && isset($response['hits']['total']['value'])) {
                $parsedResponse = $response['hits']['hits'];
                $totalResponse = $response['hits']['total']['value'];
                $typeCounts = [];
                if (isset($response['aggregations']['type_counts']['buckets'])) {
                    foreach ($response['aggregations']['type_counts']['buckets'] as $bucket) {
                        $typeCounts[$bucket['key']] = $bucket['doc_count'];
                    }
                }
                $data = [
                    'data' => collect($parsedResponse)->pluck('_source'),
                    'type' => $type,
                    'count' => $totalResponse,
                    'type_counts' => $typeCounts,
                ];
            } else {
                $data = [
                    'data' => [],
                    'type' => '',
                    'count' => 0,
                    'type_counts' => []
                ];
            }

            return $data;
        } catch (\Throwable $e) {
            \Log::error("ElasticSearch getSearchData error: " . $e->getMessage());
            return [
                'data' => [],
                'type' => '',
                'count' => 0,
                'type_counts' => []
            ];
        }

    }

    public static function processResults($data,$type)
    {
        $topic = [];
        foreach($data as $dt)
        {
            $temp['title'] = $dt->topic_name;
            $temp['topic_num'] = $dt->topic_num;
            $temp['camp_num'] = 1;
            $temp['camp_name'] = 'Agreement';
            $temp['link'] = Topic::topicLink($dt->topic_num, $dt->topic_name, 1, 'Agreement', true);
            array_push($topic, $temp);
        }
        return $topic;
    }
    /**
     * Return breadcrum data for elastic search 
     */
    public static function getCampBreadCrumbData($liveTopic, $topicNum, $campNum)
    {
        $filter['topicNum'] = $topicNum;
        $filter['campNum'] = $campNum;
        $livecamp = Camp::getLiveCamp($filter);
        if(!$livecamp){
            return [];
        }
        $breadcrumb = array_reverse(Camp::campNameWithAncestors($livecamp, $filter));
        $data = [];
        $tempdata = [];
        foreach($breadcrumb as $k => $bd)
        {
            $temp[$k+1] = [
                'camp_num' =>  $bd['camp_num'],
                'camp_link' => Camp::campLink($bd['topic_num'], $bd['camp_num'], $liveTopic->topic_name, $bd['camp_name'], true),
                'camp_name' => $bd['camp_name'],
                'topic_num' => $bd['topic_num'],
                'topic_name' => $liveTopic->topic_name,
                'go_live_time' => $liveTopic->go_live_time
                
            ];
            $tempdata[$k] = $temp;
        }

        $jsonArray = array_values($tempdata);
        // Encode the resulting JSON array
        $jsonString = json_encode($jsonArray, JSON_UNESCAPED_SLASHES);
        return $jsonString;
    }

    public static function advanceTopicFilterByNickname($nickIds, $query)
    {
        // Ids are cast and bound, never pasted into SQL text (Build 3 M1).
        $nickIds = array_map('intval', (array) $nickIds);
        $supporters = DB::table('support')
            ->select('topic_num')
            ->whereIn('nick_name_id', $nickIds)
            ->where('end', 0)
            ->where('camp_num', 1);

        $results = DB::table('topic as t')
            ->select('t.topic_num', 't.topic_name', 't.id')
            ->joinSub($supporters, 's', 't.topic_num', '=', 's.topic_num')
            ->join(DB::raw('(
                    SELECT topic_num,
                        MAX(go_live_time) AS live_time
                    FROM topic
                    WHERE objector_nick_id IS NULL
                    AND go_live_time <= UNIX_TIMESTAMP(NOW())
                    GROUP BY topic_num
                ) AS b'), function ($join) use ($query) {
                    $join->on('t.topic_num', '=', 'b.topic_num')
                        ->where('t.go_live_time', '=', DB::raw('b.live_time'))
                        ->where('t.topic_name', 'like', '%' . $query . '%');
                })
            ->get();
          
            $topic = self::processResults($results,'topic');
            $topic = array_values(array_unique($topic, SORT_REGULAR));

        return $topic;
    }

    public static function advanceCampFilterByNickname($nickIds, $query)
    {
        $nickIds = array_map('intval', (array) $nickIds);
        // Fetch distinct topic numbers first to reduce redundant queries
        $topicNums = Topic::whereIn("topic_num", function ($subquery) use ($nickIds) {
            $subquery->select("topic_num")
                ->from("support")
                ->whereIn("nick_name_id", $nickIds)
                ->where("end", 0)
                ->where("camp_num", "!=", 1);
        })->pluck("topic_num")->toArray();

        if (empty($topicNums)) {
            return [];
        }

        // Fetch camp records efficiently
        $results = DB::table("camp as a")
            ->select("a.camp_name", "a.topic_num", "a.camp_num", "a.go_live_time")
            ->join("support as s", function ($join) use ($nickIds) {
                $join->on("a.topic_num", "=", "s.topic_num")
                    ->on("a.camp_num", "=", "s.camp_num")
                    ->whereIn("s.nick_name_id", $nickIds)
                    ->where("s.end", 0)
                    ->where("s.camp_num", "!=", 1);
            })
            ->join(DB::raw("(SELECT topic_num, camp_num, MAX(go_live_time) AS live_time
                            FROM camp
                            WHERE objector_nick_id IS NULL
                            AND go_live_time <= UNIX_TIMESTAMP(NOW())
                            AND grace_period = 0
                            GROUP BY topic_num, camp_num) as b"), function ($join) {
                $join->on("a.topic_num", "=", "b.topic_num")
                    ->on("a.camp_num", "=", "b.camp_num");
            })
            ->where("a.is_archive", 0)
            ->where("a.go_live_time", DB::raw("b.live_time"))
            ->where("a.camp_name", "like", "%{$query}%")
            ->get();

        // Prepare response array
        $camps = [];

        // Get all live topics before looping
        $liveTopics = Topic::whereIn("topic_num", $topicNums)->get()->keyBy("topic_num");

        foreach ($results as $result) {
            $topicNum = $result->topic_num;
            $campNum = $result->camp_num;
            $liveTopic = $liveTopics[$topicNum] ?? null;
            if ($liveTopic) {
                $breadcrumb = self::getCampBreadCrumbData($liveTopic, $topicNum, $campNum);
                $camps[] = [
                    "camp_num" => $campNum,
                    "topic_num" => $topicNum,
                    "title" => $result->camp_name,
                    "link" => Camp::campLink($topicNum, $campNum, $liveTopic->topic_name, $result->camp_name, true),
                    "breadcrumb_data" => $breadcrumb,
                ];
            }
        }
        $camps = array_values(array_unique($camps, SORT_REGULAR));
        return $camps;
    }

    public static function advanceSearchFilter($type, $asof, $asofdate, $search, $pageNumber, $pageSize)
    {
        $isLive = ($asof === 'bydate');
        $result = self::getSearchData($search, [$type], $pageSize, $pageNumber, $isLive, $asof, $asofdate);
        return [
            'data'  => $result['data'] ?? [],  
            'total' => $result['count'] ?? 0,  
        ];
    }

    public static function createOrUpdate($id, $type, $typeValue, $topicNum = 0, $campNum = 0, $link, $goLiveTime = 0, $namespace = null, $breadcrumb = '', $statementNum = '', $nickNameId = '', $supportCount = '')
    {       
        if($type == 'nickname'){
            $queryArray = ['type' => 'nickname','nick_name_id' => $nickNameId];  
        }else if($type == 'statement'){
            $queryArray = ['type' => 'statement','statement_num'=>$statementNum];   
        }else{
            $queryArray = ['type' => $type,'topic_num' => $topicNum, 'camp_num' => $campNum];   
        }
        $modelEvent = 'create';
        $search = Search::updateOrCreate($queryArray);
        if(!empty($search)){
            $modelEvent = 'update';
        }
        $search->id = $id;
        $search->type = $type;
        $search->type_value = $typeValue;
        $search->topic_num = $topicNum;
        $search->camp_num = $campNum;
        $search->statement_num = $statementNum;
        $search->nick_name_id = $nickNameId;
        $search->go_live_time = $goLiveTime;
        $search->namespace = $namespace;
        $search->link = $link;
        $search->breadcrumb_data = $breadcrumb;
        $search->support_count = $supportCount;
        if($modelEvent == 'update'){
            $data = [
                'id' => $id,
                'type' => $type,
                'type_value' => $typeValue,
                'topic_num' => $topicNum,
                'camp_num' => $campNum,
                'statement_num' => $statementNum,
                'go_live_time' => $goLiveTime,
                'namespace' => $namespace,
                'link' => $link,
                'breadcrumb_data' => json_encode($breadcrumb),
                'nick_name_id' => $nickNameId,
                'support_count' => $supportCount
            ];
            Search::where($queryArray)
                    ->update($data);
            return;
        }
        $search->save();
        return;
    }

    public static function deleteRecordIfExist($id)
    {
        Search::where(['id'=>$id])->delete();
        return;
    }
}
