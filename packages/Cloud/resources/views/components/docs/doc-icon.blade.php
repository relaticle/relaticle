@props(['topic', 'class' => 'h-5 w-5'])

@php
    /**
     * Keyed by the content path a category or page already owns, so a new
     * section picks up the fallback instead of rendering nothing.
     */
    $icon = match ((string) $topic) {
        'help/getting-started' => 'lucide-rocket',
        'help/import' => 'lucide-upload',
        'help/ai-assistant' => 'lucide-sparkles',
        'help/email-and-calendar' => 'lucide-mail',
        'help/custom-attributes' => 'lucide-sliders-horizontal',
        'help/records' => 'lucide-rows-3',
        'help/tasks-and-notes' => 'lucide-list-checks',
        'help/sequences' => 'lucide-send-horizontal',
        'help/workspace' => 'lucide-users',
        'docs/self-hosting' => 'lucide-server',
        'docs/rest-api' => 'lucide-braces',
        'docs/mcp' => 'lucide-cpu',
        'docs/contributing' => 'lucide-git-pull-request',
        'api-reference' => 'lucide-square-terminal',
        default => 'lucide-book-open',
    };
@endphp

<x-dynamic-component :component="$icon" {{ $attributes->class($class) }} />
