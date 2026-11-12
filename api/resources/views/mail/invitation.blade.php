<x-mail::message>
{{ __('invitations.mail.intro', ['inviter' => $inviterName, 'company' => $companyName, 'role' => $roleLabel]) }}

<x-mail::button :url="$url">
{{ __('invitations.mail.button') }}
</x-mail::button>

{{ __('invitations.mail.how') }}

{{ __('invitations.mail.expires', ['date' => $expiresOn]) }}

{{ __('invitations.mail.ignore') }}

{{ config('app.name') }}
</x-mail::message>
