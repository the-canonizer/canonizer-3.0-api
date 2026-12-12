<?php

namespace Tests;

use App\Models\Camp;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class EditCampRecordApiTest extends TestCase
{
    use DatabaseTransactions;

  /**
     * Check Api without auth
     * validation
     */
    public function testEditCampApiWithoutUserAuth()
    {
        print sprintf("Test without auth");
       
        $response = $this->post('/api/v3/edit-camp');
        //   dd($response);
        $response->assertStatus(401);
    }

    /**
     * Check Api with invalid data
     * validation
     */
    public function testEditCampApiWithInvalidData()
    {
        print sprintf("Test with invalid values");
        $user = User::factory()->make();
        $response = $this->actingAs($user)->post('/api/v3/edit-camp');
        $response->assertStatus(400);
    }

    /**
     * Check Api response structure
     */
    public function testEditCampApiResponse()
    {
        print sprintf("\n Test edit Camp API Response ", 200, PHP_EOL);
        $user = User::factory()->make();
        $response = $this->actingAs($user)->post('/api/v3/edit-camp');
        // $response->assertStatus(200);
        $response->assertJsonStructure([
            'status_code',
            'message',
            'error',
            'data' => []
        ]);
    }

        /**
     * Check Api response structure is valid 
     */
    public function testEditCampApiResponseIsValid()
    {
        $user = User::factory()->create();
        $t = time() - 10000;
        $topicNum = random_int(900000, 999999);
        $live = ['topic_num' => $topicNum, 'go_live_time' => $t, 'submit_time' => $t, 'grace_period' => 0, 'objector_nick_id' => null];
        Topic::factory()->create($live + ['topic_name' => 'EditCamp ' . $topicNum]);
        Camp::factory()->create($live + ['camp_num' => 1, 'camp_name' => 'Agreement', 'parent_camp_num' => 0, 'is_archive' => 0, 'direct_archive' => 0]);
        $camp = Camp::factory()->create($live + ['camp_num' => 2, 'camp_name' => 'Child', 'parent_camp_num' => 1, 'is_archive' => 0, 'direct_archive' => 0]);
        $editCampData = [
            "record_id" => $camp->id,
            "event_type" => "edit"
        ];
        $response = $this->actingAs($user)->post('/api/v3/edit-camp', $editCampData);
        $response->assertStatus(200)->assertJsonStructure([
            'status_code',
            'message',
            'error',
            'data' => [
                "camp",
                "nick_name",
                "eligible_camp_leaders",
                "topic",
                "parent_camp"
            ]
        ]);
    }
}
