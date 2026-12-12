<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Models\User;

class GetWhatNewContentApiTest extends TestCase
{
    use DatabaseTransactions;


    public function testGetWhatNewContentApi()
    {
        print sprintf("Call the GetWhatNewContent Api");
        $user = User::factory()->create();
        $token = $user->createToken('TestToken')->accessToken;
        $header = [];
        $header['Accept'] = 'application/json';
        $header['Authorization'] = 'Bearer '.$token;
        $response = $this->actingAs($user)->get('/api/v3/get-whats-new-content',$header);
        //  dd($response);
        $response->assertStatus(200);
    }
}
