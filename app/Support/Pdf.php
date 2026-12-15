<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Turns a Blade view into a PDF (receipts, quotations, invoices, LPOs). Pictures must be local files or
 * data: URLs: the PDF maker never fetches anything from the internet.
 */
class Pdf
{
    public static function make(string $view, array $data, string $paper = 'A4', float $receiptMm = 200): string
    {
        $o = new Options();
        $o->set('isRemoteEnabled', false);
        $o->set('isHtml5ParserEnabled', true);
        $o->set('defaultFont', 'DejaVu Sans');
        $o->setChroot([base_path('legacy/images'), public_path()]);
        $o->set('tempDir', storage_path('framework/cache'));
        $o->set('fontCache', storage_path('framework/cache'));
        $pdf = new Dompdf($o);
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->setPaper($paper === 'receipt' ? [0, 0, 226.77, $receiptMm * 2.835] : $paper);   // receipt: 80 mm wide, as long as its lines
        $pdf->render();

        return $pdf->output();
    }

    /** A business's logo as a data: URL the PDF can show, or null. */
    public static function logo(?string $file): ?string
    {
        $file = basename((string) $file);
        $path = base_path('legacy/images/'.$file);
        if ($file === '' || ! is_file($path) || filesize($path) > 2_000_000) return null;
        $mime = @mime_content_type($path) ?: 'image/png';
        if (! str_starts_with($mime, 'image/') || $mime === 'image/svg+xml') return null;

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }

    /** Download (or show in the browser) a PDF. */
    public static function response(string $bytes, string $name, bool $download = false)
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.preg_replace('/[^A-Za-z0-9._-]+/', '-', $name).'"',
            'Cache-Control' => 'private, max-age=0',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
