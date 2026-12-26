<x-filament::input.select data-choose-version :aria-label="__('sequences::enroll.sequence')" x-on:change="switchVersion($el)">
    @if (! $sequences->contains('published_version_id', $versionId))
        <option value="" selected disabled>{{ __('sequences::enroll.choose') }}</option>
    @endif
    @foreach ($sequences as $sequence)
        <option wire:key="version-{{ $sequence->id }}" value="{{ $sequence->published_version_id }}" @selected($sequence->published_version_id === $versionId)>
            {{ $sequence->name }}{{ $sequence->enabled ? '' : ' · '.__('sequences::editor.off') }}
        </option>
    @endforeach
</x-filament::input.select>
