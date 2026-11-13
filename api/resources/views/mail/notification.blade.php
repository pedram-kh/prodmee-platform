<x-mail::message>
{{ $line }}

<x-mail::button :url="$url">
{{ __('notifications.mail.button') }}
</x-mail::button>

{{ __('notifications.mail.footer') }}
</x-mail::message>
