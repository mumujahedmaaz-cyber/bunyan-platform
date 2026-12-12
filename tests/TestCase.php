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
        $driver = $connection->getDriverName();
        $database = $connection->getDatabaseName();

        $isSqliteMemory = $driver === 'sqlite' && $database === ':memory:';
        $isDisposableMysql = $driver === 'mysql'
            && $database === 'bunyan_audit_disposable_testing'
            && $connection->selectOne('SELECT DATABASE() AS name')->name === 'bunyan_audit_disposable_testing';

        if (! $isSqliteMemory && ! $isDisposableMysql) {
            throw new \RuntimeException('Refusing test setup outside SQLite :memory: or the dedicated disposable MySQL database.');
        }

        return $application;
    }
}
