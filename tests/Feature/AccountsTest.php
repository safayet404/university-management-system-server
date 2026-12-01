<?php

namespace Tests\Feature;

use App\Models\FeePayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Income and expenses besides fees, and the monthly statement */
class AccountsTest extends TestCase
{
    use RefreshDatabase, SchoolSectionFixture;

    private function entry(array $data)
    {
        return $this->postJson('/api/accounts/entries', $data + ['type' => 'expense', 'category' => 'Rent', 'amount' => 15000, 'entry_date' => '2026-11-30']);
    }

    private function feePayment(string $date, float $amount, string $method = 'cash'): void
    {
        $this->invoice($this->ids[1], '2026-11-10', $amount);
        FeePayment::create([
            'fee_invoice_id' => \App\Models\FeeInvoice::latest('id')->value('id'), 'student_profile_id' => $this->ids[1],
            'collected_by' => $this->admin->id, 'amount' => $amount, 'payment_method' => $method, 'payment_date' => $date,
        ]);
    }

    public function test_the_month_statement_adds_fees_to_other_income_and_takes_off_expenses(): void
    {
        Sanctum::actingAs($this->admin);
        $this->entry(['category' => 'Salary', 'amount' => 40000, 'entry_date' => '2026-11-01'])->assertCreated();
        $this->entry(['category' => 'Rent', 'amount' => 15000, 'entry_date' => '2026-11-30'])->assertCreated();   // last day counts
        $this->entry(['type' => 'income', 'category' => 'Donation', 'amount' => 5000, 'entry_date' => '2026-11-15'])->assertCreated();
        $this->entry(['category' => 'Rent', 'amount' => 15000, 'entry_date' => '2026-12-01'])->assertCreated();    // next month
        $this->feePayment('2026-11-30', 60000);
        $this->feePayment('2026-11-05', 2000, 'bkash');

        $r = $this->getJson('/api/accounts/report?month=2026-11')->assertOk()->json('data');
        $this->assertEquals(62000, $r['fees']['total']);
        $this->assertEquals(['cash' => 60000, 'bkash' => 2000], $r['fees']['by_method']);
        $this->assertEquals(67000, $r['income_total']);
        $this->assertEquals(55000, $r['expense_total']);
        $this->assertEquals(12000, $r['net']);
        $this->assertSame('Salary', $r['expenses'][0]['category']);

        $year = $this->getJson('/api/accounts/year?year=2026')->assertOk()->json('data');
        $this->assertEquals(12000, $year['months'][10]['net']);
        $this->assertEquals(-15000, $year['months'][11]['net']);

        $this->assertCount(3, $this->getJson('/api/accounts/entries?month=2026-11')->json('data'));
        $this->assertCount(1, $this->getJson('/api/accounts/entries?month=2026-11&type=income')->json('data'));

        foreach (['en', 'bn'] as $lang) {
            $this->get('/api/accounts/report/pdf?month=2026-11', ['Accept-Language' => $lang])->assertOk()->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_entries_are_edited_and_deleted_by_bookkeepers_only(): void
    {
        Sanctum::actingAs($this->admin);
        $id = $this->entry([])->json('data.id');
        $this->putJson("/api/accounts/entries/{$id}", ['type' => 'expense', 'category' => 'Electricity', 'amount' => 3200, 'entry_date' => '2026-11-20'])
            ->assertOk()->assertJsonPath('data.category', 'Electricity');
        $this->assertContains('Electricity', $this->getJson('/api/accounts/categories')->json('data.expense'));

        Sanctum::actingAs($this->classTeacher);
        $this->getJson('/api/accounts/entries')->assertForbidden();

        $accountant = User::factory()->create()->assignRole('accountant');
        Sanctum::actingAs($accountant);
        $this->deleteJson("/api/accounts/entries/{$id}")->assertOk();
        $this->entry(['amount' => 0])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->getJson('/api/accounts/report?month=2026-13')->assertUnprocessable();
    }
}
