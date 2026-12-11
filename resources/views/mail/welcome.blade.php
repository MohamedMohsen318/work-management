<x-mail::message>
# {{ __('mail.greeting', ['name' => $user->name]) }}

{{ __('mail.welcome.line1') }}

<x-mail::button :url="route('login')">
{{ __('mail.welcome.cta') }}
</x-mail::button>
</x-mail::message>
