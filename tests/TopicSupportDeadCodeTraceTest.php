<?php

namespace Tests;

use PHPUnit\Framework\TestCase as BaseTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Build 6 M3: trace test for the `Algorithm::{$algorithm}` dispatch in
 * App\Models\TopicSupport::traverseChildTree / traverseTree. The audit marks
 * that row "Traced (dead code)": nothing outside the model's own recursion
 * calls these methods, and the TopicSupport facade is never imported, so no
 * request value reaches the dispatch. No fix was made, so "failing first" does
 * not apply. If a test here fails, someone added a caller: re-open the audit
 * row and allowlist `algorithm` before dispatch.
 * Limit: a plain source scan cannot see a method name built from strings
 * (e.g. 'traverse'.'Tree'); the Build 6 M3 search for call_user_func and
 * 'traverse string literals found none.
 */
class TopicSupportDeadCodeTraceTest extends BaseTestCase
{
    private function root(): string
    {
        return dirname(__DIR__);
    }

    /** @return array<string, string> relative path => contents */
    private function phpFiles(array $dirs): array
    {
        $files = [];
        foreach ($dirs as $dir) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/' . $dir));
            foreach ($it as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $rel = substr($file->getPathname(), strlen($this->root()) + 1);
                    $files[$rel] = file_get_contents($file->getPathname());
                }
            }
        }
        $this->assertNotEmpty($files);

        return $files;
    }

    public function test_traverse_methods_have_no_caller_outside_topic_support_model(): void
    {
        $ownTraverseChildTree = ['app/Helpers/SupportAndScoreCount.php', 'app/Services/Api/v1/CampService.php'];
        $hits = 0;

        foreach ($this->phpFiles(['app', 'routes']) as $path => $code) {
            foreach (explode("\n", $code) as $i => $line) {
                if (!preg_match('/traverse(Child)?Tree\s*\(/', $line)) {
                    continue;
                }
                $hits++;
                if ($path === 'app/Models/TopicSupport.php') {
                    continue;
                }
                $this->assertContains($path, $ownTraverseChildTree, "Unexpected traverse call at {$path}:" . ($i + 1));
                $this->assertMatchesRegularExpression(
                    '/(\$this->|function\s+)traverseChildTree\s*\(/',
                    $line,
                    "{$path}:" . ($i + 1) . ' must only use its own traverseChildTree'
                );
                $this->assertDoesNotMatchRegularExpression('/TopicSupport::|traverseTree/', $line, "{$path}:" . ($i + 1));
            }
        }

        $this->assertGreaterThan(0, $hits, 'scan found nothing; the search itself is broken');
    }

    public function test_topic_support_model_recursion_is_its_only_caller(): void
    {
        $code = file_get_contents($this->root() . '/app/Models/TopicSupport.php');
        preg_match_all('/(?<!function )traverse(Child)?Tree\s*\(/', $code, $calls);
        // Only the two self::traverseChildTree recursions remain; no internal traverseTree( call.
        $this->assertSame(['traverseChildTree(', 'traverseChildTree('], array_map(fn ($c) => preg_replace('/\s+/', '', $c), $calls[0]));
    }

    public function test_topic_support_facade_is_not_used(): void
    {
        foreach ($this->phpFiles(['app', 'routes', 'config']) as $path => $code) {
            if ($path === 'app/Facades/TopicSupport.php') {
                continue;
            }
            $this->assertStringNotContainsString('Facades\\TopicSupport', $code, "Facade used in {$path}");
            $this->assertDoesNotMatchRegularExpression('/(app|resolve)\(\s*[\'"]topicSupport[\'"]/', $code, "Container lookup in {$path}");
        }
    }
}
