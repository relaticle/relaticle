@if ($canStar)
    <button
        type="button"
        wire:click="mountAction('toggleFavorite', {}, {{ \Illuminate\Support\Js::from($mount) }})"
        aria-pressed="{{ $isStarred ? 'true' : 'false' }}"
        aria-label="{{ $isStarred ? __('favorites.actions.remove') : __('favorites.actions.add') }}"
        class="fi-phone-bar-btn"
    >
        <x-filament::icon icon="lucide-star" :class="$isStarred ? 'fill-warning-400 text-warning-500' : ''" />
    </button>
@endif

<button
    type="button"
    x-data
    x-on:click="openPhoneSheet('.fi-record-rail-actions .fi-dropdown', $el)"
    aria-haspopup="menu"
    aria-label="{{ __('filament/record-page.phone.more') }}"
    class="fi-phone-bar-btn"
>
    <x-filament::icon icon="lucide-ellipsis" />
</button>
