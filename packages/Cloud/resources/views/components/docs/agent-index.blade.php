@props(['area', 'lang' => null])

@php
    $url = e(\Relaticle\Documentation\Support\DocUrl::llmsTxt($area));
@endphp

<p class="sr-only"@if($lang) lang="{{ $lang }}"@endif>{!! __('cloud::docs.agent_index', ['url' => "<a href=\"{$url}\" tabindex=\"-1\">{$url}</a>"]) !!}</p>
