<?php

namespace Tests;

use App\Jobs\CanonizerService;
use App\Jobs\TimelineJob;
use App\Models\ProcessedJob;

/**
 * Build 2 M4, audit D5: the jobs read both the new status_code envelope and the
 * legacy success/code shape when recording processed_jobs.
 */
class CanonizerServiceJobResultTest extends TestCase
{
    private const TOPIC = 999999404;

    protected function setUp(): void
    {
        parent::setUp();
        ProcessedJob::where('topic_num', self::TOPIC)->delete();
    }

    protected function tearDown(): void
    {
        ProcessedJob::where('topic_num', self::TOPIC)->delete();
        parent::tearDown();
    }

    private function record(object $job, $result): ProcessedJob
    {
        $m = new \ReflectionMethod($job, 'recordResult');
        $m->setAccessible(true);
        $m->invoke($job, '{}', $result);
        return ProcessedJob::where('topic_num', self::TOPIC)->latest('id')->firstOrFail();
    }

    private function treeJob(): CanonizerService
    {
        return new CanonizerService(['topic_num' => self::TOPIC, 'camp_num' => 1]);
    }

    public function test_status_code_error_marks_processed_job_failed(): void
    {
        $row = $this->record($this->treeJob(), ['status_code' => 401, 'message' => 'Unauthorized', 'data' => [], 'error' => 'x']);
        $this->assertSame('Failed', $row->status);
        $this->assertEquals(401, $row->code);
    }

    public function test_legacy_success_false_still_marks_failed(): void
    {
        $row = $this->record($this->treeJob(), ['success' => false, 'code' => 401]);
        $this->assertSame('Failed', $row->status);
        $this->assertEquals(401, $row->code);
    }

    public function test_tree_result_without_error_is_success(): void
    {
        $row = $this->record($this->treeJob(), ['topic_id' => self::TOPIC, 'tree_structure' => []]);
        $this->assertSame('Success', $row->status);
        $this->assertEquals(200, $row->code);
    }

    public function test_timeline_job_legacy_success_false_marks_failed(): void
    {
        $row = $this->record(new TimelineJob(['topic_num' => self::TOPIC]), ['success' => false, 'code' => 401]);
        $this->assertSame('Failed', $row->status);
        $this->assertEquals(401, $row->code);
    }

    public function test_timeline_job_status_code_error_marks_failed(): void
    {
        $row = $this->record(new TimelineJob(['topic_num' => self::TOPIC]), ['status_code' => 500, 'data' => []]);
        $this->assertSame('Failed', $row->status);
        $this->assertEquals(500, $row->code);
    }
}
