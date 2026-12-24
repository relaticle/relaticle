<x-mail::message :reason="__('mail.footer.reason.account', ['company' => config('relaticle.company.name')])">
<x-slot:preheader>{{ __("{$copy}.preheader") }}</x-slot:preheader>
# {{ __("{$copy}.heading", ['provider' => $provider]) }}

<p>{{ __("{$copy}.body", ['account' => $account]) }}</p>

{{ __("{$copy}.warning") }}

<x-mail::button :url="$securityUrl">
{{ __("{$copy}.cta") }}
</x-mail::button>
</x-mail::message>
