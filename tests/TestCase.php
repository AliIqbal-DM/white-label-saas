<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        $this->refuseUnsafeDatabase($app);

        return $app;
    }

    /**
     * The default suite is in-memory sqlite. MySQL tenancy tests override this.
     */
    protected function expectedDatabase(): string
    {
        return ':memory:';
    }

    protected function refuseUnsafeDatabase($app): void
    {
        $default = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$default}.database");

        if ($database !== $this->expectedDatabase()) {
            throw new RuntimeException("Refusing to run tests against [{$database}].");
        }
    }
}
