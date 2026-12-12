<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Models\User;

class TopicTagTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * A basic test example.
     *
     * @return void
     */
    public function testExample() {
        $this->assertTrue(true);
    }

    /**
     * Check Api with empty form data
     * validation
     */
    public function testTopicTagListApiWithEmptyFormData() {
        $user = User::factory()->create();
        $token = $user->createToken('TestToken')->accessToken;
        $header = [];
        $header['Accept'] = 'application/json';
        $header['Authorization'] = 'Bearer '.$token;
        $response = $this->actingAs($user)->post('/api/v3/get-tags-list', [] ,$header);
        $response->assertStatus(200);
    }

    /**
     * Check Api with empty form values
     * validation
     */
    public function testGetTagListApiWithEmptyValues() {
        $emptyData = [
            "per_page" => "",
            "page" => "",
            "search_term" => "",
            "sort_by" => "",
        ];
        $user = User::factory()->create();
        $token = $user->createToken('TestToken')->accessToken;
        $header = [];
        $header['Accept'] = 'application/json';
        $header['Authorization'] = 'Bearer '.$token;
        $response = $this->actingAs($user)->post('/api/v3/get-tags-list', $emptyData ,$header);
        $response->assertStatus(400);
    }

        /**
     * Check Api with valid data
     * validation
     */
    public function testGetTagListApiWithValidData() {
        $validData = [
            "per_page" => "10",
            "page" => "1",
            "search_term" => "",
            "sort_by" => "asc",
        ];
        print sprintf("Test with valid values");
        $user = User::factory()->create();
        $token = $user->createToken('TestToken')->accessToken;
        $header = [];
        $header['Accept'] = 'application/json';
        $header['Authorization'] = 'Bearer '.$token;
        $response = $this->actingAs($user)->post('/api/v3/get-tags-list', $validData ,$header);
        $response->assertStatus(200);
    }
}
