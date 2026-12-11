<x-mail::message>
# {{ $heading }}

@if ($body)
{{ $body }}
@endif

@if (! empty($data['url']))
<x-mail::button :url="$data['url']">
{{ __('mail.open', ['app' => config('app.name')]) }}
</x-mail::button>
@endif

@if (! empty($data['reference']))
**{{ $data['reference'] }}** — {{ $data['ref_title'] ?? '' }}
@endif

<small>{{ __('mail.footer') }}</small>
</x-mail::message>
