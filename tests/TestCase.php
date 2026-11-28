<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        $database = $app['config']->get('database.connections.mysql.database');
        $prefix = $app['config']->get('tenancy.database.prefix');

        if ($database !== 'platform_testing') {
            throw new RuntimeException("Refusing to run tests against [{$database}].");
        }

        if ($prefix !== 'wl_test_') {
            throw new RuntimeException("Refusing to run tests with tenant prefix [{$prefix}].");
        }

        return $app;
    }
}
