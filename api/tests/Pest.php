<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 * Feature tests boot Laravel and run against the paydesk_test Postgres
 * database (phpunit.xml), rebuilt by RefreshDatabase. Unit tests stay plain.
 *
 * Run: docker compose exec app php artisan test
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
