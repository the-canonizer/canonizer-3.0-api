<?php

namespace Tests;

use App\Helpers\Helpers;
use App\Models\Camp;
use App\Models\Topic;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * A camp whose parent chain loops (camp 1 -> parent 1, or 2 -> 3 -> 2) must not
 * recurse forever: it used to exhaust memory (StoreStatementApiTest objection test).
 */
class HelpersParentCampCycleTest extends TestCase
{
    use DatabaseTransactions;

    private function makeCamp(int $topicNum, int $campNum, ?int $parent, string $name): Camp
    {
        return Camp::factory()->create([
            'topic_num' => $topicNum,
            'camp_num' => $campNum,
            'parent_camp_num' => $parent,
            'camp_name' => $name,
            'go_live_time' => time() - 100,
            'submit_time' => time() - 100,
            'grace_period' => 0,
            'objector_nick_id' => null,
        ]);
    }

    public function testRenderParentCampLinksStopsOnSelfParent(): void
    {
        $topic = Topic::factory()->create();
        $this->makeCamp($topic->topic_num, 1, 1, 'Agreement');

        $html = Helpers::renderParentCampLinks($topic->topic_num, 1, 'Cycle topic', true, 'statement');

        $this->assertStringContainsString('Cycle topic', $html);
    }

    public function testRenderParentCampLinksStopsOnLongerCycle(): void
    {
        $topic = Topic::factory()->create();
        $this->makeCamp($topic->topic_num, 1, null, 'Agreement');
        $this->makeCamp($topic->topic_num, 2, 3, 'Two');
        $this->makeCamp($topic->topic_num, 3, 2, 'Three');

        $html = Helpers::renderParentCampLinks($topic->topic_num, 2, 'Cycle topic', true, 'camp');

        $this->assertStringContainsString('Two', $html);
        $this->assertStringContainsString('Three', $html);
    }

    public function testRenderParentCampLinksNormalChainUnchanged(): void
    {
        $topic = Topic::factory()->create();
        $this->makeCamp($topic->topic_num, 1, null, 'Agreement');
        $this->makeCamp($topic->topic_num, 2, 1, 'Child');

        $html = Helpers::renderParentCampLinks($topic->topic_num, 2, 'Normal topic', true, 'camp');

        $this->assertStringStartsWith("<b><a href='", $html);
        $this->assertStringContainsString('Normal topic', $html);
        $this->assertStringEndsWith('>Child</a></b>', $html);
    }

    public function testRenderParentsCampTreeStopsOnCycle(): void
    {
        $topic = Topic::factory()->create();
        $this->makeCamp($topic->topic_num, 1, 1, 'Agreement');
        $this->makeCamp($topic->topic_num, 2, 3, 'Two');
        $this->makeCamp($topic->topic_num, 3, 2, 'Three');

        $this->assertSame([1], Helpers::renderParentsCampTree($topic->topic_num, 1));
        $this->assertSame([2, 3], Helpers::renderParentsCampTree($topic->topic_num, 2));
    }
}
