<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Models\User;

class ParseValueWithWikiparserAPITest extends TestCase
{
    use DatabaseTransactions;

    public function testParseValueWithWikiparserAPIWithEmptyFormData()
    {
        print sprintf("Test with empty form data");
        // $response = $this->call('POST', '/api/v3/parse-camp-statement', []);

        $user = User::factory()->create();
        $token = $user->createToken('TestToken')->accessToken;
        $header = [];
        $header['Accept'] = 'application/json';
        $header['Authorization'] = 'Bearer '.$token;
        $response = $this->actingAs($user)->post('/api/v3/parse-camp-statement',[],$header);
        $response->assertStatus(400);
    }
    
    /**
     * Check Api with empty values
     * validation
     */
    public function testParseValueWithWikiparserAPIWithEmptyValues()
    {
        $emptyData = [
            'value' => '',
        ];
        print sprintf("Test with empty values");
        $user = User::factory()->create();
        $token = $user->createToken('TestToken')->accessToken;
        $header = [];
        $header['Accept'] = 'application/json';
        $header['Authorization'] = 'Bearer '.$token;
        $response = $this->actingAs($user)->post('/api/v3/parse-camp-statement',$emptyData,$header);
        $response->assertStatus(200);
    }
    

    /**
     * Check Api response code with valid data
     */
    public function testParseValueWithWikiparserAPIStatus()
    {
        $data = [
            'value' => 'string to be parsed',
        ];
        print sprintf("\n Parse value ", 200, PHP_EOL);
        $user = User::factory()->create();
        $token = $user->createToken('TestToken')->accessToken;
        $header = [];
        $header['Accept'] = 'application/json';
        $header['Authorization'] = 'Bearer '.$token;
        $response = $this->actingAs($user)->post('/api/v3/parse-camp-statement',$data,$header);
        $response->assertStatus(200);
    }
    
    /**
     * Check Api response structure
     */
    public function testParseValueWithWikiparserAPIResponse()
    {
        $data = [
            'value' => '',
        ];
        print sprintf("\n  Parse value API Response ", 200, PHP_EOL);
        $user = User::factory()->create();
        $token = $user->createToken('TestToken')->accessToken;
        $header = [];
        $header['Accept'] = 'application/json';
        $header['Authorization'] = 'Bearer '.$token;
        $response = $this->actingAs($user)->post('/api/v3/parse-camp-statement',$data,$header);
        $response->assertStatus(200);
    }
}
