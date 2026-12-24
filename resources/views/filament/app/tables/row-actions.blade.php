{{-- Wide screens leave this cell empty. A phone row shows its own controls here. --}}
@php
    $record = $getRecord();
@endphp

@if ($record->trashed())
    <span class="fi-phone-deleted sm:hidden">{{ __('filament/panel.phone.deleted') }}</span>
@elseif ($record instanceof \App\Models\Task && method_exists($this, 'isFinished') && $this->finishedStatusIds !== [] && \Illuminate\Support\Facades\Gate::allows('update', $record))
    <button
        type="button"
        role="checkbox"
        wire:key="tick-{{ $record->getKey() }}-{{ $this->isFinished($record) ? 'done' : 'open' }}"
        x-data="{ checked: @js($this->isFinished($record)) }"
        x-bind:aria-checked="checked.toString()"
        x-on:click.stop="checked = ! checked; $wire[checked ? 'completeTask' : 'reopenTask'](@js($record->getKey())).catch(() => checked = ! checked)"
        aria-label="{{ __('filament/pages/dashboard.tasks.complete') }}: {{ $record->title }}"
        @if ($this->isOverdue($record)) data-overdue @endif
        class="fi-phone-tick sm:hidden"
    >
        <span><x-lucide-check /></span>
    </button>
@endif
