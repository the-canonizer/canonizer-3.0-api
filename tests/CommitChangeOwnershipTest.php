<?php

namespace Tests;

use Tests\Concerns\CleansMongoTestData;
use App\Models\Camp;
use App\Models\Nickname;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * Build 3 M2: only the submitter's nicknames may commit a pending camp or topic change.
 */
class CommitChangeOwnershipTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private array $pending;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pending = ['grace_period' => 1, 'submit_time' => time() - 10, 'go_live_time' => time() + 3600, 'objector_nick_id' => null];
    }

    private function submitter(): array
    {
        $user = User::factory()->create(['status' => 1]);
        return [$user, Nickname::factory()->create(['user_id' => $user->id])];
    }

    private function pendingCamp(int $nickId): Camp
    {
        $topic = Topic::factory()->create(['grace_period' => 0, 'go_live_time' => time() - 3600, 'objector_nick_id' => null]);
        $this->liveCamp($topic->topic_num, 1, null, $nickId);
        $this->liveCamp($topic->topic_num, 2, 1, $nickId);
        return Camp::factory()->create(array_merge($this->pending, [
            'topic_num' => $topic->topic_num, 'camp_num' => 2, 'parent_camp_num' => 1, 'submitter_nick_id' => $nickId,
            'camp_leader_nick_id' => null, 'is_archive' => 0,
        ]));
    }

    private function liveCamp(int $topicNum, int $campNum, ?int $parent, int $nickId): Camp
    {
        return Camp::factory()->create([
            'topic_num' => $topicNum, 'camp_num' => $campNum, 'parent_camp_num' => $parent, 'submitter_nick_id' => $nickId,
            'grace_period' => 0, 'go_live_time' => time() - 3600, 'submit_time' => time() - 7200,
            'objector_nick_id' => null, 'camp_leader_nick_id' => null, 'is_archive' => 0,
        ]);
    }

    private function assertUntouched($before, $after): void
    {
        $this->assertSame((int) $before->grace_period, (int) $after->grace_period);
        $this->assertSame((int) $before->submit_time, (int) $after->submit_time);
        $this->assertSame((int) $before->go_live_time, (int) $after->go_live_time);
    }

    public function test_other_user_cannot_commit_pending_camp_change(): void
    {
        [, $nickA] = $this->submitter();
        $camp = $this->pendingCamp($nickA->id);
        [$b] = $this->submitter();

        $response = $this->actingAs($b)->post('/api/v3/commit/change', ['id' => $camp->id, 'type' => 'camp', 'parent_camp_num' => 1, 'old_parent_camp_num' => 1]);

        $this->assertSame(403, $response->json('status_code'));
        $this->assertUntouched($camp, Camp::find($camp->id));
    }

    public function test_other_user_cannot_commit_pending_topic_change(): void
    {
        [, $nickA] = $this->submitter();
        $topic = $this->pendingTopic($nickA->id);
        [$b] = $this->submitter();

        $response = $this->actingAs($b)->post('/api/v3/commit/change', ['id' => $topic->id, 'type' => 'topic']);

        $this->assertSame(403, $response->json('status_code'));
        $this->assertUntouched($topic, Topic::find($topic->id));
    }

    private function pendingTopic(int $nickId): Topic
    {
        $live = Topic::factory()->create(['grace_period' => 0, 'go_live_time' => time() - 3600, 'objector_nick_id' => null]);
        $this->liveCamp($live->topic_num, 1, null, $nickId);
        return Topic::factory()->create(array_merge($this->pending, ['topic_num' => $live->topic_num, 'submitter_nick_id' => $nickId]));
    }

    // Owner path uses a topic: the camp single-supporter path has a separate,
    // pre-existing error (TopicController getCampByChangeId), recorded in the audit.
    public function test_submitter_can_commit_own_topic_change(): void
    {
        [$a, $nickA] = $this->submitter();
        $topic = $this->pendingTopic($nickA->id);

        $response = $this->actingAs($a)->post('/api/v3/commit/change', ['id' => $topic->id, 'type' => 'topic']);

        $this->assertSame(200, $response->json('status_code'), (string) $response->getContent());
        $this->assertSame(['archive_camp_support_nicknames', 'change_gone_live'], array_keys($response->json('data')));
        $this->assertSame(0, (int) Topic::find($topic->id)->grace_period);
    }

    public function test_in_process_service_commit_still_allowed(): void
    {
        [, $nickA] = $this->submitter();
        $topic = $this->pendingTopic($nickA->id);

        $res = app(\App\Services\ChangeLiveService::class)->commit(['id' => $topic->id, 'type' => 'topic']);

        $this->assertSame(200, $res['status_code'] ?? null, json_encode($res));
    }
}
