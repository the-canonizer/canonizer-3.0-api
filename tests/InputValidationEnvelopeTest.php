<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Passport\Passport;

/**
 * Build 2 M3: endpoints that read input without a validator now return
 * 400 with the ErrorResource envelope {status_code, message, error, data}.
 */
class InputValidationEnvelopeTest extends TestCase
{
    use DatabaseTransactions;

    private function signIn(): void
    {
        Passport::actingAs(User::factory()->create(['status' => 1]));
    }

    private function assertEnvelope400($response): void
    {
        $response->assertStatus(400)
            ->assertJsonStructure(['status_code', 'message', 'error', 'data'])
            ->assertJsonPath('status_code', 400);
    }

    public function test_search_filter_without_type_returns_400(): void
    {
        $this->assertEnvelope400($this->postJson('/api/v3/search-filter', ['search' => 'x']));
    }

    public function test_search_with_non_integer_page_returns_400(): void
    {
        $this->assertEnvelope400($this->getJson('/api/v3/search?term=x&page=abc'));
    }

    public function test_notification_list_with_bad_per_page_returns_400(): void
    {
        $this->signIn();
        $this->assertEnvelope400($this->getJson('/api/v3/notification-list?per_page=abc'));
    }

    public function test_global_search_uploads_with_array_query_returns_400(): void
    {
        $this->signIn();
        $this->assertEnvelope400($this->getJson('/api/v3/global-search-uploaded-files?query[]=x'));
    }

    public function test_post_list_with_bad_per_page_returns_400(): void
    {
        $this->signIn();
        $this->assertEnvelope400($this->getJson('/api/v3/post/list/1?per_page=abc'));
    }

    public function test_camp_restrictions_with_bad_per_page_returns_400(): void
    {
        $this->signIn();
        $this->assertEnvelope400($this->getJson('/api/v3/camps/1/restrictions?per_page=abc'));
    }

    public function test_valid_input_still_returns_200(): void
    {
        $this->signIn();
        $this->getJson('/api/v3/notification-list?per_page=5')->assertStatus(200);
        $this->getJson('/api/v3/post/list/1?per_page=5')->assertStatus(200);
    }
}
