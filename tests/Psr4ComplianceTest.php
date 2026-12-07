<?php

namespace Tests;

/**
 * Milestone 16: classes that composer skipped for psr-4 violations now autoload.
 * The warnings themselves are checked with `composer dump-autoload` (not run inside phpunit).
 */
class Psr4ComplianceTest extends TestCase
{
    public function test_moved_classes_autoload(): void
    {
        $this->assertTrue(class_exists(\App\Notifications\UserRestrictedNotification::class));
        $this->assertTrue(class_exists(\App\Http\Requests\UpdateNicknameRequest::class));
        $this->assertTrue(class_exists(\Tests\MetaTagsTest::class));
    }
}
