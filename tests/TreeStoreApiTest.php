<?php

namespace Tests;

use Tests\Concerns\CleansMongoTestData;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class TreeStoreApiTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    /**
     * Check Api with empty form data
     * validation
     */
    public function testStoreApiWithEmptyFormData()
    {
        $user = \App\Models\User::factory()->create();
        $response = $this->withServiceToken()->json('POST', '/api/v1/tree/store', []);
        $response->assertStatus(422);
    }

    /**
     * Check Api with empty values
     */
    public function testStoreApiWithEmptyValues()
    {
        $user = \App\Models\User::factory()->create();
        $response = $this->withServiceToken()->json('POST', '/api/v1/tree/store', [
            'topic_num' => '',
            'asofdate' => '',
            'algorithm' => '',
            'update_all' => ''
        ]);
        $response->assertStatus(422);
    }

    /**
     * Check Api with correct values
     */
    public function testStoreApiWithCorrectValues()
    {
        $user = \App\Models\User::factory()->create();
        $topic = \App\Models\Topic::factory()->create();
        
        $response = $this->withServiceToken()->json('POST', '/api/v1/tree/store', [
            'topic_num' => $topic->topic_num,
            'asofdate' => time(),
            'algorithm' => 'blind_popularity',
            'update_all' => 0
        ]);
        $response->assertStatus(200);
    }

    // Build 2 M2: tree/store takes only the service token, not a user token.
    private function withServiceToken(): static
    {
        config(['services.canonizer.api_token' => 'secret-token']);
        return $this->withHeaders(['X-Api-Token' => 'secret-token']);
    }
}
