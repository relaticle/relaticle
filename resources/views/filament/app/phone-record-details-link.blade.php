<button type="button" class="fi-phone-details-link" aria-haspopup="dialog" x-on:click="$dispatch('phone-details', $el)">
    {{ $canUpdate ? __('filament/record-page.phone.all_details') : __('filament/record-page.phone.read_details') }}
</button>
