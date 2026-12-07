<?php

namespace Tests;

class FrameworkVersionTest extends TestCase
{
    public function test_framework_is_laravel_12()
    {
        $this->assertTrue(
            version_compare(app()->version(), '12.0.0', '>='),
            'Expected Laravel 12 or later, got ' . app()->version()
        );
    }
}
