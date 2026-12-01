<?php

namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class NoWindowConfirmTest extends TestCase
{
    public function test_pages_do_not_call_confirm(): void
    {
        $root = resource_path('js');
        $hits = [];

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            if (! $file->isFile() || ! preg_match('/\.(js|jsx)$/', $file->getFilename())) {
                continue;
            }

            if ($file->getFilename() === 'ConfirmDialog.jsx') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            if (str_contains($contents, 'confirm(')) {
                $hits[] = str_replace($root.DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }

        $this->assertSame(
            [],
            $hits,
            'Found confirm( outside ConfirmDialog.',
        );
    }
}
