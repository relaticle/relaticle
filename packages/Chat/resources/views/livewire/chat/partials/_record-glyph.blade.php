{{-- The record glyph for the Alpine scope var `action`, drawn from the same
     path table the chips and block headers use. $class sizes and colours it, and $type
     is the Alpine expression for its record type. --}}
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="{{ $class }}" aria-hidden="true">
    <path stroke-linecap="round" stroke-linejoin="round" :d="window.ChatModules.recordChipIcon({{ $type ?? 'recordType(action)' }})"></path>
</svg>
