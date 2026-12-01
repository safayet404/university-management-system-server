<div class="header">
  <div class="name">{{ $institution }}</div>
  @if ($address)<div class="addr">{{ $address }}@if ($phone) · {{ $phone }}@endif</div>@endif
  <div class="title">{{ __('ADMIT CARD') }}</div>
  <div class="exam">{{ $examName }}@unless (str_contains($exam->name, $exam->academic_year)) · {{ $exam->academic_year }}@endunless @if ($dates) · {{ $dates }}@endif</div>
</div>

<table class="top">
  <tr>
    <td>
      <table class="info">
        <tr><td class="lbl">{{ __('Name') }}</td><td class="val">{{ $c['name'] }}</td></tr>
        <tr><td class="lbl">{{ __('Student ID') }}</td><td class="val">{{ $c['student_id'] ?? '—' }}</td></tr>
        <tr><td class="lbl">{{ $isBatch ? __('Batch') : __('Class') }}</td><td class="val">{{ $groupName }}</td></tr>
        <tr><td class="lbl">{{ __('Roll') }}</td><td class="val" style="font-size: 12px">{{ $c['roll_number'] ?? '—' }}</td></tr>
      </table>
    </td>
    <td style="width: 28mm; text-align: right">
      <table style="width: 26mm"><tr><td class="photo">@if ($c['photo'])<img src="{{ $c['photo'] }}" alt="">@else{{ __('Photo') }}@endif</td></tr></table>
    </td>
  </tr>
</table>

@if (count($c['subjects']))
  <div class="subjects">
    <div class="head">{{ __('Subjects') }}</div>
    <table>
      @foreach (array_chunk($c['subjects'], 3) as $row)
        <tr>
          @foreach ($row as $s)
            <td>@if ($s['code'])<span class="code">{{ $s['code'] }} · </span>@endif{{ __($s['name']) }} @if ($s['is_fourth'])<span class="tag">({{ __('4th') }})</span>@endif</td>
          @endforeach
          @for ($k = count($row); $k < 3; $k++)<td></td>@endfor
        </tr>
      @endforeach
    </table>
  </div>
@endif

<ul class="rules">
  <li>{{ __('Bring this admit card to every exam and show it when asked.') }}</li>
  <li>{{ __('Reach the exam hall at least 15 minutes before the exam starts.') }}</li>
  <li>{{ __('Mobile phones, notes and electronic devices are not allowed in the hall.') }}</li>
</ul>
