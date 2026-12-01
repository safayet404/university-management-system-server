<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  @page { margin: 0; }
  .sheet { padding-top: 9mm; }
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #1f2937; }
  .page-break { page-break-after: always; }
  .card { position: relative; margin-left: 12mm; width: 186mm; height: 128mm; border: 1.5px solid #047857; border-radius: 6px; overflow: hidden; }
  .cut { height: 21mm; position: relative; margin-left: 12mm; width: 186mm; }
  .cut .line { position: absolute; top: 10mm; left: 0; width: 186mm; border-top: 1px dashed #9ca3af; }
  .cut .txt { position: absolute; top: 8.3mm; left: 81mm; width: 24mm; text-align: center; background: #fff; font-size: 7px; color: #9ca3af; }
  .header { text-align: center; border-bottom: 2px solid #047857; padding-bottom: 6px; margin-bottom: 7px; }
  .header .name { font-size: 15px; font-weight: bold; color: #065f46; }
  .header .addr { font-size: 8px; color: #6b7280; margin-top: 1px; }
  .header .title { display: inline-block; margin-top: 4px; background: #047857; color: #fff; font-size: 10px; font-weight: bold; padding: 2px 14px; border-radius: 9px; letter-spacing: 1.5px; }
  .header .exam { font-size: 9.5px; margin-top: 4px; color: #374151; font-weight: bold; }
  table { width: 100%; border-collapse: collapse; }
  .top td { vertical-align: top; }
  .info td { padding: 2.5px 4px; font-size: 9.5px; }
  .info .lbl { color: #6b7280; width: 24%; }
  .info .val { font-weight: bold; }
  .photo { width: 26mm; height: 31mm; border: 1px solid #9ca3af; text-align: center; color: #9ca3af; font-size: 8px; }
  .photo img { width: 26mm; height: 31mm; }
  .photo .ph { padding-top: 12mm; }
  .subjects { margin-top: 7px; }
  .subjects .head { font-size: 8px; color: #6b7280; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 2px; }
  .subjects td { border: 1px solid #d1d5db; padding: 2px 4px; font-size: 8.5px; width: 33.3%; }
  .subjects .code { color: #6b7280; }
  .tag { font-size: 7px; color: #047857; }
  .rules { margin-top: 6px; font-size: 7.8px; color: #4b5563; }
  .rules li { margin-left: 12px; margin-bottom: 1px; }
  .signs td { width: 50%; text-align: center; padding: 0 18px; }
  .signs .line { border-top: 1px solid #6b7280; padding-top: 3px; font-size: 8.5px; color: #374151; }
  .wrap { position: absolute; top: 5mm; left: 6mm; width: 173mm; height: 118mm; }
  .bottom { position: absolute; top: 104mm; left: 0; width: 173mm; }
  .issued { font-size: 7px; color: #9ca3af; text-align: right; margin-top: 3px; }
</style>
</head>
<body>
@php
  $isBatch = $group->kind === 'batch';
  $dates = null;
  if ($exam->starts_on) {
      $dates = $exam->starts_on->format('d M Y');
      if ($exam->ends_on && ! $exam->ends_on->eq($exam->starts_on)) $dates .= ' – ' . $exam->ends_on->format('d M Y');
  }
@endphp
@foreach ($cards->chunk(2) as $pair)
<div class="sheet {{ $loop->last ? '' : 'page-break' }}">
  @foreach ($pair as $c)
    @unless ($loop->first)
      <div class="cut"><div class="line"></div><div class="txt">cut here</div></div>
    @endunless
    <div class="card">
      <div class="wrap">
        <div class="header">
          <div class="name">{{ $institution }}</div>
          @if ($address)<div class="addr">{{ $address }}@if ($phone) · {{ $phone }}@endif</div>@endif
          <div class="title">ADMIT CARD</div>
          <div class="exam">{{ $exam->name }}@unless (str_contains($exam->name, $exam->academic_year)) · {{ $exam->academic_year }}@endunless @if ($dates) · {{ $dates }}@endif</div>
        </div>

        <table class="top">
          <tr>
            <td>
              <table class="info">
                <tr><td class="lbl">Name</td><td class="val">{{ $c['name'] }}</td></tr>
                <tr><td class="lbl">Student ID</td><td class="val">{{ $c['student_id'] ?? '—' }}</td></tr>
                <tr><td class="lbl">{{ $isBatch ? 'Batch' : 'Class' }}</td><td class="val">{{ $group->display_name }}</td></tr>
                <tr><td class="lbl">Roll</td><td class="val" style="font-size: 12px">{{ $c['roll_number'] ?? '—' }}</td></tr>
              </table>
            </td>
            <td style="width: 28mm; text-align: right">
              <div class="photo">
                @if ($c['photo'])<img src="{{ $c['photo'] }}" alt="">@else<div class="ph">Photo</div>@endif
              </div>
            </td>
          </tr>
        </table>

        @if (count($c['subjects']))
          <div class="subjects">
            <div class="head">Subjects</div>
            <table>
              @foreach (array_chunk($c['subjects'], 3) as $row)
                <tr>
                  @foreach ($row as $s)
                    <td>@if ($s['code'])<span class="code">{{ $s['code'] }} · </span>@endif{{ $s['name'] }} @if ($s['is_fourth'])<span class="tag">(4th)</span>@endif</td>
                  @endforeach
                  @for ($k = count($row); $k < 3; $k++)<td></td>@endfor
                </tr>
              @endforeach
            </table>
          </div>
        @endif

        <ul class="rules">
          <li>Bring this admit card to every exam and show it when asked.</li>
          <li>Reach the exam hall at least 15 minutes before the exam starts.</li>
          <li>Mobile phones, notes and electronic devices are not allowed in the hall.</li>
        </ul>

        <div class="bottom">
          <table class="signs">
            <tr>
              <td><div class="line">{{ $isBatch ? 'Teacher' : 'Class Teacher' }}</div></td>
              <td><div class="line">{{ $isBatch ? 'Director' : 'Head Teacher' }}</div></td>
            </tr>
          </table>
          <div class="issued">Issued on {{ $generated_at }}</div>
        </div>
      </div>
    </div>
  @endforeach
</div>
@endforeach
</body>
</html>
