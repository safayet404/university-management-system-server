<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  @page { margin: 0; }
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: {{ $pdfFont }}, sans-serif; color: #1f2937; }
  /* CR80 card: 85.6 × 54 mm */
  .card { position: absolute; width: 85.6mm; height: 54mm; border: 0.3mm solid #9ca3af; border-radius: 3mm; overflow: hidden; background: #fff; }
  .photo { width: 19mm; height: 23mm; border: 0.3mm solid #9ca3af; text-align: center; color: #9ca3af; font-size: 6px; }
  .photo img { width: 19mm; height: 23mm; }
  .info table { width: 100%; border-collapse: collapse; }
  .info td { font-size: 6.3px; padding: 0.35mm 0; vertical-align: top; }
  .info .lbl { color: #6b7280; width: 17mm; }
  .info .val { font-weight: bold; }
@if ($mpdf)
  /* mPDF: each card is a page-level box holding one table */
  .cardt { width: 85.6mm; border-collapse: collapse; }
  .cardt td { vertical-align: top; }
  .band { height: 11.5mm; background: #047857; color: #fff; text-align: center; vertical-align: middle !important; }
  .band .name { font-size: 8.5px; font-weight: bold; }
  .band .sub { font-size: 5.6px; letter-spacing: 1.2px; color: #d1fae5; }
  .pcell { width: 25mm; height: 29.5mm; padding: 2mm 0 0 3.5mm; }
  .pbox { width: 19mm; height: 23mm; border: 0.3mm solid #9ca3af; text-align: center; vertical-align: middle; color: #9ca3af; font-size: 6px; }
  .pbox img { width: 19mm; height: 23mm; }
  .icell { padding: 1.5mm 2.5mm 0 0; }
  .who { font-size: 8px; font-weight: bold; color: #065f46; margin-bottom: 0.8mm; }
  .photo .ph { padding-top: 9mm; }
  .srow { height: 6.5mm; text-align: right; padding: 0 4mm 0 0; vertical-align: bottom !important; }
  .sign { display: inline-block; width: 22mm; text-align: center; border-top: 0.25mm solid #6b7280; font-size: 5.5px; color: #374151; }
  .foot { height: 6mm; background: #ecfdf5; border-top: 0.3mm solid #a7f3d0; font-size: 5.8px; color: #065f46; padding: 0 3.5mm; vertical-align: middle !important; }
  .foot .right { color: #6b7280; text-align: right; }
@else
  /* dompdf: absolute boxes inside each card */
  .sheet { position: relative; width: 210mm; height: 296mm; }
  .page-break { page-break-after: always; }
  .band { position: absolute; top: 0; left: 0; width: 85.6mm; height: 11.5mm; background: #047857; color: #fff; text-align: center; padding-top: 1.6mm; }
  .band .name { font-size: 8.5px; font-weight: bold; line-height: 1.2; }
  .band .sub { font-size: 5.6px; letter-spacing: 1.2px; margin-top: 0.6mm; color: #d1fae5; }
  .photo { position: absolute; top: 14mm; left: 3.5mm; }
  .photo .ph { padding-top: 9.5mm; }
  .info { position: absolute; top: 13.2mm; left: 25mm; width: 58mm; }
  .who { font-size: 8px; font-weight: bold; color: #065f46; line-height: 1.2; margin-bottom: 1mm; height: 7mm; overflow: hidden; }
  .sign { position: absolute; top: 39mm; right: 4mm; width: 22mm; text-align: center; border-top: 0.25mm solid #6b7280; padding-top: 0.5mm; font-size: 5.5px; color: #374151; }
  .foot { position: absolute; bottom: 0; left: 0; width: 85.6mm; height: 6mm; background: #ecfdf5; border-top: 0.3mm solid #a7f3d0; padding: 1.3mm 3.5mm 0; font-size: 5.8px; color: #065f46; }
  .foot .right { position: absolute; right: 3.5mm; top: 1.3mm; color: #6b7280; }
@endif
</style>
</head>
<body>
@php
  $isBatch = $group->kind === 'batch';
  $left = [16.4, 108.0];
  $groupName = $isBatch ? $group->display_name : trim(__($group->classLevel?->name ?? 'Class') . ' – ' . $group->name . ($group->stream ? ' · ' . __(ucfirst($group->stream)) : '') . ($group->shift ? ' (' . __(ucfirst($group->shift) . ' shift') . ')' : ''));
  $institutionShort = \Illuminate\Support\Str::limit($institution, 48);
  $valid = $valid_till ? __('Valid till :date', ['date' => $valid_till]) : $group->academic_year;
@endphp
@foreach ($pages as $cards)
  @if ($mpdf)
    @if (! $loop->first)<pagebreak />@endif
  @else
    <div class="sheet {{ $loop->last ? '' : 'page-break' }}">
  @endif
  @foreach ($cards->values() as $i => $c)
    @php
      $x = $left[$i % 2]; $y = 7.5 + intdiv($i, 2) * 57;
      $photo = $c['photo'] ? '<img src="' . e($c['photo']) . '" alt="">' : '<div class="ph">' . e(__('Photo')) . '</div>';
    @endphp
    @php ob_start(); @endphp
      <table>
        <tr><td class="lbl">{{ __('Student ID') }}</td><td class="val">{{ $c['student_id'] ?? '—' }}</td></tr>
        <tr><td class="lbl">{{ $isBatch ? __('Batch') : __('Class') }}</td><td class="val">{{ \Illuminate\Support\Str::limit($groupName, 34) }}</td></tr>
        <tr><td class="lbl">{{ __('Roll') }}</td><td class="val">{{ $c['roll_number'] ?? '—' }}</td></tr>
        @if ($c['blood_group'])<tr><td class="lbl">{{ __('Blood group') }}</td><td class="val" style="color: #b91c1c">{{ $c['blood_group'] }}</td></tr>@endif
        @if ($c['guardian_phone'])<tr><td class="lbl">{{ __('Guardian') }}</td><td class="val">{{ $c['guardian_phone'] }}</td></tr>@endif
      </table>
    @php $facts = ob_get_clean(); @endphp

    @if ($mpdf)
      <div class="card" style="left: {{ $x }}mm; top: {{ $y }}mm">
        <table class="cardt">
          <tr><td colspan="2" class="band">@if (! empty($logo))<img src="{{ $logo }}" alt="" style="height: 4mm; vertical-align: middle"> @endif<b class="name">{{ $institutionShort }}</b><br><span style="font-size: 6px; color: #d1fae5">{{ __('STUDENT ID CARD') }}</span></td></tr>
          <tr>
            <td class="pcell"><table><tr><td class="pbox">{!! $c['photo'] ? '<img src="' . e($c['photo']) . '" alt="">' : e(__('Photo')) !!}</td></tr></table></td>
            <td class="icell info"><b class="who">{{ $c['name'] }}</b>{!! $facts !!}</td>
          </tr>
          <tr><td colspan="2" class="srow"><span class="sign">{{ $isBatch ? __('Director') : __('Head Teacher') }}</span></td></tr>
          <tr><td class="foot">{{ $valid }}</td><td class="foot right">{{ $phone }}</td></tr>
        </table>
      </div>
    @else
      <div class="card" style="left: {{ $x }}mm; top: {{ $y }}mm">
        <div class="band">
          <div class="name">@if (! empty($logo))<img src="{{ $logo }}" alt="" style="height: 4mm; vertical-align: middle"> @endif{{ $institutionShort }}</div>
          <div class="sub">{{ __('STUDENT ID CARD') }}</div>
        </div>
        <div class="photo">{!! $photo !!}</div>
        <div class="info">
          <div class="who">{{ $c['name'] }}</div>
          {!! $facts !!}
        </div>
        <div class="sign">{{ $isBatch ? __('Director') : __('Head Teacher') }}</div>
        <div class="foot">
          {{ $valid }}
          @if ($phone)<span class="right">{{ $phone }}</span>@endif
        </div>
      </div>
    @endif
  @endforeach
  @unless ($mpdf)
    </div>
  @endunless
@endforeach
</body>
</html>
