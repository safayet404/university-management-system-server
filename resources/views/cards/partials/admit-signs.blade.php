<table class="signs">
  <tr>
    <td><div class="line">{{ $isBatch ? __('Teacher') : __('Class Teacher') }}</div></td>
    <td><div class="line">{{ $isBatch ? __('Director') : __('Head Teacher') }}</div></td>
  </tr>
</table>
<div class="issued">{{ __('Issued on :date', ['date' => $generated_at]) }}</div>
