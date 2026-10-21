<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $application = parent::createApplication();

        if (! $application->environment('testing') || $application->configurationIsCached()) {
            throw new \RuntimeException('Tests require an uncached testing environment.');
        }

        $connection = $application->make('db')->connection();
        if ($connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== 'bunyan_audit_disposable_testing'
            || $connection->selectOne('SELECT DATABASE() AS name')->name !== 'bunyan_audit_disposable_testing') {
            throw new \RuntimeException('Refusing test setup outside the dedicated disposable MySQL database.');
        }

        return $application;
    }
}
