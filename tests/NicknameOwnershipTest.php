<?php

namespace Tests;

use App\Models\Nickname;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * Build 3 M2: a user may only change the visibility of their own nicknames.
 */
class NicknameOwnershipTest extends TestCase
{
    use DatabaseTransactions;

    public function test_user_cannot_change_visibility_of_another_users_nickname(): void
    {
        $a = User::factory()->create(['status' => 1]);
        $b = User::factory()->create(['status' => 1]);
        $nick = Nickname::factory()->create(['user_id' => $b->id, 'private' => 0]);

        $response = $this->actingAs($a)->post('/api/v3/update-nick-name/' . $nick->id, ['visibility_status' => '1']);

        $this->assertSame(403, $response->json('status_code'));
        $this->assertSame(0, (int) Nickname::find($nick->id)->private);
    }

    public function test_owner_can_update_own_nickname_unchanged(): void
    {
        $user = User::factory()->create(['status' => 1]);
        $nick = Nickname::factory()->create(['user_id' => $user->id, 'private' => 0]);

        $response = $this->actingAs($user)->post('/api/v3/update-nick-name/' . $nick->id, ['visibility_status' => '1']);

        $response->assertStatus(200);
        $this->assertSame(200, $response->json('status_code'));
        $this->assertSame(trans('message.success.nick_name_update'), $response->json('message'));
        $this->assertSame($nick->id, $response->json('data.id'));
        $this->assertSame(1, (int) Nickname::find($nick->id)->private);
    }
}
