<?php

namespace Tests;

trait IsolatedDatabaseMigrations
{
    public function runDatabaseMigrations(): void
    {
        $this->artisan('migrate:fresh', [
            '--force' => true,
        ])->assertExitCode(0);
    }
}
