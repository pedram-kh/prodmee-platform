<x-mail::message>
@if ($code !== null)
{{ __('auth.signup_mail.intro') }}

<x-mail::panel>
# {{ $code }}
</x-mail::panel>

{{ __('auth.mail.expires', ['minutes' => $ttlMinutes]) }}
@else
{{ __('auth.signup_mail.existing') }}
@endif

{{ __('auth.mail.ignore') }}

{{ config('app.name') }}
</x-mail::message>
