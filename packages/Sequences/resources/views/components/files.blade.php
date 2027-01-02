@use('Illuminate\Support\Number')
@props(['files', 'links', 'removable' => null])

@if ($files)
    <ul data-step-files {{ $attributes->class('flex flex-wrap gap-1.5') }}>
        @foreach ($files as $file)
            <li class="flex max-w-full min-w-0 items-center rounded-md border border-gray-200 text-xs dark:border-white/10">
                <a href="{{ $links->url($file['path']) }}" download data-step-file class="flex h-7 min-w-0 items-center gap-1.5 rounded-md px-2 font-medium text-gray-700 hover:bg-gray-950/5 focus-visible:outline-2 focus-visible:outline-primary-500 pointer-coarse:h-9 dark:text-gray-200 dark:hover:bg-white/10">
                    <x-filament::icon icon="lucide-paperclip" class="size-3.5 shrink-0 text-gray-500 dark:text-gray-400" />
                    <span class="truncate" title="{{ $file['name'] }}">{{ $file['name'] }}</span>
                    <span class="shrink-0 font-normal text-gray-500 dark:text-gray-400">{{ Number::fileSize($file['size']) }}</span>
                </a>
                @if ($removable)
                    <button type="button" class="sequence-tool" x-bind:hidden="preview" data-remove-file wire:click="removeFile('{{ $removable }}', '{{ $file['path'] }}')"
                        aria-label="{{ __('sequences::mail.compose.remove_file', ['name' => $file['name']]) }}" title="{{ __('sequences::mail.compose.remove_file', ['name' => $file['name']]) }}">
                        <x-filament::icon icon="lucide-x" />
                    </button>
                @endif
            </li>
        @endforeach
    </ul>
@endif
