<x-mail::message>
{{ __('auth.mail.intro') }}

<x-mail::panel>
# {{ $code }}
</x-mail::panel>

{{ __('auth.mail.expires', ['minutes' => $ttlMinutes]) }}

{{ __('auth.mail.ignore') }}

{{ config('app.name') }}
</x-mail::message>
