<?php

namespace Tests;

/**
 * Milestone 5: called_from_service on commit/agree needs the configured token; empty token rejects.
 */
class ServiceCallTokenTest extends TestCase
{
    private function postAs(string $uri, array $body, string $auth)
    {
        return $this->withHeaders(['Authorization' => $auth])->json('POST', $uri, $body);
    }

    public static function routes(): array
    {
        return [
            'commit' => ['/api/v3/canonizer/api/commit/change', ['id' => 1, 'type' => 'statement', 'called_from_service' => 1]],
            'agree' => ['/api/v3/canonizer/api/agree-to-change', ['record_id' => 1, 'topic_num' => 1, 'camp_num' => 1, 'change_for' => 'statement', 'pre_LiveId' => 0, 'called_from_service' => 1]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('routes')]
    public function test_empty_token_rejects_service_call(string $uri, array $body): void
    {
        config(['services.canonizer.api_token' => '']);
        $this->assertSame(401, $this->postAs($uri, $body, 'Bearer: ')->json('status_code'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('routes')]
    public function test_wrong_token_rejects(string $uri, array $body): void
    {
        config(['services.canonizer.api_token' => 'right']);
        $this->assertSame(401, $this->postAs($uri, $body, 'Bearer: wrong')->json('status_code'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('routes')]
    public function test_correct_token_passes_auth(string $uri, array $body): void
    {
        config(['services.canonizer.api_token' => 'right']);
        \Illuminate\Support\Facades\Mail::fake();
        \Illuminate\Support\Facades\Notification::fake();
        \Illuminate\Support\Facades\Queue::fake();
        $this->assertNotSame(401, $this->postAs($uri, $body, 'Bearer: right')->json('status_code'));
    }
}
