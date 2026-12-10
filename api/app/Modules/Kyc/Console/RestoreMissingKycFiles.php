<?php

namespace App\Modules\Kyc\Console;

use App\Models\KycDocument;
use App\Modules\Kyc\PlaceholderPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * For hosts whose disk is temporary (Render's free tier wipes it whenever the
 * service sleeps or redeploys). Run at container start: every PDF document
 * whose file is gone gets a labelled placeholder PDF, so the admin preview
 * still opens. Images are left missing (the preview then reports the file as
 * unavailable). Only files are written; database rows are never changed.
 */
class RestoreMissingKycFiles extends Command
{
    protected $signature = 'kyc:restore-missing-files';

    protected $description = 'Write a placeholder PDF for every KYC PDF whose file is missing (temporary-disk hosts)';

    public function handle(): int
    {
        $disk = Storage::disk((string) config('paydesk.kyc.disk'));
        $restored = 0;

        KycDocument::query()
            ->where('mime', 'application/pdf')
            ->with('merchant:id,business_name')
            ->lazyById()
            ->each(function (KycDocument $document) use ($disk, &$restored) {
                if ($disk->exists($document->file_path)) {
                    return;
                }

                $disk->put($document->file_path, PlaceholderPdf::make(
                    "{$document->merchant?->business_name}: {$document->doc_type->value} - original file cleared when the free server restarted",
                ));
                $restored++;
            });

        $this->info("Restored {$restored} missing KYC file(s) with placeholders.");

        return self::SUCCESS;
    }
}
