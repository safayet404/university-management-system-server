<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  @page { margin: 0; }
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: DejaVu Sans, sans-serif; color: #1f2937; }
  .sheet { position: relative; width: 210mm; height: 296mm; }
  .page-break { page-break-after: always; }
  /* CR80 card: 85.6 × 54 mm */
  .card { position: absolute; width: 85.6mm; height: 54mm; border: 0.3mm solid #9ca3af; border-radius: 3mm; overflow: hidden; background: #fff; }
  .band { position: absolute; top: 0; left: 0; width: 85.6mm; height: 11.5mm; background: #047857; color: #fff; text-align: center; padding-top: 1.6mm; }
  .band .name { font-size: 8.5px; font-weight: bold; line-height: 1.2; }
  .band .sub { font-size: 5.6px; letter-spacing: 1.2px; margin-top: 0.6mm; color: #d1fae5; }
  .photo { position: absolute; top: 14mm; left: 3.5mm; width: 19mm; height: 23mm; border: 0.3mm solid #9ca3af; text-align: center; color: #9ca3af; font-size: 6px; }
  .photo img { width: 19mm; height: 23mm; }
  .photo .ph { padding-top: 9.5mm; }
  .info { position: absolute; top: 13.2mm; left: 25mm; width: 58mm; }
  .info .who { font-size: 8px; font-weight: bold; color: #065f46; line-height: 1.2; margin-bottom: 1mm; height: 7mm; overflow: hidden; }
  .info table { width: 100%; border-collapse: collapse; }
  .info td { font-size: 6.3px; padding: 0.35mm 0; vertical-align: top; }
  .info .lbl { color: #6b7280; width: 17mm; }
  .info .val { font-weight: bold; }
  .sign { position: absolute; top: 39mm; right: 4mm; width: 22mm; text-align: center; border-top: 0.25mm solid #6b7280; padding-top: 0.5mm; font-size: 5.5px; color: #374151; }
  .foot { position: absolute; bottom: 0; left: 0; width: 85.6mm; height: 6mm; background: #ecfdf5; border-top: 0.3mm solid #a7f3d0; padding: 1.3mm 3.5mm 0; font-size: 5.8px; color: #065f46; }
  .foot .right { position: absolute; right: 3.5mm; top: 1.3mm; color: #6b7280; }
</style>
</head>
<body>
@php
  $isBatch = $group->kind === 'batch';
  $left = [16.4, 108.0];
@endphp
@foreach ($pages as $cards)
<div class="sheet {{ $loop->last ? '' : 'page-break' }}">
  @foreach ($cards->values() as $i => $c)
    @php $x = $left[$i % 2]; $y = 7.5 + intdiv($i, 2) * 57; @endphp
    <div class="card" style="left: {{ $x }}mm; top: {{ $y }}mm">
      <div class="band">
        <div class="name">{{ \Illuminate\Support\Str::limit($institution, 48) }}</div>
        <div class="sub">STUDENT ID CARD</div>
      </div>
      <div class="photo">
        @if ($c['photo'])<img src="{{ $c['photo'] }}" alt="">@else<div class="ph">Photo</div>@endif
      </div>
      <div class="info">
        <div class="who">{{ $c['name'] }}</div>
        <table>
          <tr><td class="lbl">Student ID</td><td class="val">{{ $c['student_id'] ?? '—' }}</td></tr>
          <tr><td class="lbl">{{ $isBatch ? 'Batch' : 'Class' }}</td><td class="val">{{ \Illuminate\Support\Str::limit($group->display_name, 34) }}</td></tr>
          <tr><td class="lbl">Roll</td><td class="val">{{ $c['roll_number'] ?? '—' }}</td></tr>
          @if ($c['blood_group'])<tr><td class="lbl">Blood group</td><td class="val" style="color: #b91c1c">{{ $c['blood_group'] }}</td></tr>@endif
          @if ($c['guardian_phone'])<tr><td class="lbl">Guardian</td><td class="val">{{ $c['guardian_phone'] }}</td></tr>@endif
        </table>
      </div>
      <div class="sign">{{ $isBatch ? 'Director' : 'Head Teacher' }}</div>
      <div class="foot">
        @if ($valid_till)Valid till {{ $valid_till }}@else{{ $group->academic_year }}@endif
        @if ($phone)<span class="right">{{ $phone }}</span>@endif
      </div>
    </div>
  @endforeach
</div>
@endforeach
</body>
</html>
