<?php

namespace App\Modules\Cvs\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/**
 * Renders a saved CV snapshot to PDF with dompdf (M2 Stage 7, M2_PLAN §1f and §9, D-094).
 *
 * Locked down: no remote resources, no PHP, no JavaScript; only the file:// protocol, chrooted to
 * the template and dompdf font directories; every value escaped by the template. PDFs are rendered
 * on demand from the immutable snapshot and never stored.
 */
class CvPdfRenderer
{
    /** The dompdf options used for every CV (also asserted by the tests). */
    public function options(): Options
    {
        $fonts = storage_path('app/dompdf-fonts');
        File::ensureDirectoryExists($fonts);

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setIsHtml5ParserEnabled(true);
        $options->setIsFontSubsettingEnabled(true);
        $options->setAllowedProtocols(['file://' => ['rules' => []]]);
        $options->setChroot([resource_path('views/cvs'), base_path('vendor/dompdf/dompdf/lib/fonts'), $fonts]);
        $options->setFontDir($fonts);
        $options->setFontCache($fonts);
        $options->setTempDir(sys_get_temp_dir());
        $options->setDefaultFont('DejaVu Sans');
        $options->setDefaultPaperSize('a4');

        return $options;
    }

    /** @param  array<string, mixed>  $content  a CV version snapshot */
    public function html(array $content): string
    {
        return view('cvs.cv', ['cv' => $content])->render();
    }

    /** @param  array<string, mixed>  $content  a CV version snapshot */
    public function pdf(array $content): string
    {
        $dompdf = new Dompdf($this->options());
        $dompdf->loadHtml($this->html($content), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();
        // Page numbers drawn by the renderer itself (no inline scripts).
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 32, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 8, [0.4, 0.4, 0.4]);

        return (string) $dompdf->output();
    }
}
