<?php

namespace Tests\Tenancy;

use Illuminate\Support\Facades\File;

/**
 * Import tests write into storage/tenant{id}, which is also where a local
 * tenant of the same id keeps its files. Remove only what this test created.
 */
trait RemovesTenantImportFiles
{
    /** @var array<string, bool> */
    private array $storageRoots = [];

    /** @var list<string> */
    private array $importFiles = [];

    protected function trackTenantStorage(string $tenantId): void
    {
        if (array_key_exists($tenantId, $this->storageRoots)) {
            return;
        }

        $this->storageRoots[$tenantId] = is_dir($this->tenantStorageRoot($tenantId));
    }

    protected function rememberImportFile(string $absolute): void
    {
        $this->importFiles[] = $absolute;
    }

    protected function tearDown(): void
    {
        foreach ($this->importFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        foreach ($this->storageRoots as $tenantId => $existed) {
            if ($existed) {
                continue;
            }

            $root = $this->tenantStorageRoot($tenantId);

            if (is_dir($root)) {
                File::deleteDirectory($root);
            }
        }

        parent::tearDown();
    }

    private function tenantStorageRoot(string $tenantId): string
    {
        return base_path('storage/tenant'.$tenantId);
    }
}
