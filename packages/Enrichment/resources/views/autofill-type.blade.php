<span class="fi-autofill-type">
    {{ svg($type->icon(), 'fi-autofill-type-icon') }}
    <span class="fi-autofill-type-text">
        <span class="fi-autofill-type-label">{{ $type->label() }}</span>
        <span class="fi-autofill-type-description">{{ $type->description() }}</span>
    </span>
    {{ svg('lucide-check', 'fi-menu-check fi-autofill-type-check') }}
</span>
