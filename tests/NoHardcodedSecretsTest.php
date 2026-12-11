<?php

namespace Tests;

/**
 * Milestone 16: no Passport-style 40-character secrets, AWS keys or private keys in app code.
 * tests/ is left out because tests create random secrets at runtime.
 */
class NoHardcodedSecretsTest extends TestCase
{
    public function test_no_hardcoded_secrets_in_source(): void
    {
        $patterns = [
            'passport secret' => '/[\'"][A-Za-z0-9]{40}[\'"]/',
            'aws key' => '/AKIA[0-9A-Z]{16}/',
            'private key' => '/BEGIN [A-Z ]*PRIVATE KEY/',
            'stripe live key' => '/sk_live_[A-Za-z0-9]+/',
        ];
        $hits = [];
        foreach (['app', 'config', 'routes', 'database', 'resources/lang'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), 'wiki_parser')) {
                    continue;
                }
                $src = file_get_contents($file->getPathname());
                foreach ($patterns as $name => $re) {
                    if (preg_match($re, $src)) {
                        $hits[] = "$name in " . substr($file->getPathname(), strlen(base_path()) + 1);
                    }
                }
            }
        }
        $this->assertSame([], $hits);
    }
}
