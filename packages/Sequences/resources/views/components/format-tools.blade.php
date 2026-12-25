@foreach ([
    ['bold', 'lucide-bold', __('sequences::variables.bold'), "toggle('bold')"],
    ['italic', 'lucide-italic', __('sequences::variables.italic'), "toggle('italic')"],
    ['strike', 'lucide-strikethrough', __('sequences::mail.compose.strike'), "toggle('strike')"],
    ['link', 'lucide-link', __('sequences::mail.compose.link'), 'linking ? closeLink() : openLink()'],
    ['bulletList', 'lucide-list', __('sequences::mail.compose.bullets'), "toggleList('bulletList')"],
    ['orderedList', 'lucide-list-ordered', __('sequences::mail.compose.numbers'), "toggleList('orderedList')"],
] as [$name, $icon, $label, $press])
    <button type="button" class="sequence-tool" data-format="{{ $name }}" x-on:mousedown.prevent x-on:click="{{ $press }}"
        x-bind:aria-pressed="marks.{{ $name }} ? 'true' : 'false'" @if ($name === 'link') x-bind:aria-expanded="linking ? 'true' : 'false'" @endif
        aria-label="{{ $label }}" title="{{ $label }}">
        <x-filament::icon :icon="$icon" />
    </button>
@endforeach
