<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * A printable PDF in the reader's language.
 *
 * English uses dompdf as before. Bangla (or English holding Bangla names) uses mPDF with the Hind Siliguri font,
 * because dompdf cannot join Bangla letters (conjuncts, vowel signs); mPDF
 * shapes them with the font's OpenType tables. The language comes from the
 * request (Accept-Language: bn sets the app locale, see TranslateApiMessages).
 *
 * Views get $mpdf (bool) for the few layout differences, $pdfFont for the CSS
 * font-family, and translate their text with __().
 */
class PdfDocument
{
    public const FONT_DIR = 'fonts/hind-siliguri';

    private function __construct(
        private readonly string $view,
        private readonly array $data,
        private readonly string $paper,
        private readonly string $orientation,
    ) {}

    public static function make(string $view, array $data, string $paper = 'a4', string $orientation = 'portrait'): self
    {
        return new self($view, $data, $paper, $orientation);
    }

    public static function bangla(): bool
    {
        return app()->getLocale() === 'bn';
    }

    public function output(): string
    {
        // mPDF for a Bangla page, and also for an English one that holds Bangla text
        // (e.g. students' names written in Bangla), which dompdf would print as boxes
        if (! self::bangla()) {
            $html = $this->render(false);
            if (! preg_match('/[\x{0980}-\x{09FF}]/u', $html)) {
                return Pdf::loadHTML($html)->setPaper($this->paper, $this->orientation)->output();
            }
        }
        $html = $this->render(true);

        $tempDir = sys_get_temp_dir() . '/mpdf';
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        $mpdf = new Mpdf([
            'mode'          => 'utf-8',
            'format'        => strtoupper($this->paper) . ($this->orientation === 'landscape' ? '-L' : ''),
            'tempDir'       => $tempDir,
            'fontDir'       => [resource_path(self::FONT_DIR)],
            'fontdata'      => ['hindsiliguri' => ['R' => 'HindSiliguri-Regular.ttf', 'B' => 'HindSiliguri-Bold.ttf', 'useOTL' => 0xFF]],
            'default_font'  => 'hindsiliguri',
            'margin_left'   => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0,
            'margin_header' => 0, 'margin_footer' => 0,
            // Keep the sizes the views set (mPDF shrinks wide tables by default)
            'shrink_tables_to_fit' => 1,
        ]);
        $mpdf->SetTitle(\App\Support\Institution::name());
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }

    public function download(string $name): Response
    {
        return $this->respond($name, 'attachment');
    }

    public function stream(string $name): Response
    {
        return $this->respond($name, 'inline');
    }

    private function respond(string $name, string $disposition): Response
    {
        return response($this->output(), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$name}\"",
        ]);
    }

    private function render(bool $mpdf): string
    {
        // $logo: the institution's logo inline (data URI), or null
        $logo = array_key_exists('logo', $this->data) ? $this->data['logo'] : Institution::current()?->logo?->dataUri();

        return view($this->view, $this->data + ['logo' => $logo, 'mpdf' => $mpdf, 'pdfFont' => $mpdf ? 'hindsiliguri' : 'DejaVu Sans'])->render();
    }

}
