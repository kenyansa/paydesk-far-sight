<?php

namespace App\Modules\Kyc;

/**
 * Minimal valid PDFs for the demo: the seeded KYC documents, and stand-ins
 * for uploads a free host's temporary disk has lost (kyc:restore-missing-files).
 */
class PlaceholderPdf
{
    /** A one-page PDF showing one line of text: enough for the admin preview. */
    public static function make(string $text): string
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
