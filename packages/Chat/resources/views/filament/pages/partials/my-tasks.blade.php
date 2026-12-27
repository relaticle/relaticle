@php
    /** @var \Illuminate\Support\Collection<int, \Relaticle\Chat\Data\MyTaskItem> $myTasks */
    $myTasks = $this->myTasks;
    $count = $myTasks->count();
    $canComplete = $this->canCompleteTasks;
    $canEdit = $this->canEditTasks;
@endphp

<div class="mt-14 max-sm:mt-4">
    <div class="mb-3 flex items-center justify-between max-sm:mb-1">
        <h2 class="fi-home-heading flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">
            <x-filament::icon :icon="\App\Enums\CrmEntity::Task->icon()" class="size-4 shrink-0 text-gray-400 max-sm:hidden dark:text-gray-500" />
            <span>{{ __('filament/pages/dashboard.tasks.heading') }}</span>
            <span class="tabular-nums text-gray-400 dark:text-gray-500">{{ $count }}</span>
        </h2>
        <div class="flex items-center gap-3 max-sm:-me-3 max-sm:gap-0 max-sm:[&_.fi-icon-btn]:m-0 max-sm:[&_.fi-icon-btn]:size-11">
            <a
                href="{{ $this->getTasksIndexUrl() }}"
                class="rounded-sm text-xs text-gray-500 max-sm:flex max-sm:min-h-11 max-sm:items-center max-sm:px-3 max-sm:text-sm transition hover:text-gray-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:text-gray-400 dark:hover:text-white"
            >
                {{ __('filament/pages/dashboard.tasks.view_all') }}
            </a>
            @if($count > 0)
                {{ $this->createTaskHeaderAction }}
            @endif
        </div>
    </div>

    @if($count === 0)
        <div class="rounded-chat-block border border-dashed border-[var(--surface-block-border)] px-6 py-10 text-center max-sm:py-5">
            <p class="text-sm font-medium text-gray-900 dark:text-white">
                {{ __('filament/pages/dashboard.tasks.empty.title') }}
            </p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                {{ __('filament/pages/dashboard.tasks.empty.description') }}
            </p>
            <div class="mt-4 flex justify-center">
                {{ $this->createTaskAction }}
            </div>
        </div>
    @else
        {{-- Solid block tier: the list is the page's primary object, and the
             translucent card wash let the canvas gradient read through it. --}}
        <ul class="chat-block divide-y divide-[var(--border-subtle)]">
            @foreach($myTasks as $task)
                @php
                    $dateClass = match ($task->severity) {
                        'overdue', 'today' => 'text-red-600 dark:text-red-400',
                        default => 'text-gray-500 dark:text-gray-400',
                    };
                @endphp
                {{-- Completing a row is optimistic: the tick fills at once, the
                     row collapses, and the server write fires as it finishes. A
                     timer, not transitionend, so reduced motion still completes. --}}
                <li
                    wire:key="my-task-{{ $task->id }}"
                    data-testid="my-task-row"
                    data-severity="{{ $task->severity ?? 'none' }}"
                    x-data="{ checked: false }"
                    :class="checked ? 'grid-rows-[0fr] opacity-0' : 'grid-rows-[1fr] opacity-100'"
                    class="grid transition-all delay-150 duration-300 ease-out motion-reduce:transition-none"
                >
                    <div class="flex items-center gap-3 overflow-hidden pl-4 transition max-sm:min-h-13 hover:bg-[var(--surface-row-hover-bg)]">
                        @if($canComplete)
                            <button
                                type="button"
                                role="checkbox"
                                aria-checked="false"
                                :aria-checked="checked"
                                :disabled="checked"
                                x-on:click="checked = true; setTimeout(() => $wire.completeTask(@js($task->id)).catch(() => checked = false), 450)"
                                title="{{ __('filament/pages/dashboard.tasks.complete') }}"
                                aria-label="{{ __('filament/pages/dashboard.tasks.complete') }}"
                                class="relative flex size-4 flex-shrink-0 items-center justify-center rounded-full border max-sm:size-6 max-sm:after:absolute max-sm:after:-inset-2.5 transition duration-200 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
                                :class="checked
                                    ? 'border-primary-600 bg-primary-600 dark:border-primary-500 dark:bg-primary-500'
                                    : 'border-gray-400 hover:border-primary-500 dark:border-gray-500 dark:hover:border-primary-400'"
                            >
                                <span
                                    class="transition duration-200 motion-reduce:transition-none"
                                    :class="checked ? 'scale-100 opacity-100' : 'scale-50 opacity-0'"
                                >
                                    <x-lucide-check class="size-3 text-white" />
                                </span>
                            </button>
                        @endif
                        <a
                            href="{{ $task->editUrl }}"
                            @if($canEdit)
                                x-on:click="if (! ($event.metaKey || $event.ctrlKey || $event.shiftKey || $event.altKey)) { $event.preventDefault(); $wire.mountAction('editTask', { task: @js($task->id) }) }"
                            @endif
                            class="flex min-w-0 flex-1 items-center gap-3 py-3 pr-4 max-sm:py-2 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500"
                        >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-sm transition duration-200 motion-reduce:transition-none max-sm:text-base/6"
                                    :class="checked ? 'text-gray-400 line-through dark:text-gray-500' : 'text-gray-900 dark:text-white'"
                                    title="{{ $task->title }}"
                                >{{ $task->title }}</span>
                                @if (filled($task->companyName))
                                    <span class="block truncate text-sm text-gray-500 sm:hidden dark:text-gray-400">{{ $task->companyName }}</span>
                                @endif
                            </span>
                            @if($task->dueAt)
                                <time
                                    datetime="{{ $task->dueAt->toDateString() }}"
                                    title="{{ $task->dueAt->isoFormat('LL') }}"
                                    class="shrink-0 whitespace-nowrap text-xs tabular-nums max-sm:text-sm {{ $dateClass }}"
                                >{{ $task->dueAt->isoFormat($task->dueAt->isSameYear(now($task->dueAt->timezone)) ? __('formats.iso.date_without_year') : 'll') }}</time>
                            @endif
                        </a>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
