{{-- The top bar says "Company" while this header is in view, and the record's name once it has scrolled away. --}}
<div class="fi-phone-record-header" x-data x-intersect:enter="document.documentElement.removeAttribute('data-record-named')" x-intersect:leave="document.documentElement.toggleAttribute('data-record-named', true)">
    {{ $chip }}
    @if ($line !== [])
        <p class="fi-phone-record-line">{{ implode(' · ', $line) }}</p>
    @endif
</div>
