<?php

namespace Tests\Feature;

use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Printed PDFs in Bangla: mPDF with the Hind Siliguri font when the app asks
 * for Bangla (or the page holds Bangla names), dompdf as before otherwise.
 */
class BanglaPdfTest extends TestCase
{
    use RefreshDatabase, SchoolSectionFixture;

    private const BN = ['Accept-Language' => 'bn'];

    private function prop(string $name)
    {
        return $this->{$name};
    }

    private function font(string $pdf): string
    {
        $this->assertStringStartsWith('%PDF', $pdf);

        return str_contains($pdf, 'HindSiliguri') ? 'hind' : (str_contains($pdf, 'DejaVu') ? 'dejavu' : 'other');
    }

    private function paths(): array
    {
        $exam = $this->prop('exam');
        $section = $this->prop('section');

        return [
            'admit'  => "/api/term-exams/{$exam->id}/groups/{$section->id}/admit-cards",
            'id'     => "/api/student-groups/{$section->id}/id-cards",
            'report' => "/api/term-exams/{$exam->id}/groups/{$section->id}/report-cards",
        ];
    }

    public function test_cards_and_report_cards_print_in_bangla_with_the_bangla_font(): void
    {
        Sanctum::actingAs($this->prop('admin'));

        foreach ($this->paths() as $kind => $path) {
            $bn = $this->get($path, self::BN)->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertSame('hind', $this->font($bn->getContent()), "{$kind} in Bangla");
            $this->assertStringContainsString('attachment;', $bn->headers->get('content-disposition'));

            $en = $this->get($path)->assertOk();
            $this->assertSame('dejavu', $this->font($en->getContent()), "{$kind} in English");
        }

        // Two admit cards per page and ten ID cards per sheet, as in English
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $this->get($this->paths()['admit'], self::BN)->getContent()));
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $this->get($this->paths()['id'], self::BN)->getContent()));
        $this->assertStringContainsString('inline;', $this->get($this->paths()['report'] . '?inline=1', self::BN)->headers->get('content-disposition'));
    }

    public function test_an_english_pdf_with_bangla_names_also_uses_the_bangla_font(): void
    {
        User::whereIn('id', StudentProfile::pluck('user_id'))->first()->update(['name' => 'মোহাম্মদ আবদুল্লাহ']);
        Sanctum::actingAs($this->prop('admin'));

        $this->assertSame('hind', $this->font($this->get($this->paths()['id'])->getContent()));
    }

    public function test_money_receipts_print_in_bangla(): void
    {
        $student = StudentProfile::first();
        $invoice = FeeInvoice::create([
            'invoice_number' => 'INV-BN-1', 'student_profile_id' => $student->id, 'student_group_id' => $this->prop('section')->id,
            'fee_type' => 'tuition', 'description' => 'Monthly fee – December 2026', 'amount' => 1200, 'paid_amount' => 1200,
            'semester' => '-', 'academic_year' => '2026', 'due_date' => '2026-12-10', 'status' => 'paid',
        ]);
        $payment = FeePayment::create([
            'fee_invoice_id' => $invoice->id, 'student_profile_id' => $student->id, 'transaction_id' => 'TXN-BN-1',
            'amount' => 1200, 'payment_method' => 'bkash', 'payment_date' => '2026-12-05', 'collected_by' => $this->admin->id,
        ]);
        Sanctum::actingAs($this->prop('admin'));

        $this->assertSame('hind', $this->font($this->get("/api/fees/payments/{$payment->id}/receipt", self::BN)->assertOk()->getContent()));
        $this->assertSame('dejavu', $this->font($this->get("/api/fees/payments/{$payment->id}/receipt")->assertOk()->getContent()));
    }

    public function test_the_bangla_views_translate_their_text(): void
    {
        app()->setLocale('bn');
        $html = view('fees.receipt', [
            'institution' => 'স্কুল', 'mpdf' => true, 'pdfFont' => 'hindsiliguri', 'roll' => 3, 'group' => $this->prop('section')->load('classLevel'),
            'student' => StudentProfile::first(), 'invoice' => null,
            'payment' => new FeePayment(['transaction_id' => 'T-1', 'amount' => 500, 'payment_method' => 'bkash', 'payment_date' => '2026-12-05']),
        ])->render();

        foreach (['টাকা প্রাপ্তির রসিদ', 'রসিদ নং', 'বিকাশ', 'ষষ্ঠ শ্রেণি – A', 'ডিসে', '৳500.00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }
}
