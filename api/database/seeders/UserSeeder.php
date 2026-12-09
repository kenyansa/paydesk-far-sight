<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/** Admin and payer accounts. Merchant users are created by MerchantSeeder. */
class UserSeeder extends Seeder
{
    /** Fixed payer phone, so seeded payments show up in the payer's history. */
    public const PAYER_PHONE = '254712345678';

    /**
     * Admin login email. SEED_ADMIN_EMAIL lets a local setup that sends real
     * mail (e.g. Gmail SMTP) use an inbox that can receive the login OTP.
     */
    public static function adminEmail(): string
    {
        $email = trim((string) env('SEED_ADMIN_EMAIL', ''));

        return $email !== '' ? $email : 'admin@paydesk.test';
    }

    public function run(string $password): void
    {
        User::factory()->admin()->create([
            'name' => 'PayDesk Admin',
            'email' => self::adminEmail(),
            'phone' => '254700000001',
            'password' => $password,
        ]);

        User::factory()->payer()->create([
            'name' => 'Demo Payer',
            'email' => 'payer@paydesk.test',
            'phone' => self::PAYER_PHONE,
            'password' => $password,
        ]);
    }
}
