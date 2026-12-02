@props(['thread', 'bodies', 'expanded', 'replyTarget', 'email'])

@php
    $authUser = auth()->user();
    $decode = fn (?string $text): string => html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $isCollapsed = fn ($message): bool => ! $bodies->has($message->getKey()) && ! in_array($message->getKey(), $expanded, true);
    $segments = $thread->chunkWhile(fn ($message, $key, $chunk): bool => $isCollapsed($message) === $isCollapsed($chunk->last()));
@endphp

<div class="flex flex-col">
    @foreach ($segments as $segment)
        @if ($isCollapsed($segment->first()))
            <div
                wire:key="thread-collapsed-{{ $segment->first()->getKey() }}"
                x-data="{ open: @js($segment->count() < 2) }"
                class="border-b border-gray-100 dark:border-white/5"
            >
                <div x-show="! open" class="relative flex justify-center px-4 py-3 sm:px-6">
                    <div class="absolute inset-x-4 top-1/2 border-t border-gray-200 sm:inset-x-6 dark:border-white/10" aria-hidden="true"></div>
                    <button
                        type="button"
                        data-thread-earlier
                        x-on:click="open = true"
                        class="relative rounded-full bg-white px-3 py-1 text-xs text-gray-500 ring-1 ring-gray-200 outline-none transition hover:text-gray-800 focus-visible:ring-2 focus-visible:ring-primary-500 dark:bg-gray-900 dark:text-gray-400 dark:ring-white/10 dark:hover:text-gray-200"
                    >
                        {{ trans_choice('filament/pages/email-inbox.drawer.earlier_messages', $segment->count(), ['count' => $segment->count()]) }}
                    </button>
                </div>

                <div x-show="open" @unless ($segment->count() < 2) x-cloak @endunless class="flex flex-col divide-y divide-gray-100 dark:divide-white/5">
                    @foreach ($segment as $message)
                        @php
                            $from = $message->fromParticipant();
                            $snippet = $authUser->can('viewBody', $message) ? trim($decode($message->snippet)) : '';
                            $sentAt = $message->sent_at;
                        @endphp

                        <button
                            type="button"
                            wire:key="thread-row-{{ $message->getKey() }}"
                            wire:click="expandMessage('{{ $message->getKey() }}')"
                            class="flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm transition-colors hover:bg-gray-50 sm:px-6 dark:hover:bg-white/5"
                        >
                            <span class="w-32 shrink-0 truncate font-medium text-gray-800 dark:text-gray-200">
                                {{ $from?->name ?: $from?->email_address ?: __('filament/pages/email-inbox.reader.unknown_sender') }}
                            </span>
                            <span class="min-w-0 flex-1 truncate text-gray-500 dark:text-gray-400">{{ $snippet }}</span>
                            @if ($sentAt !== null)
                                <time datetime="{{ $sentAt->toIso8601String() }}" title="{{ \Relaticle\EmailIntegration\Support\EmailTimestamp::full($sentAt) }}" class="shrink-0 whitespace-nowrap text-xs tabular-nums text-gray-500 dark:text-gray-400">
                                    {{ \Relaticle\EmailIntegration\Support\EmailTimestamp::short($sentAt) }}
                                </time>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>

            @if ($replyTarget !== null && $segment->contains(fn ($message): bool => $replyTarget->is($message)))
                @livewire('email-integration.composer', ['dock' => 'inline'], key('inline-reply-composer-'.$email->getKey()))
            @endif
        @else
            @foreach ($segment as $message)
                @if ($bodies->has($message->getKey()))
                    <div wire:key="thread-message-{{ $message->getKey() }}" data-thread-message="{{ $message->getKey() }}" class="border-b border-gray-100 last:border-b-0 dark:border-white/5">
                        <x-email-integration::email-view :record="$bodies->get($message->getKey())" threaded :shortcuts="$replyTarget?->is($message) ?? false" />
                    </div>
                @else
                    <div wire:key="thread-message-{{ $message->getKey() }}" data-thread-message="{{ $message->getKey() }}" class="border-b border-gray-100 last:border-b-0 dark:border-white/5">
                        <x-email-integration::reader-gate :email="$message" />
                    </div>
                @endif

                @if ($replyTarget?->is($message))
                    @livewire('email-integration.composer', ['dock' => 'inline'], key('inline-reply-composer-'.$email->getKey()))
                @endif
            @endforeach
        @endif
    @endforeach
</div>
