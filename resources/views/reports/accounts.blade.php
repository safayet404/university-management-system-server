<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  * { margin:0;padding:0;box-sizing:border-box; }
  body { font-family: {{ $pdfFont ?? 'DejaVu Sans' }}, sans-serif; font-size:11px; color:#1f2937; }
  .header { text-align:center; padding:18px 24px 10px; border-bottom:2px solid #059669; margin-bottom:14px; }
  .header .name { font-size:17px; font-weight:bold; }
  .header .title { font-size:13px; color:#059669; font-weight:bold; margin-top:4px; }
  .header .sub { font-size:9px; color:#6b7280; margin-top:3px; }
  .content { padding:0 24px 24px; }
  table { width:100%; border-collapse:collapse; font-size:10.5px; margin-bottom:14px; }
  th { background:#f0fdf4; text-align:left; padding:6px 8px; border-bottom:1px solid #bbf7d0; }
  td { padding:5px 8px; border-bottom:1px solid #e5e7eb; }
  .r { text-align:right; }
  .total td { font-weight:bold; border-top:1.5px solid #374151; }
  .net { font-size:13px; font-weight:bold; padding:10px; border:1.5px solid #059669; text-align:center; }
  .sign { margin-top:46px; width:100%; }
  .sign td { border:none; text-align:center; font-size:10px; padding-top:4px; }
  .line { border-top:1px solid #374151; display:inline-block; width:150px; padding-top:3px; }
  .footer { margin-top:18px; text-align:center; font-size:9px; color:#9ca3af; }
</style>
</head>
<body>
@php
  $taka = fn ($v) => ($mpdf ? '৳' : 'Tk ') . number_format((float) $v, 2);
  $methods = ['cash' => __('Cash'), 'bank_transfer' => __('Bank'), 'online' => __('Online'), 'cheque' => __('Cheque'), 'bkash' => 'bKash', 'nagad' => 'Nagad'];
@endphp
<div class="header">
  @if (! empty($logo))<div><img src="{{ $logo }}" alt="" style="height: 12mm"></div>@endif
  <div class="name">{{ \App\Support\Institution::name() }}</div>
  <div class="title">{{ __('Income and expense statement') }} — {{ $monthName }}</div>
  <div class="sub">{{ __('Generated on :b by :c', ['b' => $generated_at, 'c' => $generated_by]) }}</div>
</div>
<div class="content">
  <table>
    <thead><tr><th>{{ __('Income') }}</th><th class="r">{{ __('Amount') }}</th></tr></thead>
    <tbody>
      <tr><td>{{ __('Student fees collected') }}@if (count($report['fees']['by_method'])) <span style="color:#6b7280">({{ collect($report['fees']['by_method'])->map(fn ($v, $k) => ($methods[$k] ?? $k) . ' ' . $taka($v))->implode(', ') }})</span>@endif</td><td class="r">{{ $taka($report['fees']['total']) }}</td></tr>
      @foreach ($report['other_income'] as $row)
        <tr><td>{{ __($row['category']) }}</td><td class="r">{{ $taka($row['total']) }}</td></tr>
      @endforeach
      <tr class="total"><td>{{ __('Total income') }}</td><td class="r">{{ $taka($report['income_total']) }}</td></tr>
    </tbody>
  </table>

  <table>
    <thead><tr><th>{{ __('Expenses') }}</th><th class="r">{{ __('Amount') }}</th></tr></thead>
    <tbody>
      @forelse ($report['expenses'] as $row)
        <tr><td>{{ __($row['category']) }}</td><td class="r">{{ $taka($row['total']) }}</td></tr>
      @empty
        <tr><td colspan="2" style="color:#6b7280">{{ __('No expenses this month.') }}</td></tr>
      @endforelse
      <tr class="total"><td>{{ __('Total expenses') }}</td><td class="r">{{ $taka($report['expense_total']) }}</td></tr>
    </tbody>
  </table>

  <div class="net">{{ $report['net'] >= 0 ? __('Surplus') : __('Deficit') }}: {{ $taka(abs($report['net'])) }}</div>

  <table class="sign"><tr>
    <td><span class="line">{{ __('Accountant') }}</span></td>
    <td><span class="line">{{ __('Head of institution') }}</span></td>
  </tr></table>
  <div class="footer">{{ \App\Support\Institution::name() }} · {{ config('app.platform_name') }}</div>
</div>
</body>
</html>
