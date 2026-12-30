<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        $config = $app->make('config');

        if (! $app->environment('testing')) {
            throw new RuntimeException(
                'Pengujian dihentikan: environment harus testing.'
            );
        }

        if ($config->get('database.default') !== 'sqlite') {
            throw new RuntimeException(
                'Pengujian dihentikan: database driver harus SQLite.'
            );
        }

        if ($config->get('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException(
                'Pengujian dihentikan: database harus SQLite in-memory.'
            );
        }

        if (filled($config->get('database.connections.sqlite.url'))) {
            throw new RuntimeException(
                'Pengujian dihentikan: database URL tidak diperbolehkan.'
            );
        }

        return $app;
    }
}
