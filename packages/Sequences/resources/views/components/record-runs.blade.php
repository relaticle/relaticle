<div class="space-y-3"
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
        <div wire:key="run-{{ $id }}" class="rounded-xl border border-gray-200 p-3 dark:border-white/10">
            <livewire:sequences.step-controls :enrollment-id="$id" :task-id="$taskId ?? null" :key="($taskId ?? 'record').'-'.$id" />
        </div>
    @endforeach
</div>
