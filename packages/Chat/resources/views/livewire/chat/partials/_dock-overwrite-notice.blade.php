{{-- A warning on one line of a proposal. Expects: $notice, $class. Optional: $noticeKind, $noticeUrl. --}}
<p
    @class([
        'chat-notice chat-notice-warning leading-5',
        $class,
    ])
    role="status"
    data-proposal-{{ $noticeKind ?? 'overwrite' }}-notice
>
    <x-lucide-triangle-exclamation-point class="mt-0.5" aria-hidden="true" />
    <span>
        {{ $notice }}
        @isset($noticeUrl)
            <a href="{{ $noticeUrl }}" target="_blank" rel="noopener" class="font-medium underline underline-offset-2">{{ __('Open it') }}</a>
        @endisset
    </span>
</p>
