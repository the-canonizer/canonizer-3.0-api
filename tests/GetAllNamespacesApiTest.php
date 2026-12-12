<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Models\User;
class GetAllNamespacesApiTest extends TestCase
{
    use DatabaseTransactions;

    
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
