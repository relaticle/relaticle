<section class="fi-phone-next-task" x-data="{ checked: false }">
    <h3 class="fi-phone-next-task-title">{{ __('filament/record-page.phone.next_task') }}</h3>

    <div class="fi-record-overview-card" x-bind:class="checked && 'opacity-50'">
        @if ($task['canUpdate'])
            <button
                type="button"
                role="checkbox"
                class="fi-phone-tick"
                x-bind:aria-checked="checked.toString()"
                x-bind:disabled="checked"
                x-on:click="checked = true; $wire.completeTask({{ \Illuminate\Support\Js::from($task['id']) }}).then(() => checked = false, () => checked = false)"
                aria-label="{{ __('filament/record-page.phone.complete', ['name' => $task['title']]) }}"
            >
                <span><x-filament::icon icon="lucide-check" /></span>
            </button>
        @endif
        <button type="button" class="fi-phone-next-task-open" x-on:click="{{ $open }}">
            <span class="min-w-0 flex-1">
                <span class="line-clamp-2 text-base/6 font-medium text-gray-950 dark:text-white">{{ $task['title'] }}</span>
                @if ($task['assignee'])
                    <span class="block truncate text-sm/5 text-gray-500 dark:text-gray-400">{{ $task['assignee']->name }}</span>
                @endif
            </span>
            @if ($due)
                <span @class(['fi-record-due', "fi-record-due-{$due['tone']}"])>{{ $due['label'] }}</span>
            @endif
        </button>
    </div>
</section>
