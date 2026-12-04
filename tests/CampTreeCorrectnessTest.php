<?php

namespace Tests;

use App\Models\Camp;
use App\Models\Nickname;
use App\Models\Support;
use App\Models\Topic;
use App\Models\TopicSupport;
use App\Models\User;
use App\Services\Api\v1\CampService;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * Milestone 3: support tree totals and as-of camp children.
 * Uses a fresh CampService per call: the facade caches its instance and sessionTempArray.
 */
class CampTreeCorrectnessTest extends TestCase
{
    use DatabaseTransactions;

    private int $topicNum;
    private int $t;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = time() - 10000;
        $this->topicNum = random_int(900000, 999999);
        Topic::factory()->create(['topic_num' => $this->topicNum, 'go_live_time' => $this->t - 1000, 'submit_time' => $this->t - 1000]);
        $this->camp(1, 'Agreement', 0, $this->t - 1000);
    }

    private function camp(int $num, string $name, int $parent, int $goLive, array $extra = []): Camp
    {
        return Camp::factory()->create(array_merge([
            'topic_num' => $this->topicNum,
            'camp_num' => $num,
            'camp_name' => $name,
            'parent_camp_num' => $parent,
            'go_live_time' => $goLive,
            'submit_time' => $goLive,
            'grace_period' => 0,
            'objector_nick_id' => null,
        ], $extra));
    }

    private function nick(): Nickname
    {
        $user = User::factory()->create(['status' => 1]);
        return Nickname::factory()->create(['user_id' => $user->id]);
    }

    private function support(int $nick, int $camp, int $delegate = 0): void
    {
        Support::factory()->create([
            'topic_num' => $this->topicNum,
            'camp_num' => $camp,
            'nick_name_id' => $nick,
            'delegate_nick_name_id' => $delegate,
            'start' => $this->t - 500,
        ]);
    }

    private function tree(?int $asOfTime = null, string $asOf = 'default'): array
    {
        return (new CampService())->prepareCampTree('blind_popularity', $this->topicNum, $asOfTime ?? time(), 1, '', null, $asOf);
    }

    private function assertNoChildrenKey(array $nodes): void
    {
        foreach ($nodes as $node) {
            $this->assertArrayNotHasKey('children', $node);
            $this->assertNoChildrenKey($node['delegates'] ?? []);
        }
    }

    public function test_support_tree_sums_delegate_scores(): void
    {
        $a = $this->nick();
        $b = $this->nick();
        $this->support($a->id, 1);
        $this->support($b->id, 1, $a->id);

        $supportTree = $this->tree()[1]['support_tree'];

        $this->assertNotEmpty($supportTree);
        $this->assertEquals($a->id, $supportTree[0]['nick_name_id']);
        $this->assertEquals(2, $supportTree[0]['score']);
        $this->assertEquals($b->id, $supportTree[0]['delegates'][0]['nick_name_id']);
        $this->assertEquals(1, $supportTree[0]['delegates'][0]['score']);
        $this->assertNoChildrenKey($supportTree);
    }

    public function test_support_tree_sorted_by_score_desc(): void
    {
        $c = $this->nick();
        $a = $this->nick();
        $b = $this->nick();
        $this->support($c->id, 1);
        $this->support($a->id, 1);
        $this->support($b->id, 1, $a->id);

        $supportTree = $this->tree()[1]['support_tree'];

        $this->assertTrue(array_is_list($supportTree));
        $this->assertEquals($a->id, $supportTree[0]['nick_name_id']);
        $this->assertEquals($c->id, $supportTree[1]['nick_name_id']);
    }

    public function test_sum_p_does_not_throw_on_support_nodes(): void
    {
        $nodes = [
            5 => ['score' => 1, 'delegates' => [['score' => 1, 'delegates' => []]]],
            6 => ['score' => 3, 'delegates' => []],
        ];
        $result = TopicSupport::sumTranversedArraySupportCountP($nodes);
        $this->assertEquals(2, $result[5]['score']);
        $this->assertArrayNotHasKey('children', $result[5]);
        $this->assertSame([6, 5], array_keys($result));
    }

    public function test_bydate_excludes_camps_created_later(): void
    {
        $this->camp(2, 'Later', 1, $this->t + 100);
        $this->camp(3, 'Earlier', 1, $this->t - 100);

        $children = $this->tree($this->t, 'bydate')[1]['children'];

        $this->assertArrayNotHasKey(2, $children);
        $this->assertArrayHasKey(3, $children);
    }

    public function test_bydate_keeps_camp_removed_since(): void
    {
        $this->camp(3, 'Other', 1, $this->t - 200);
        $this->camp(2, 'Moved', 1, $this->t - 100);
        $this->camp(2, 'Moved', 3, $this->t + 50);

        $children = $this->tree($this->t, 'bydate')[1]['children'];

        $this->assertArrayHasKey(2, $children);
        $this->assertArrayNotHasKey(2, $children[3]['children']);
    }

    public function test_review_uses_review_camps(): void
    {
        $this->camp(3, 'Other', 1, $this->t - 200);
        $this->camp(2, 'Live', 1, $this->t - 100);
        $this->camp(2, 'Pending', 3, time() + 86400);

        $children = $this->tree(time(), 'review')[1]['children'];

        $this->assertArrayNotHasKey(2, $children);
        $this->assertArrayHasKey(2, $children[3]['children']);
    }

    public function test_child_title_matches_asof_name(): void
    {
        $this->camp(2, 'Old', 1, $this->t - 100);
        $this->camp(2, 'New', 1, $this->t + 50);

        $children = $this->tree($this->t, 'bydate')[1]['children'];

        $this->assertSame('Old', $children[2]['title']);
    }

    public function test_timeline_uses_asof_structure(): void
    {
        $this->camp(2, 'Old', 1, $this->t - 100);
        $this->camp(2, 'New', 1, $this->t + 50);
        $this->camp(4, 'Later', 1, $this->t + 100);

        $timeline = (new CampService())->prepareCampTimeline('blind_popularity', $this->topicNum, $this->t, 1, '', null, 'bydate');
        $children = $timeline[1]['children'];

        $this->assertArrayNotHasKey(4, $children);
        $this->assertSame('Old', $children[2]['title']);
    }

    public function test_tree_get_shape_unchanged(): void
    {
        $this->camp(2, 'Child', 1, $this->t - 100);

        $tree = $this->tree();
        $expected = ['topic_id', 'level', 'camp_id', 'camp_name', 'title', 'review_title', 'link', 'review_link',
            'score', 'full_score', 'submitter_nick_id', 'created_date', 'is_disabled', 'is_one_level', 'is_archive',
            'direct_archive', 'support_tree', 'children'];
        foreach ($expected as $key) {
            $this->assertArrayHasKey($key, $tree[1]['children'][2], "missing child key $key");
            $this->assertArrayHasKey($key, $tree[1], "missing root key $key");
        }
    }
}
