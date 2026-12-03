<?php

namespace App\Services\Documents;

use App\Models\Shop;
use App\Services\SettingsService;
use Illuminate\Support\Facades\File;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders Blade views to PDF with mPDF. Bangla text uses mPDF's bundled
 * FreeSerif (local font, no CDN), picked automatically by script detection.
 */
class PdfRenderer
{
    public function __construct(private SettingsService $settings) {}

    /** @param array<string, mixed> $data */
    public function render(string $view, array $data, string $format = 'A4', string $orientation = 'P'): string
    {
        $tmp = storage_path('app/mpdf');
        File::ensureDirectoryExists($tmp);

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $format,
            'orientation' => $orientation,
            'tempDir' => $tmp,
            'default_font' => 'freeserif',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 10,
            'margin_bottom' => 12,
        ]);

        $mpdf->SetTitle((string) ($data['title'] ?? 'Document'));
        $mpdf->setFooter('{PAGENO} / {nbpg}');
        $mpdf->WriteHTML(view($view, $data + $this->common())->render());

        return $mpdf->Output('', 'S');
    }

    /** @param array<string, mixed> $data */
    public function download(string $view, array $data, string $filename, string $format = 'A4', string $orientation = 'P'): Response
    {
        return response($this->render($view, $data, $format, $orientation), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /** @return array<string, mixed> */
    public function common(): array
    {
        return [
            'shop' => Shop::current(),
            'settings' => $this->settings->all(),
            'generatedAt' => now(),
        ];
    }
}
