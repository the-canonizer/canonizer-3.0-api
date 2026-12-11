<?php

namespace Tests;

use App\Events\IncreaseTopicViewCountEvent;
use App\Listeners\IncreaseTopicViewCountListener;
use App\Models\TopicView;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/** Build 2, milestone 1 (audit D15): topic view-count listener. */
class TopicViewCountListenerTest extends TestCase
{
    use DatabaseTransactions;

    private const M = 1024, T = 2, P = 1;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('HASH_MEMORY_COST=' . self::M);
        putenv('HASH_ITERATION=' . self::T);
        putenv('HASH_PARALLELISM_FACTOR=' . self::P);
    }

    protected function tearDown(): void
    {
        putenv('HASH_MEMORY_COST');
        putenv('HASH_ITERATION');
        putenv('HASH_PARALLELISM_FACTOR');
        putenv('CAMP_VIEWS_QUEUE');
        parent::tearDown();
    }

    /** Token as the frontend sends it: the argon2id hash of asOfTime without its "$argon2id$v=19$m=..,t=..,p=.." prefix. */
    private function viewToken(int $asOfTime): string
    {
        $hash = password_hash((string) $asOfTime, PASSWORD_ARGON2ID, ['memory_cost' => self::M, 'time_cost' => self::T, 'threads' => self::P]);
        $prefix = '$argon2id$v=19$m=' . self::M . ',t=' . self::T . ',p=' . self::P;
        $this->assertStringStartsWith($prefix, $hash);
        return substr($hash, strlen($prefix));
    }

    public function test_listener_registered_once(): void
    {
        $listeners = Event::getRawListeners()[IncreaseTopicViewCountEvent::class] ?? [];
        $this->assertCount(1, $listeners);
    }

    public function test_listener_queued_on_camp_views_queue(): void
    {
        putenv('CAMP_VIEWS_QUEUE=camp-views-count');
        Queue::fake();

        event(new IncreaseTopicViewCountEvent(999999921, 1, time(), 'x'));

        Queue::assertPushed(CallQueuedListener::class, 1);
        Queue::assertPushedOn('camp-views-count', CallQueuedListener::class,
            fn ($job) => $job->class === IncreaseTopicViewCountListener::class);
    }

    public function test_valid_view_token_increments_once_per_view(): void
    {
        $topic = random_int(900000000, 999999999);
        $asOf = time();
        $event = new IncreaseTopicViewCountEvent($topic, 1, $asOf, $this->viewToken($asOf));
        $listener = new IncreaseTopicViewCountListener();

        $listener->handle($event);
        $this->assertSame(1, (int) TopicView::where('topic_num', $topic)->sum('views'));

        $listener->handle($event);
        $this->assertSame(1, TopicView::where('topic_num', $topic)->count());
        $this->assertSame(2, (int) TopicView::where('topic_num', $topic)->sum('views'));
    }

    public function test_invalid_view_token_does_not_increment(): void
    {
        $topic = random_int(900000000, 999999999);
        $asOf = time();
        $event = new IncreaseTopicViewCountEvent($topic, 1, $asOf, $this->viewToken($asOf + 1));

        (new IncreaseTopicViewCountListener())->handle($event);

        $this->assertSame(0, TopicView::where('topic_num', $topic)->count());
    }
}
