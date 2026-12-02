<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  @page { margin: 0; }
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: {{ $pdfFont }}, sans-serif; font-size: 9.5px; color: #1f2937; }
  .page-break { page-break-after: always; }
  table { width: 100%; border-collapse: collapse; }
  .header { text-align: center; border-bottom: 2px solid #047857; padding-bottom: 6px; margin-bottom: 7px; }
  .header .name { font-size: 15px; font-weight: bold; color: #065f46; }
  .header .addr { font-size: 8px; color: #6b7280; margin-top: 1px; }
  .header .title { display: inline-block; margin-top: 4px; background: #047857; color: #fff; font-size: 10px; font-weight: bold; padding: 2px 14px; border-radius: 9px; letter-spacing: 1.5px; }
  .header .exam { font-size: 9.5px; margin-top: 4px; color: #374151; font-weight: bold; }
  .top td { vertical-align: top; }
  .info td { padding: 2.5px 4px; font-size: 9.5px; }
  .info .lbl { color: #6b7280; width: 24%; }
  .info .val { font-weight: bold; }
  .photo { width: 26mm; height: 31mm; border: 1px solid #9ca3af; text-align: center; vertical-align: middle; color: #9ca3af; font-size: 8px; }
  .photo img { width: 26mm; height: 31mm; }
  .photo .ph { padding-top: 12mm; }
  .subjects { margin-top: 7px; }
  .subjects .head { font-size: 8px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 2px; }
  .subjects td { border: 1px solid #d1d5db; padding: 2px 4px; font-size: 8.5px; width: 33.3%; }
  .subjects .code { color: #6b7280; }
  .tag { font-size: 7px; color: #047857; }
  .routine-wrap { border-collapse: collapse; }
  .routine-wrap td.routine-col { width: 50%; vertical-align: top; border: none; padding: 0 2px; }
  .routine td.r-date, .routine td.r-time, .routine td.r-subj { border: 1px solid #d1d5db; padding: 1.5px 3px; font-size: 8px; width: auto; }
  .routine td.r-date { white-space: nowrap; font-weight: bold; color: #065f46; }
  .routine td.r-time { white-space: nowrap; color: #4b5563; }
  .routine .r-day { font-weight: normal; color: #6b7280; }
  .rules { margin-top: 6px; font-size: 7.8px; color: #4b5563; }
  .rules li { margin-left: 12px; margin-bottom: 1px; }
  .signs td { width: 50%; text-align: center; padding: 0 18px; }
  .signs .line { border-top: 1px solid #6b7280; padding-top: 3px; font-size: 8.5px; color: #374151; }
  .issued { font-size: 7px; color: #9ca3af; text-align: right; margin-top: 3px; }
@if ($mpdf)
  /* mPDF: fixed-height blocks in normal flow (mPDF keeps div styles; inside table cells it drops most) */
  .sheet { padding: 9mm 12mm 0; }
  .card { border: 1.5px solid #047857; border-radius: 6px; padding: 5mm 6mm 4mm; }
  .card .content { height: 100mm; overflow: hidden; }
  .card .foot { height: 13mm; }
  .cut { height: 10.5mm; border-bottom: 1px dashed #9ca3af; text-align: center; font-size: 7px; color: #9ca3af; margin-bottom: 10.5mm; }
@else
  /* dompdf: absolute boxes inside a fixed-size card */
  .sheet { padding-top: 9mm; }
  .card { position: relative; margin-left: 12mm; width: 186mm; height: 128mm; border: 1.5px solid #047857; border-radius: 6px; overflow: hidden; }
  .cut { height: 21mm; position: relative; margin-left: 12mm; width: 186mm; }
  .cut .line { position: absolute; top: 10mm; left: 0; width: 186mm; border-top: 1px dashed #9ca3af; }
  .cut .txt { position: absolute; top: 8.3mm; left: 81mm; width: 24mm; text-align: center; background: #fff; font-size: 7px; color: #9ca3af; }
  .wrap { position: absolute; top: 5mm; left: 6mm; width: 173mm; height: 118mm; }
  .bottom { position: absolute; top: 104mm; left: 0; width: 173mm; }
@endif
</style>
</head>
<body>
@php
  $isBatch = $group->kind === 'batch';
  $day = fn ($d) => $d->locale(app()->getLocale())->translatedFormat('d M Y');
  $dates = null;
  if ($exam->starts_on) {
      $dates = $day($exam->starts_on);
      if ($exam->ends_on && ! $exam->ends_on->eq($exam->starts_on)) $dates .= ' – ' . $day($exam->ends_on);
  }
  $examName = __($exam->name);
  $groupName = $isBatch ? $group->display_name : trim(__($group->classLevel?->name ?? 'Class') . ' – ' . $group->name . ($group->stream ? ' · ' . __(ucfirst($group->stream)) : '') . ($group->shift ? ' (' . __(ucfirst($group->shift) . ' shift') . ')' : ''));
@endphp
@foreach ($cards->chunk(2) as $pair)
<div class="sheet {{ $loop->last ? '' : 'page-break' }}">
  @foreach ($pair as $c)
    @php
      $body = view('cards.partials.admit-body', ['logo' => $logo ?? null] + compact('c', 'institution', 'address', 'phone', 'examName', 'exam', 'dates', 'isBatch', 'groupName'))->render();
      $signs = view('cards.partials.admit-signs', compact('isBatch', 'generated_at'))->render();
    @endphp
    @if ($mpdf)
      @unless ($loop->first)
        <div class="cut">{{ __('cut here') }}</div>
      @endunless
      <div class="card"><div class="content">{!! $body !!}</div><div class="foot">{!! $signs !!}</div></div>
    @else
      @unless ($loop->first)
        <div class="cut"><div class="line"></div><div class="txt">{{ __('cut here') }}</div></div>
      @endunless
      <div class="card">
        <div class="wrap">
          {!! $body !!}
          <div class="bottom">{!! $signs !!}</div>
        </div>
      </div>
    @endif
  @endforeach
</div>
@endforeach
</body>
</html>
