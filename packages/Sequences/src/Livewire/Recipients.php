<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Enums\CustomAttributes\TaskField;
use App\Models\User;
use App\Support\LikePattern;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\Sequences\Actions\ResolveOverlap;
use Relaticle\Sequences\Actions\RetryReminder;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\RunProgressQuery;

final class Recipients extends Component
{
    #[Locked]
    public string $sequenceId;

    #[Locked]
    public ?string $selected = null;

    #[Locked]
    public ?string $preferred = null;

    #[Locked]
    public int $limit = 50;

    public string $search = '';

    public string $status = '';

    public function mount(string $sequenceId, ?string $enrollment = null): void
    {
        $this->sequenceId = $sequenceId;
        if ($enrollment) {
            $this->select($enrollment);
        }
    }

    #[On('show-recipients')]
    public function show(string $enrollment): void
    {
        $this->reset('search', 'status', 'limit');
        $this->select($enrollment);
    }

    public function select(string $id): void
    {
        $this->resetValidation();
        $this->preferred = $this->rows()->findOrFail($id)->id;
    }

    public function more(): void
    {
        $this->limit += 50;
    }

    public function refreshStep(string $enrollment, bool $stale): void
    {
        if ($this->selected === $enrollment) {
            $this->preferred = $enrollment;
            $this->status = '';
            $this->resetValidation();
            if ($stale) {
                $this->addError('stale', __('sequences::work.stale'));
            }
        }
    }

    public function resolve(string $id, bool $approve, ResolveOverlap $resolve): void
    {
        abort_unless($this->selected === $id, 409);
        $this->resetValidation();
        $resolve->execute($this->user(), $this->rows()->findOrFail($id), $approve);
        $this->preferred = $id;
        $this->status = '';
    }

    public function retry(string $id, string $stepId, string $eventKey, RetryReminder $retry): void
    {
        abort_unless($this->selected === $id, 409);
        $this->resetValidation();
        $retry->execute($this->user(), $this->rows()->findOrFail($id), $stepId, $eventKey);
        $this->preferred = $id;
        $this->status = '';
    }

    public function render(): View
    {
        $query = $this->rows();
        $counts = (clone $query)->join('sequence_runs', 'sequence_runs.id', '=', 'sequence_enrollments.run_id')
            ->groupBy('state')->selectRaw('state, count(*) as total')->pluck('total', 'state');
        if (filled($this->search)) {
            $pattern = '%'.LikePattern::escape(trim($this->search)).'%';
            $query->where(static fn (Builder $query): Builder => $query->where('protected_values->target', 'ilike', $pattern)
                ->orWhere('protected_values->recipient', 'ilike', $pattern)->orWhere('address', 'ilike', $pattern));
        }
        if ($this->status !== '') {
            $query->whereRelation('run', 'state', $this->status);
        }
        $rows = (clone $query)->with('run', 'recipient.media')->orderByDesc('id')->limit($this->limit + 1)->get();
        $more = $rows->count() > $this->limit;
        $rows = $rows->take($this->limit);
        $preferred = $this->preferred ?? $this->selected;
        if ($more && $preferred && $rows->doesntContain($preferred)) {
            $selected = $query->with('run', 'recipient.media')->find($preferred);
            if ($selected) {
                $rows->prepend($selected);
            }
        }
        $active = $rows->find($preferred) ?? $rows->first();
        $this->selected = $active?->id;
        $progress = $active ? resolve(RunProgressQuery::class)->forUser($this->user(), $active) : null;

        return view('sequences::livewire.recipients', [
            'rows' => $rows, 'more' => $more, 'active' => $active, 'counts' => $counts,
            'labels' => resolve(EnrollmentPreviewQuery::class)->progressLabels($this->user(), $rows),
            'progress' => $progress,
            'recovery' => ($progress['state'] ?? null) === 'failed' ? $this->recovery($progress['events']->last()) : null,
        ]);
    }

    private function recovery(RunEvent $event): string
    {
        if ($event->reason !== 'blocked') {
            return __('sequences::progress.exhausted');
        }

        $reason = Str::between($event->event_key, 'blocked:', ':');
        if ($reason === 'workspace') {
            return __('sequences::progress.restore_workspace');
        }

        $field = TaskField::tryFrom($reason);

        return $field ? __('sequences::progress.restore_field', [
            'field' => $field->getDisplayName(),
            'type' => CustomAttributesType::getFieldType($field->getFieldType())->label,
        ]) : __('sequences::progress.check_access');
    }

    /** @return Builder<Enrollment> */
    private function rows(): Builder
    {
        $user = $this->user();
        Sequence::query()->findOrFail($this->sequenceId);

        return Enrollment::query()->visibleTo($user)->where('sequence_id', $this->sequenceId);
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->isCurrentWorkspace(Filament::getTenant()) && $user->can('viewAny', Sequence::class), 403);

        return $user;
    }
}
