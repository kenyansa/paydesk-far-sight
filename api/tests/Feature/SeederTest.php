<?php

use App\Models\KycDocument;
use App\Models\LedgerEntry;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Auth\Enums\UserRole;
use App\Modules\Merchants\Enums\MerchantStatus;
use App\Modules\Payments\Enums\PaymentStatus;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Storage;

/* The demo seed data must be complete and internally consistent. */

beforeEach(function () {
    Storage::fake('kyc'); // the seeder writes placeholder KYC files
    $this->seed();
});

it('creates one account per demo role', function () {
    expect(User::where('email', UserSeeder::adminEmail())->value('role'))->toBe(UserRole::Admin)
        ->and(User::where('email', 'payer@paydesk.test')->value('role'))->toBe(UserRole::Payer)
        ->and(Merchant::whereRelation('user', 'email', 'merchant@paydesk.test')->value('status'))->toBe(MerchantStatus::Active)
        ->and(Merchant::whereRelation('user', 'email', 'gov@paydesk.test')->value('status'))->toBe(MerchantStatus::UnderReview);
});

it('seeds payments in every status, each with a timeline', function () {
    $statuses = Payment::distinct()->pluck('status')->map->value->sort()->values()->all();

    expect($statuses)->toBe(collect(PaymentStatus::values())->sort()->values()->all())
        ->and(Payment::doesntHave('events')->count())->toBe(0);
});

it('keeps the ledger balance consistent with successful payments', function () {
    $merchant = Merchant::whereRelation('user', 'email', 'merchant@paydesk.test')->firstOrFail();

    $expected = Payment::where('merchant_id', $merchant->id)->where('status', PaymentStatus::Success)->sum('amount');
    $last = LedgerEntry::where('merchant_id', $merchant->id)->orderByDesc('id')->first();

    // Reversed payments are credited then reversed, so they net to zero.
    expect($last->balance_after)->toBe((int) $expected);
});

it('stores a real file for every seeded KYC document', function () {
    $documents = KycDocument::all();

    expect($documents)->not->toBeEmpty();
    foreach ($documents as $document) {
        Storage::disk('kyc')->assertExists($document->file_path);
        expect(Storage::disk('kyc')->get($document->file_path))->toStartWith('%PDF-1.4');
    }
});
