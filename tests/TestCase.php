<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    /**
     * Las tablas pivote usan gen_random_uuid() de PostgreSQL como default;
     * en SQLite se registra una función equivalente.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('gen_random_uuid', fn (): string => (string) Str::uuid(), 0);
        }

        return $app;
    }
}
