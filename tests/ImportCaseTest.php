<?php

namespace Tests;

use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Build 2 milestone 2: every `use App\...;` under app/ must name a file whose path matches
 * exactly, case included. macOS ignores case in file_exists(), Linux does not, so compare
 * each path segment against scandir().
 */
class ImportCaseTest extends BaseTestCase
{
    private static function existsExactCase(string $base, array $segments): bool
    {
        $dir = $base;
        $last = count($segments) - 1;
        foreach ($segments as $i => $seg) {
            if (!is_dir($dir)) {
                return false;
            }
            $entries = scandir($dir);
            $name = $i === $last && in_array($seg . '.php', $entries, true) ? $seg . '.php' : $seg;
            if (!in_array($name, $entries, true)) {
                return false;
            }
            $dir .= '/' . $name;
        }
        return true;
    }

    public function test_every_app_import_matches_file_case(): void
    {
        $root = dirname(__DIR__);
        $bad = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/app'));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (file($file->getPathname()) as $n => $line) {
                if (!preg_match('/^use\s+App\\\\([A-Za-z0-9_\\\\]+)(\s+as\s+\w+)?\s*;/', $line, $m)) {
                    continue;
                }
                if (!self::existsExactCase($root . '/app', explode('\\', $m[1]))) {
                    $bad[] = substr($file->getPathname(), strlen($root) + 1) . ':' . ($n + 1) . ' App\\' . $m[1];
                }
            }
        }
        $this->assertSame([], $bad);
    }
}
