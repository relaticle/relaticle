<x-mail::message :reason="__('mail.footer.reason.account', ['company' => config('relaticle.company.name')])">
<x-slot:preheader>{{ __('mail.password_changed.preheader') }}</x-slot:preheader>
# {{ __('mail.password_changed.heading') }}

{{ __('mail.password_changed.body', ['email' => $email]) }}

@if ($waysIn !== [])
{{ __('mail.password_changed.ways_in') }}

@foreach ($waysIn as $kind => $names)
<p><strong>{{ $kind }}</strong><br>
{{ $names }}</p>

@endforeach
@endif
{{ __('mail.password_changed.warning') }}

<x-mail::button :url="$securityUrl">
{{ __('mail.password_changed.cta') }}
</x-mail::button>
</x-mail::message>
