<x-mail::message>
Hi {{ $recipientName }},

**{{ $title }}**

@if ($body)
{{ $body }}
@endif

@if ($url)
<x-mail::button :url="$url">
Open in {{ config('app.name') }}
</x-mail::button>
@endif

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
