<x-mail::message>
@if ($recipientName)
Dear {{ $recipientName }},
@endif

{!! nl2br(e($body)) !!}

Regards,<br>
**{{ $sender->name }}**<br>
{{ \App\Support\Institution::name() }}

<x-mail::subcopy>
This message was sent by {{ $sender->name }} through {{ \App\Support\Institution::name() }}. Replying will reach {{ $sender->email }} directly.
</x-mail::subcopy>
</x-mail::message>
