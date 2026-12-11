<?php

namespace Tests;

use App\Models\User;
class GetAllNamespacesApiTest extends TestCase
{
    
    public function testGetAllNamespacesApi()
    {
        print sprintf("Call the GetAllNamespaces Api");
        $user = User::factory()->create();
        $token = $user->createToken('TestToken')->accessToken;
        $header = [];
        $header['Accept'] = 'application/json';
        $header['Authorization'] = 'Bearer '.$token;
        $response = $this->actingAs($user)->get('/api/v3/get-all-namespaces',$header);
        //  dd($response);
        $response->assertStatus(200);
    }
}
