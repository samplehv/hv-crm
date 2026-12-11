<?php

namespace App\Support;

use App\Models\Quote;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Renders a quote to PDF bytes with dompdf. Locked down: no remote fetches,
 * no PHP or JavaScript in templates, files only from public/img.
 */
class QuotePdf
{
    public static function render(Quote $quote): string
    {
        $quote->loadMissing('items', 'project.client', 'project.contact', 'project.owner');
        $logo = public_path('img/hv-logo.jpg');
        $html = view('quotes.pdf', [
            'q' => $quote,
            't' => $quote->totals(),
            'gst' => $quote->gstBreakup(),
            'inter' => $quote->isInterState(),
            'logo' => is_file($logo) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($logo)) : null,
        ])->render();

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([public_path('img')]);
        $options->setDefaultFont('DejaVu Sans');
        // Own temp folder, away from the private documents disk (F-24).
        $tmp = storage_path('framework/cache/dompdf');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0700, true);
        }
        $options->setTempDir($tmp);
        $options->setFontCache($tmp);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    public static function filename(Quote $quote): string
    {
        return 'HV-Quotation-'.$quote->project_id.'-'.$quote->label().'.pdf';
    }
}
