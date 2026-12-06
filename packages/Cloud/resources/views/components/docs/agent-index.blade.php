@props(['area', 'lang' => null])

@php
    $url = e(\Relaticle\Documentation\Support\DocUrl::llmsTxt($area));
@endphp

{{-- First in main so agents find it early; aria-hidden keeps screen readers from hearing it before every title. --}}
@push('docs-agent-index')
<p class="sr-only" aria-hidden="true"@if($lang) lang="{{ $lang }}"@endif>{!! __('cloud::docs.agent_index', ['url' => "<a href=\"{$url}\" tabindex=\"-1\">{$url}</a>"]) !!}</p>
@endpush
