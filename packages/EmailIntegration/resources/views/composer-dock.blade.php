{{-- On a phone or tablet an open email follows you from page to page. The page it lands on is read from here,
     because a kept composer was mounted for another one. The workspace in the name stops it crossing over. --}}
<div hidden data-composer-page="{{ json_encode([$pageTo, $pageRecordType, $pageRecordId]) }}"></div>

<div
    x-persist="email-composer-{{ $workspaceId }}"
    x-data
    x-on:livewire:navigating.document="window.matchMedia('(width >= 64rem)').matches && $el.removeAttribute('x-persist')"
>
    @livewire('email-integration.composer', ['pageTo' => $pageTo, 'pageRecordType' => $pageRecordType, 'pageRecordId' => $pageRecordId], key('email-composer-'.$pageRecordId.'-'.$pageTo))
</div>
