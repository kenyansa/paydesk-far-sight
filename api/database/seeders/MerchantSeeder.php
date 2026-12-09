<?php

namespace Database\Seeders;

use App\Models\KycDocument;
use App\Models\Merchant;
use App\Models\User;
use App\Modules\Kyc\Enums\KycDocType;
use App\Modules\Kyc\Enums\KycDocumentStatus;
use App\Modules\Merchants\Enums\MerchantStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Two merchants that cover the demo: an active private business and a
 * government entity sitting in the admin KYC queue (under_review, with
 * verification notes, so the admin can approve it straight away).
 * Each document gets a small placeholder PDF on the kyc disk, so the admin's
 * signed preview links work.
 */
class MerchantSeeder extends Seeder
{
    public function run(string $password): void
    {
        $admin = User::where('email', UserSeeder::adminEmail())->firstOrFail();

        // Active private merchant: KYC approved, can collect payments.
        $private = Merchant::factory()->active()->create([
            'user_id' => User::factory()->create([
                'name' => 'Wanjiku Kamau',
                'email' => 'merchant@paydesk.test',
                'phone' => '254711000001',
                'password' => $password,
            ])->id,
            'business_name' => 'Kamau Academy',
            'registration_no' => 'PVT-AB1234CD',
            'kra_pin' => 'P051234567X',
            'reviewed_by' => $admin->id,
        ]);
        $this->documents($private, [KycDocType::BusinessCert, KycDocType::KraPin, KycDocType::NationalId], KycDocumentStatus::Approved, $admin);

        // Government entity: verified by the (simulated) checks, waiting for an admin decision.
        $government = Merchant::factory()->government()->status(MerchantStatus::UnderReview)->create([
            'user_id' => User::factory()->create([
                'name' => 'Otieno Odhiambo',
                'email' => 'gov@paydesk.test',
                'phone' => '254722000002',
                'password' => $password,
            ])->id,
            'business_name' => 'County Government of Kisumu',
            'entity_code' => 'GOV-0042',
            'department' => 'Revenue',
        ]);
        $this->documents($government, [KycDocType::AuthLetter, KycDocType::EntityId, KycDocType::NationalId], KycDocumentStatus::Pending);
    }

    /** @param list<KycDocType> $types */
    private function documents(Merchant $merchant, array $types, KycDocumentStatus $status, ?User $reviewer = null): void
    {
        foreach ($types as $type) {
            $path = "merchants/{$merchant->id}/{$type->value}.pdf";
            $pdf = self::placeholderPdf("{$merchant->business_name}: {$type->value}");
            Storage::disk((string) config('paydesk.kyc.disk'))->put($path, $pdf);

            KycDocument::factory()->for($merchant)->type($type)->status($status)->create([
                'file_path' => $path,
                'original_name' => "{$type->value}.pdf",
                'size' => strlen($pdf),
                'verification_note' => 'Simulated check passed: file type, size and registry lookup OK.',
                'reviewed_by' => $reviewer?->id,
                'reviewed_at' => $reviewer ? now() : null,
            ]);
        }
    }

    /** A one-page PDF showing a line of text: enough for the admin preview. */
    private static function placeholderPdf(string $text): string
    {
        $text = preg_replace('/[^A-Za-z0-9 :_\-]/', '', 'PayDesk demo document - '.$text);
        $stream = "BT /F1 14 Tf 50 750 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%EOF\n";
    }
}
