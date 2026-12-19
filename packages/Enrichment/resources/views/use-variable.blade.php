@php
    use Illuminate\Support\Js;
@endphp

<div
    data-use-variable
    x-data="{
        query: '',
        matches(row) {
            return row.dataset.variableName.includes(this.query.trim().toLowerCase())
        },
        picker() {
            return this.$el.closest('[data-use-variable]')
        },
        hasMatch() {
            return [...this.picker().querySelectorAll('[data-variable]')].some((row) => this.matches(row))
        },
        rows() {
            return [...this.picker().querySelectorAll('[data-variable]')].filter((row) => row.offsetParent !== null)
        },
        insert(code) {
            const field = this.picker().closest('[data-field-wrapper]')?.querySelector('textarea')

            if (! field) {
                return
            }

            const token = '{'.repeat(2) + code + '}'.repeat(2)
            const start = field.selectionStart ?? field.value.length
            const end = field.selectionEnd ?? start

            field.value = field.value.slice(0, start) + token + field.value.slice(end)
            field.dispatchEvent(new Event('input', { bubbles: true }))
            this.query = ''

            setTimeout(() => {
                field.focus()
                field.setSelectionRange(start + token.length, start + token.length)
            })
        },
    }"
>
    <x-filament::dropdown placement="bottom-end" :max-height="'20rem'" width="xs">
        <x-slot name="trigger">
            <x-filament::link tag="button" type="button" color="gray" size="sm" icon="lucide-braces" data-use-variable-trigger>
                {{ __('enrichment::enrichment.autofill.use_variable') }}
            </x-filament::link>
        </x-slot>

        <label class="fi-ta-views-search" style="--menu-inset: var(--spacing)">
            <x-filament::icon icon="lucide-search" />
            <input
                type="search"
                x-model="query"
                x-on:search="query = $el.value"
                x-on:keydown.stop
                x-on:keydown.down.prevent="rows()[0]?.focus()"
                x-on:keydown.enter.prevent="rows()[0]?.click()"
                placeholder="{{ __('enrichment::enrichment.autofill.search_variables') }}"
                aria-label="{{ __('enrichment::enrichment.autofill.search_variables') }}"
            />
        </label>

        <x-filament::dropdown.list>
            @foreach ($variables as $code => $label)
                <x-filament::dropdown.list.item
                    color="gray"
                    data-variable="{{ $code }}"
                    data-variable-name="{{ mb_strtolower($label.' '.$code) }}"
                    x-show="matches($el)"
                    x-on:click="insert({{ Js::from($code) }})"
                >
                    {{ $label }}
                </x-filament::dropdown.list.item>
            @endforeach

            <p class="fi-menu-empty" x-show="! hasMatch()" x-cloak>
                {{ __('enrichment::enrichment.autofill.no_variables') }}
            </p>
        </x-filament::dropdown.list>
    </x-filament::dropdown>
</div>
