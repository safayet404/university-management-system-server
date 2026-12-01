<?php

namespace App\Http\Controllers;

use App\Models\FeePayment;
use App\Models\LedgerEntry;
use App\Support\PdfDocument;
use App\Traits\LogsPageVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * The institution's books: income and expenses besides student fees, and
 * the monthly and yearly income-expense report (fees collected counted as
 * income, from the fee payments).
 */
class AccountsController extends Controller
{
    use LogsPageVisit;

    // ── GET /api/accounts/entries?month=2026-12 ───────────────
    public function index(Request $request)
    {
        [$from, $to] = $this->month($request);
        $query = LedgerEntry::with('author:id,name')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)
            ->orderByDesc('entry_date')->orderByDesc('id');
        if (in_array($request->type, ['income', 'expense'], true)) {
            $query->where('type', $request->type);
        }
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }
        if ($search = trim((string) $request->search)) {
            $query->where(fn ($q) => $q->where('party', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%")->orWhere('reference', 'like', "%{$search}%"));
        }

        return response()->json(['success' => true, 'data' => $query->get()->map(fn ($e) => $this->format($e))]);
    }

    // ── GET /api/accounts/categories ──────────────────────────
    // The usual ones, plus any the institution has used
    public function categories()
    {
        $used = LedgerEntry::select('type', 'category')->distinct()->get()->groupBy('type')->map(fn ($g) => $g->pluck('category'));

        return response()->json(['success' => true, 'data' => [
            'expense' => collect(LedgerEntry::EXPENSE_CATEGORIES)->merge($used->get('expense', []))->unique()->values(),
            'income'  => collect(LedgerEntry::INCOME_CATEGORIES)->merge($used->get('income', []))->unique()->values(),
        ]]);
    }

    // ── POST /api/accounts/entries ────────────────────────────
    public function store(Request $request)
    {
        $entry = LedgerEntry::create($this->validated($request) + ['created_by' => $request->user()->id]);
        self::logVisit('accounts', 'create', 'created', ucfirst($entry->type) . " {$entry->category}: {$entry->amount}", [], [], LedgerEntry::class, $entry->id);

        return response()->json(['success' => true, 'message' => 'Entry saved.', 'data' => $this->format($entry)], 201);
    }

    // ── PUT /api/accounts/entries/{id} ────────────────────────
    public function update(Request $request, $id)
    {
        $entry = LedgerEntry::findOrFail($id);
        $old   = $entry->only(['type', 'category', 'amount', 'entry_date']);
        $entry->update($this->validated($request));
        self::logVisit('accounts', 'edit', 'updated', "Entry changed: {$entry->category}", $old, $entry->only(['type', 'category', 'amount', 'entry_date']), LedgerEntry::class, $entry->id);

        return response()->json(['success' => true, 'message' => 'Entry saved.', 'data' => $this->format($entry->fresh())]);
    }

    // ── DELETE /api/accounts/entries/{id} ─────────────────────
    public function destroy($id)
    {
        $entry = LedgerEntry::findOrFail($id);
        $entry->delete();
        self::logVisit('accounts', 'delete', 'deleted', "Entry deleted: {$entry->category} {$entry->amount} ({$entry->entry_date->format('Y-m-d')})", $entry->only(['type', 'category', 'amount']), [], LedgerEntry::class, $entry->id);

        return response()->json(['success' => true, 'message' => 'Entry deleted.']);
    }

    // ── GET /api/accounts/report?month=2026-12 ────────────────
    public function report(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->monthReport(...$this->month($request))]);
    }

    // ── GET /api/accounts/report/pdf?month=2026-12 ────────────
    public function reportPdf(Request $request)
    {
        [$from, $to] = $this->month($request);
        $report = $this->monthReport($from, $to);

        return PdfDocument::make('reports.accounts', [
            'report'       => $report,
            'monthName'    => $from->locale(app()->getLocale())->translatedFormat('F Y'),
            'generated_at' => now()->locale(app()->getLocale())->translatedFormat('d M Y'),
            'generated_by' => $request->user()->name,
        ])->download('income-expense-' . $from->format('Y-m') . '.pdf');
    }

    // ── GET /api/accounts/year?year=2026 ──────────────────────
    // Twelve months side by side
    public function year(Request $request)
    {
        $year   = (int) ($request->year ?: now()->year);
        $months = collect(range(1, 12))->map(function ($m) use ($year) {
            $from = Carbon::create($year, $m, 1)->startOfDay();
            $r    = $this->monthReport($from, $from->copy()->endOfMonth());

            return ['month' => $from->format('Y-m'), 'income' => $r['income_total'], 'expense' => $r['expense_total'], 'net' => $r['net']];
        });

        return response()->json(['success' => true, 'data' => [
            'year'    => $year,
            'months'  => $months,
            'income'  => round($months->sum('income'), 2),
            'expense' => round($months->sum('expense'), 2),
            'net'     => round($months->sum('net'), 2),
        ]]);
    }

    /** Fees collected, other income and expenses of one month, by category */
    private function monthReport(Carbon $from, Carbon $to): array
    {
        $fees = FeePayment::whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to);
        $feeTotal = (float) (clone $fees)->sum('amount');
        $feeByMethod = (clone $fees)->selectRaw('payment_method, SUM(amount) as total')->groupBy('payment_method')->pluck('total', 'payment_method')
            ->map(fn ($v) => (float) $v);

        $entries = LedgerEntry::whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)
            ->selectRaw('type, category, SUM(amount) as total, COUNT(*) as entries')->groupBy('type', 'category')->get();
        $byType = fn (string $type) => $entries->where('type', $type)->sortByDesc('total')->values()
            ->map(fn ($r) => ['category' => $r->category, 'total' => (float) $r->total, 'entries' => (int) $r->entries]);

        $otherIncome  = $byType('income');
        $expenses     = $byType('expense');
        $incomeTotal  = round($feeTotal + $otherIncome->sum('total'), 2);
        $expenseTotal = round($expenses->sum('total'), 2);

        return [
            'month'          => $from->format('Y-m'),
            'fees'           => ['total' => $feeTotal, 'by_method' => $feeByMethod],
            'other_income'   => $otherIncome,
            'expenses'       => $expenses,
            'income_total'   => $incomeTotal,
            'expense_total'  => $expenseTotal,
            'net'            => round($incomeTotal - $expenseTotal, 2),
        ];
    }

    /** @return array{Carbon, Carbon} first and last day of ?month=YYYY-MM (default: this month) */
    private function month(Request $request): array
    {
        $request->validate(['month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        $from = $request->month ? Carbon::createFromFormat('Y-m-d', $request->month . '-01')->startOfDay() : now()->startOfMonth();

        return [$from, $from->copy()->endOfMonth()];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'type'        => ['required', Rule::in(['income', 'expense'])],
            'category'    => 'required|string|max:60',
            'amount'      => 'required|numeric|min:0.01|max:9999999999',
            'entry_date'  => 'required|date|before_or_equal:' . now()->addDay()->toDateString(),
            'party'       => 'nullable|string|max:120',
            'method'      => 'nullable|string|max:30',
            'reference'   => 'nullable|string|max:60',
            'description' => 'nullable|string|max:255',
        ]);
    }

    private function format(LedgerEntry $e): array
    {
        return [
            'id'          => $e->id,
            'type'        => $e->type,
            'category'    => $e->category,
            'amount'      => (float) $e->amount,
            'entry_date'  => $e->entry_date->format('Y-m-d'),
            'party'       => $e->party,
            'method'      => $e->method,
            'reference'   => $e->reference,
            'description' => $e->description,
            'created_by'  => $e->author?->name,
        ];
    }
}
