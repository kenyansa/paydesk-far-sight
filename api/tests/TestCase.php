<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Safety net: RefreshDatabase drops every table, so refuse to run unless
     * the connection points at a *_test database. This runs before any
     * migration, so a misconfigured environment can never wipe dev data.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $database = (string) $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');

        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Refusing to run tests against database \"{$database}\": expected a *_test database (see phpunit.xml).");
        }

        return $app;
    }
}
