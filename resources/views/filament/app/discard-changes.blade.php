<dialog id="discard-changes" class="fi-discard" aria-labelledby="discard-changes-title">
    <form method="dialog">
        <h2 id="discard-changes-title">{{ __('filament/panel.phone.discard_title') }}</h2>
        <p>{{ __('filament/panel.phone.discard_body') }}</p>
        <x-filament::button type="submit" value="keep" autofocus>{{ __('filament/panel.phone.discard_keep') }}</x-filament::button>
        <x-filament::button type="submit" value="discard" color="danger" outlined>{{ __('filament/panel.phone.discard') }}</x-filament::button>
    </form>
</dialog>
