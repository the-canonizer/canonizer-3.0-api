<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\User;

class NickNameApiTest extends TestCase
{
    use DatabaseTransactions;
    
    public function testValidateAddNickNameFields()
    {
        print sprintf("Add nick name Validation  %d %s", 401,PHP_EOL);

        $rules = [
            'nick_name' => 'required|unique:nick_name|max:50',
            'visibility_status' => 'required',
        ];
        
        $data = [
            "nick_name" => "nick_name",
            "visibility_status" => "1",
        ];
        
        $v = $this->app['validator']->make($data, $rules);
        $this->assertTrue($v->passes());
    }

    public function testValidateUpdateNickNameFields()
    {
        print sprintf("Upodate nick name visibility Validation  %d %s", 401,PHP_EOL);

        $rules = [
            'nick_name' => 'required|integer',
            'visibility_status' => 'required',
        ];
        
        $data = [
            "nick_name" => "1",
            "visibility_status" => "1",
        ];
        
        $v = $this->app['validator']->make($data, $rules);
        $this->assertTrue($v->passes());
    }
   
    /**
     * Guest user can not access add nick name api
     */
    public function testGuesUserCanoNotAddNickName()
    {
        print sprintf("Access denied for guest user %d %s", 401,PHP_EOL);
        $parameter = [
            'nick_name' => "test",
            'visibility_status' => 1
        ];
        $response = $this->post('/api/v3/add-nick-name', $parameter);
        $response->assertStatus(401);       
    }

    public function testAddNickNameWithInvalidData(){
        print sprintf(" \n Add Nickname %d %s", 400,PHP_EOL);
        $user = User::factory()->create(['status' => 1]);

        $parameter = [
            'nick_name' => "",
            "visibility_status" => ""
        ];

        $response = $this->actingAs($user)
        ->post('/api/v3/add-nick-name', $parameter);

        $response->assertStatus(422);
    }

    public function testAddNickNameWithValidData(){
        print sprintf(" \n Add Nickname with valid data %d %s", 200,PHP_EOL);
        $user = User::factory()->create(['status' => 1]);

        $parameter = [
            'nick_name' => "test-" . rand(1,1000000),
            "visibility_status" => "1",
            "default" => 0
        ];

        $response = $this->actingAs($user)
        ->post('/api/v3/add-nick-name', $parameter);

        $response->assertStatus(200);
    }

    public function testGuestUserCanNotGetAllNickNames(){
        print sprintf("\n Gues user can not get list of nicknames ",401, PHP_EOL);
        $response = $this->get('/api/v3/get-nick-name-list', []);
        $response->assertStatus(401); 
    }

    public function testGetAllNickNamesWithAuthorizedUser(){
        print sprintf(" \n Get all nicknames %d %s", 200,PHP_EOL);
        $user = User::factory()->create(['status' => 1]);

        $response = $this->actingAs($user)
        ->get('/api/v3/get-nick-name-list', []);

        $response->assertStatus(200);
    }


    public function testUpdateNickNameWithInvalidData(){
        print sprintf(" \n Update Nickname Visibility with invalid data %d %s", 400,PHP_EOL);
        $user = User::factory()->create(['status' => 1]);
        $nickname = \App\Models\Nickname::factory()->create(['user_id' => $user->id]);

        $parameter = [
            "visibility_status" => ""
        ];

        $response = $this->actingAs($user)
        ->post('/api/v3/update-nick-name/' . $nickname->id, $parameter);

        $response->assertStatus(422);
    }

    public function testUpdateNickNameWithValidData(){
        print sprintf(" \n Update Nickname visibilty with valid data %d %s", 200,PHP_EOL);
        $user = User::factory()->create(['status' => 1]);
        $nickname = \App\Models\Nickname::factory()->create(['user_id' => $user->id]);
        $parameter = [
            "visibility_status" => "1"
        ];

        $response = $this->actingAs($user)
        ->post('/api/v3/update-nick-name/' . $nickname->id, $parameter);

        $this->assertNotSame(500, $response->status());
        $response->assertStatus(200);
    }

    public function testUpdateNickNameTypeHintsExactRequestClass(){
        $param = (new \ReflectionMethod(\App\Http\Controllers\NicknameController::class, 'updateNickName'))->getParameters()[1];
        $this->assertSame(\App\Http\Requests\UpdateNicknameRequest::class, $param->getType()->getName());
    }
}
