<?php

namespace Tests;

use Tests\Concerns\CleansMongoTestData;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class TimelineGetApiTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    /**
     * Check Api with empty form data
     * validation
     */
    public function testTimelineGetApiWithEmptyFormData()
    {
        // Build 6 M1: timeline/get validates via TimelineFindRequest (ApiFormRequest), so 400 + ErrorResource, was 422.
        $response = $this->json('POST', '/api/v1/timeline/get', []);
        $response->assertStatus(400)->assertJsonPath('status_code', 400);
    }

    /**
     * Check Api with correct values
     */
    public function testGetApiWithCorrectValues()
    {
        $response = $this->json('POST', '/api/v1/timeline/get', [
            'topic_num' => 238, 
            'asofdate' => time(), 
            'algorithm' => 'blind_popularity',
            'tracing' => 1
        ]);
        if ($response->status() === 500) {
            fwrite(STDERR, json_encode($response->json(), JSON_PRETTY_PRINT));
        }
        $response->assertStatus(200);
    }

    public function testWithCorrectValuesForValidResponseStructure()
    {
        // Seed our own topic + agreement camp: the testing DB has no fixed topic 238.
        $submitTime = time() - 60;
        $nickname = \App\Models\Nickname::factory()->create();
        $topic = \App\Models\Topic::factory()->create([
            'submitter_nick_id' => $nickname->id,
            'submit_time' => $submitTime,
            'go_live_time' => $submitTime,
        ]);
        \App\Models\Camp::factory()->create([
            'topic_num' => $topic->topic_num,
            'camp_num' => 1,
            'parent_camp_num' => null,
            'camp_name' => 'Agreement',
            'submitter_nick_id' => $nickname->id,
            'title' => $topic->topic_name,
            'submit_time' => $submitTime,
            'go_live_time' => $submitTime,
        ]);

        $response = $this->json('POST', '/api/v1/timeline/get', [
            'topic_num' => $topic->topic_num, 
            'asofdate' => time(), 
            'algorithm' => 'blind_popularity'
        ]);
        $response->assertJsonStructure([
            "status_code",
            "message",
            "error",
            "data" => [
                "topic_name",
                "timeline" => [
                    "*" => [
                        "as_of_date",
                        "event"
                    ]
                ]
            ]
        ]);
    }
}
