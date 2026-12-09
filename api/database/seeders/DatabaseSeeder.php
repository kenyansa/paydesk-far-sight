<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Demo data for local development and the live demo.
 *
 * Accounts (all share SEED_DEFAULT_PASSWORD from api/.env):
 *   admin@paydesk.test     admin (or SEED_ADMIN_EMAIL)
 *   merchant@paydesk.test  active private merchant, payments in every state
 *   gov@paydesk.test       government merchant waiting for KYC review
 *   payer@paydesk.test     payer (mobile app), phone 254712345678
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make($this->demoPassword());

        $this->call(UserSeeder::class, parameters: ['password' => $password]);
        $this->call(MerchantSeeder::class, parameters: ['password' => $password]);
        $this->call(PaymentSeeder::class);

        $this->command?->info('Seeded demo accounts; password is SEED_DEFAULT_PASSWORD in api/.env.');
    }

    /**
     * Demo password from the environment. Outside local/testing it must be set
     * explicitly, so a forgotten default never reaches a shared server.
     */
    private function demoPassword(): string
    {
        $password = (string) env('SEED_DEFAULT_PASSWORD', '');

        if ($password !== '') {
            return $password;
        }

        if (app()->environment('local', 'testing')) {
            return 'password';
        }

        throw new RuntimeException('Set SEED_DEFAULT_PASSWORD before seeding outside local/testing.');
    }
}
