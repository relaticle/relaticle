@php
    $heading = match (true) {
        $workspace === null => __('sequences::work.unsubscribe_invalid'),
        $done => __('sequences::work.unsubscribe_done_heading'),
        default => __('sequences::work.unsubscribe_heading', ['workspace' => $workspace->name]),
    };
@endphp

<x-layouts::invitation :title="$heading" data-unsubscribe>
    <x-slot:icon>
        @if ($workspace === null)
            <x-workspaces.invitation-icon icon="lucide-link-2-off" />
        @elseif ($done)
            <x-workspaces.invitation-icon icon="lucide-check" color="success" />
        @else
            <x-workspaces.invitation-icon :src="$workspace->getFilamentAvatarUrl()" />
        @endif
    </x-slot:icon>

    <x-slot:heading>{{ $heading }}</x-slot:heading>

    <x-slot:description>
        @if ($workspace === null)
            {{ __('sequences::work.unsubscribe_invalid_body') }}
        @elseif ($done)
            {{ __('sequences::work.unsubscribe_done_body', ['workspace' => $workspace->name]) }}
        @else
            {{ __('sequences::work.unsubscribe_body') }}
        @endif
    </x-slot:description>

    @if ($workspace !== null)
        <x-slot:details>
            <x-workspaces.invitation-identity :label="__('sequences::suppressions.address')" :value="$address" />
        </x-slot:details>
    @endif

    @if ($workspace !== null && ! $done)
        <x-slot:actions>
            <form
                id="unsubscribe"
                method="POST"
                action="{{ url()->current() }}"
                x-data
                x-on:submit="$dispatch('form-processing-started', { message: @js(__('sequences::work.unsubscribe_confirm')) })"
            >
                <x-filament::button type="submit" form="unsubscribe" class="w-full justify-center" data-confirm-unsubscribe>
                    {{ __('sequences::work.unsubscribe_confirm') }}
                </x-filament::button>
            </form>
        </x-slot:actions>
    @endif
</x-layouts::invitation>
