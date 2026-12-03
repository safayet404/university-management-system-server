<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: {{ $pdfFont ?? 'DejaVu Sans' }}, sans-serif; font-size: 11px; color: #1f2937; }
  .header { background: #4f46e5; color: white; padding: 20px 24px; margin-bottom: 20px; }
  .header h1 { font-size: 20px; font-weight: bold; }
  .header p  { font-size: 10px; opacity: 0.85; margin-top: 4px; }
  .content { padding: 0 24px 24px; }
  .summary { display: flex; gap: 12px; margin-bottom: 20px; }
  .stat-card { flex: 1; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; text-align: center; }
  .stat-card .val { font-size: 22px; font-weight: bold; color: #4f46e5; }
  .stat-card .lbl { font-size: 9px; color: #6b7280; margin-top: 2px; }
  h2 { font-size: 13px; font-weight: bold; color: #374151; margin: 16px 0 8px; border-bottom: 2px solid #4f46e5; padding-bottom: 4px; }
  table { width: 100%; border-collapse: collapse; font-size: 10px; }
  thead tr { background: #4f46e5; color: white; }
  thead th { padding: 7px 8px; text-align: left; font-weight: 600; }
  tbody tr:nth-child(even) { background: #f8fafc; }
  tbody td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
  .badge { display: inline-block; padding: 2px 6px; border-radius: 9999px; font-size: 9px; font-weight: 600; }
  .badge-green  { background: #d1fae5; color: #065f46; }
  .badge-blue   { background: #dbeafe; color: #1e40af; }
  .badge-gray   { background: #f3f4f6; color: #6b7280; }
  .footer { margin-top: 24px; text-align: center; font-size: 9px; color: #9ca3af; border-top: 1px solid #e5e7eb; padding-top: 8px; }
</style>
</head>
<body>
<div class="header">
  <h1>@if (! empty($logo))<img src="{{ $logo }}" alt="" style="height: 9mm; vertical-align: middle; background: #fff; border-radius: 4px; padding: 1mm"> @endif{{ \App\Support\Institution::name() }} — {{ $title }}</h1>
  <p>{{ __('Generated on :a by :b', ['a' => $generated_at, 'b' => $generated_by]) }}</p>
</div>
<div class="content">

  <div class="summary">
    <div class="stat-card"><div class="val">{{ $total }}</div><div class="lbl">{{ __('Total Students') }}</div></div>
    <div class="stat-card"><div class="val">{{ $students->where('academic_status','regular')->count() }}</div><div class="lbl">{{ __('Active') }}</div></div>
    <div class="stat-card"><div class="val">{{ $students->filter(fn($s)=>$s->user?->gender==='male')->count() }}</div><div class="lbl">{{ __('Male') }}</div></div>
    <div class="stat-card"><div class="val">{{ $students->filter(fn($s)=>$s->user?->gender==='female')->count() }}</div><div class="lbl">{{ __('Female') }}</div></div>
  </div>

  @php $local = isset($by_group); $groupWord = \App\Support\Institution::isCoaching() ? __('Batch') : __('Section'); @endphp
  <h2>{{ $local ? (\App\Support\Institution::isCoaching() ? __('By Batch') : __('By Section')) : __('By Department') }}</h2>
  <table>
    <thead><tr><th>{{ $local ? $groupWord : __('Department') }}</th><th>{{ __('Count') }}</th></tr></thead>
    <tbody>
      @foreach($local ? $by_group : $by_department as $row)
      <tr><td>{{ $row['name'] }}</td><td>{{ $row['count'] }}</td></tr>
      @endforeach
    </tbody>
  </table>

  <h2>{{ __('Student List') }}</h2>
  <table>
    <thead>
      @if ($local)
      <tr><th>#</th><th>{{ __('Student ID') }}</th><th>{{ __('Name') }}</th><th>{{ $groupWord }}</th><th>{{ __('Guardian Phone') }}</th><th>{{ __('Status') }}</th></tr>
      @else
      <tr><th>#</th><th>{{ __('Student ID') }}</th><th>{{ __('Name') }}</th><th>{{ __('Dept') }}</th><th>{{ __('Program') }}</th><th>{{ __('Semester') }}</th><th>{{ __('CGPA') }}</th><th>{{ __('Status') }}</th></tr>
      @endif
    </thead>
    <tbody>
      @foreach($students->take(50) as $i => $s)
      <tr>
        <td>{{ $i+1 }}</td>
        <td>{{ $s->student_id }}</td>
        <td>{{ $s->user?->name }}</td>
        @if ($local)
        <td>{{ $s->groupMembers->map(fn ($m) => $m->group?->display_name)->filter()->implode(', ') }}</td>
        <td>{{ $s->guardian_phone }}</td>
        @else
        <td>{{ $s->department?->code }}</td>
        <td>{{ $s->program?->code }}</td>
        <td>{{ $s->semester }}</td>
        <td>{{ $s->cgpa ?? '—' }}</td>
        @endif
        <td><span class="badge badge-green">{{ __(ucfirst($s->academic_status)) }}</span></td>
      </tr>
      @endforeach
    </tbody>
  </table>
</div>
<div class="footer">{{ \App\Support\Institution::name() }} · {{ __('Confidential') }} · {{ config('app.platform_name') }}</div>
</body>
</html>
