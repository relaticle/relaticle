@props(['nav' => [], 'currentPath' => null])

{{-- Deliberately not a <nav> itself: each call site wraps it in one, because
     the markdown response strips <nav> with a non-nesting regex. --}}
<div class="space-y-1 text-[13px]">
    @foreach($nav as $section)
        @php
            $holdsCurrent = $currentPath !== null && ($currentPath === $section['path'] || in_array($currentPath, array_column($section['links'], 'path'), true));
            $links = in_array($section['path'], array_column($section['links'], 'path'), true)
                ? $section['links']
                : [['title' => __('Overview'), 'url' => $section['url'], 'path' => $section['path']], ...$section['links']];
        @endphp
        <details data-nav-section="{{ $section['path'] }}" @if($holdsCurrent) open @endif class="group/section">
            <summary @class([
                'flex min-h-8 cursor-pointer list-none items-center gap-2 rounded-md px-1 py-1 font-display text-[13px] font-semibold tracking-tight transition-colors select-none [&::-webkit-details-marker]:hidden',
                'text-primary-600 dark:text-primary-400' => $currentPath === $section['path'],
                'text-gray-900 hover:text-primary-600 dark:text-white dark:hover:text-primary-400' => $currentPath !== $section['path'],
            ])>
                <x-cloud::docs.doc-icon :topic="$section['path']" class="size-4 shrink-0" />
                <span class="min-w-0 flex-1">{{ $section['title'] }}</span>
                <x-lucide-chevron-right class="size-3.5 shrink-0 text-gray-400 transition-transform group-open/section:rotate-90 dark:text-gray-500" />
            </summary>

            <ul class="mt-1 mb-4 space-y-px border-l border-gray-200 dark:border-white/10">
                @foreach($links as $link)
                    <li>
                        <a href="{{ $link['url'] }}"
                           @class([
                               '-ml-px block border-l py-1.5 pl-4 transition-colors',
                               'border-primary-500 font-medium text-primary-600 dark:border-primary-400 dark:text-primary-400' => $currentPath === $link['path'],
                               'border-transparent text-gray-600 hover:border-gray-300 hover:text-gray-900 dark:text-gray-400 dark:hover:border-white/25 dark:hover:text-white' => $currentPath !== $link['path'],
                           ])
                           @if($currentPath === $link['path']) aria-current="page" @endif>
                            {{ $link['title'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </details>
    @endforeach
</div>
