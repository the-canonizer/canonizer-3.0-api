<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Models\Camp;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Milestone 14 guard: the login, tree/get and topic/getAll response shapes
 * (keys and value types, never values) must not change across the Laravel
 * upgrade. Fixtures were written on Laravel 11 with UPDATE_UPGRADE_SNAPSHOTS=1.
 */
class UpgradeContractSnapshotTest extends TestCase
{
    use DatabaseTransactions;

    public function test_login_response_shape_matches_snapshot()
    {
        $user = User::factory()->create([
            'email' => trans('testSample.user_ids.normal_user.user_3.email'),
            'password' => bcrypt(trans('testSample.user_ids.normal_user.user_3.password')),
            'status' => 1,
        ]);
        $secret = \Illuminate\Support\Str::random(40);
        DB::table('oauth_clients')->updateOrInsert(
            ['id' => trans('testSample.user_ids.normal_user.user_3.client_id')],
            [
                'name' => 'Test Password Client',
                'secret' => \Illuminate\Support\Facades\Hash::make($secret),
                'provider' => 'users',
                'redirect' => 'http://localhost',
                'personal_access_client' => 0,
                'password_client' => 1,
                'revoked' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        $token = $user->createToken('TestToken')->accessToken;
        $response = $this->actingAs($user)->post('/api/v3/user/login?from_test_case=1', [
            'client_id' => trans('testSample.user_ids.normal_user.user_3.client_id'),
            'client_secret' => $secret,
            'username' => trans('testSample.user_ids.normal_user.user_3.email'),
            'password' => trans('testSample.user_ids.normal_user.user_3.password'),
        ], ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $token]);

        $response->assertStatus(200);
        $this->assertShapeMatches('login', $response->json());
    }

    public function test_tree_get_response_shape_matches_snapshot()
    {
        $topic = Topic::factory()->create();
        Camp::factory()->create([
            'topic_num' => $topic->topic_num,
            'camp_num' => 1,
            'camp_name' => 'Agreement',
            'parent_camp_num' => 0,
        ]);
        $response = $this->json('POST', '/api/v1/tree/get', [
            'topic_num' => $topic->topic_num,
            'asofdate' => time(),
            'algorithm' => 'blind_popularity',
            'update_all' => 0,
        ]);

        $response->assertStatus(200);
        $this->assertShapeMatches('tree_get', $response->json());
    }

    public function test_topic_get_all_response_shape_matches_snapshot()
    {
        $response = $this->json('POST', '/api/v1/topic/getAll', [
            'asof' => 'default',
            'page_number' => 1,
            'page_size' => 20,
            'algorithm' => 'blind_popularity',
            'namespace_id' => 1,
            'asofdate' => time(),
            'user_email' => '',
            'page' => 'browse',
        ]);

        $response->assertStatus(200);
        $this->assertShapeMatches('topic_get_all', $response->json());
    }

    private function assertShapeMatches(string $name, $json): void
    {
        $path = __DIR__ . '/fixtures/upgrade/' . $name . '.json';
        $shape = self::shapeOf($json);

        if (getenv('UPDATE_UPGRADE_SNAPSHOTS') === '1') {
            file_put_contents($path, json_encode($shape, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }

        $this->assertFileExists($path, "Snapshot $name missing; run with UPDATE_UPGRADE_SNAPSHOTS=1 on the pre-upgrade code.");
        $expected = json_decode(file_get_contents($path), true);
        $this->assertSame([], self::diff($expected, $shape), "Response shape of $name differs from snapshot");
    }

    /** Keys and value types only. A list is described by its first element. */
    private static function shapeOf($value)
    {
        if (!is_array($value)) {
            return get_debug_type($value);
        }
        if ($value === []) {
            return 'array:empty';
        }
        if (array_is_list($value)) {
            return ['__list__' => self::shapeOf($value[0])];
        }
        $out = [];
        foreach ($value as $k => $v) {
            $out[(string) $k] = self::shapeOf($v);
        }
        ksort($out);
        return $out;
    }

    /**
     * Differences as "path: expected X, got Y". Null, an empty array and
     * int/float are treated as compatible with any type: they depend on data, not on the framework.
     */
    private static function diff($expected, $actual, string $path = '$'): array
    {
        $loose = ['null', 'array:empty'];
        if (in_array($expected, $loose, true) || in_array($actual, $loose, true)) {
            return [];
        }
        $numeric = ['int', 'float'];
        if (in_array($expected, $numeric, true) && in_array($actual, $numeric, true)) {
            return [];
        }
        if (!is_array($expected) || !is_array($actual)) {
            return $expected === $actual ? [] : ["$path: expected " . json_encode($expected) . ', got ' . json_encode($actual)];
        }
        $out = [];
        foreach (array_unique(array_merge(array_keys($expected), array_keys($actual))) as $k) {
            if (!array_key_exists($k, $actual)) {
                $out[] = "$path.$k: missing";
            } elseif (!array_key_exists($k, $expected)) {
                $out[] = "$path.$k: unexpected";
            } else {
                $out = array_merge($out, self::diff($expected[$k], $actual[$k], "$path.$k"));
            }
        }
        return $out;
    }
}
