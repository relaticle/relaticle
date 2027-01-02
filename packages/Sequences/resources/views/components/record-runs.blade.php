<div @class(['min-w-0 space-y-3', 'max-sm:pt-1 max-sm:pb-3' => ! isset($taskId)])
    @isset($taskId)
        x-on:step-updated="
            const changes = $event.detail.task;
            const form = $wire.mountedActions[{{ $actionIndex }}].data;
            if (changes.assignees) {
                const picker = document.getElementById('mountedActionSchema{{ $actionIndex }}.assignees')?.closest('.fi-linked-records');
                if (picker) Alpine.$data(picker).remember(changes.assignees);
                form.assignees = changes.assignees.map(member => member.value);
            }
            for (const field of ['status', 'due_date']) {
                if (field in changes) form.custom_attributes[field] = changes[field];
            }
        "
    @endisset
>
    @foreach ($ids as $id)
        <div wire:key="run-{{ $id }}" class="sequence-card p-3 sm:p-4">
            <livewire:sequences.step-controls :enrollment-id="$id" :task-id="$taskId ?? null" :record-id="$recordId ?? null" :key="($taskId ?? 'record').'-'.$id" />
        </div>
    @endforeach
    @foreach ($hidden ?? [] as $owner)
        <p data-hidden-run class="sequence-card flex items-start gap-1.5 p-3 text-sm wrap-anywhere sm:p-4">
            <x-filament::icon icon="lucide-send-horizontal" class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
            {{ __('sequences::library.hidden_run', ['owner' => $owner]) }}
        </p>
    @endforeach
</div>
