@props(['area'])

@php
    $url = e(\Relaticle\Documentation\Support\DocUrl::llmsTxt($area));
@endphp

<p class="sr-only">{!! __('cloud::docs.agent_index', ['url' => "<a href=\"{$url}\" tabindex=\"-1\">{$url}</a>"]) !!}</p>
