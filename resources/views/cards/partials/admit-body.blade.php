<div class="header">
  @if (! empty($logo))<div class="logo"><img src="{{ $logo }}" alt="" style="height: 10mm"></div>@endif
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

@php
  $hasRoutine = collect($c['subjects'])->contains(fn ($s) => ! empty($s['date']));
  $locale = app()->getLocale();
  // "10:00 AM"; in Bangla "সকাল 10:00" (the bn locale's own AM/PM words read oddly for exam times)
  $clock = function ($t) use ($locale) {
      if (! $t) return '';
      $time = \Illuminate\Support\Carbon::createFromFormat('H:i', $t);
      if ($locale !== 'bn') return $time->format('g:i A');
      $part = match (true) { $time->hour < 12 => 'সকাল', $time->hour < 15 => 'দুপুর', $time->hour < 18 => 'বিকাল', default => 'সন্ধ্যা' };
      return $part . ' ' . $time->format('g:i');
  };
@endphp
@if ($hasRoutine)
  {{-- Exam routine: two columns of date · time · subject, in date order --}}
  <div class="subjects routine">
    <div class="head">{{ __('Exam routine') }}</div>
    @php $half = (int) ceil(count($c['subjects']) / 2); @endphp
    <table class="routine-wrap">
      <tr>
        @foreach (array_chunk($c['subjects'], max(1, $half)) as $col)
          <td class="routine-col">
            <table>
              @foreach ($col as $s)
                <tr>
                  <td class="r-date">@if ($s['date']){{ $s['date']->locale($locale)->translatedFormat('d M') }} <span class="r-day">({{ $s['date']->locale($locale)->translatedFormat('D') }})</span>@else — @endif</td>
                  <td class="r-time">@if ($s['start']){{ $clock($s['start']) }}@if ($s['end'])–{{ $clock($s['end']) }}@endif @endif</td>
                  <td class="r-subj">{{ __($s['name']) }} @if ($s['is_fourth'])<span class="tag">({{ __('4th') }})</span>@endif</td>
                </tr>
              @endforeach
            </table>
          </td>
        @endforeach
        @if (count($c['subjects']) <= 1)<td class="routine-col"></td>@endif
      </tr>
    </table>
  </div>
@elseif (count($c['subjects']))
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
