<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\VariableContext;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\VariableValuesQuery;

final readonly class PrepareStep
{
    public function __construct(private VariableValuesQuery $values, private EnrollmentPreviewQuery $previews) {}

    public function execute(User $user, Enrollment $enrollment, string $stepId): PreparedStep
    {
        $workspace = $user->currentWorkspace;
        throw_unless($workspace && $workspace->id === $enrollment->workspace_id && $user->can('viewAny', Sequence::class), AuthorizationException::class);

        return DB::transaction(function () use ($user, $enrollment, $stepId): PreparedStep {
            $row = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $enrollment->workspace_id)
                ->lockForUpdate()->findOrFail($enrollment->id);
            abort_unless($row->run->step_id === $stepId && $row->ended_at === null, 409);
            $steps = $row->input()->steps($row->definition());
            $step = Arr::first($steps, static fn (Step $step): bool => $step->id === $stepId);
            if (! $step instanceof Step || ($step->subject === '' && $step->body === '')) {
                return new PreparedStep($stepId);
            }
            throw_unless($this->previews->matchesAudience($user, $row), AuthorizationException::class);

            $owner = User::query()->memberOf($user->currentWorkspace)->find($row->owner_id);
            $context = VariableContext::forRun($row, $owner, $row->definition()->timezone, $steps);
            $values = $this->values->values($user, $context, $steps, $stepId)[$stepId] ?? [];
            $prepared = $this->compared($row, PreparedStep::render($step, $values), $values);
            if ($step->kind === 'email' && $step->isUnattended() && $row->address !== null && ! $prepared->held() && ! $prepared->hasFooter) {
                $prepared = $prepared->withFooter($this->footer($owner, $user->currentWorkspace, $row->address));
            }
            if ($prepared->toArray() !== ($row->prepared[$stepId] ?? null)) {
                $row->update(['prepared' => [...($row->prepared ?? []), $stepId => $prepared->toArray()]]);
            }

            return $prepared;
        });
    }

    private function footer(?User $owner, Workspace $workspace, string $address): string
    {
        $text = e(__('sequences::work.unsubscribe_footer', locale: $owner?->preferredLocale()));

        return '<p data-sequence-unsubscribe><a href="'.e(UnsubscribeLink::for($workspace, $address)).'">'.$text.'</a></p>';
    }

    /** @param  array<string, array{value: mixed, text: ?string, state: string, field: ?string, number: ?int, protected: bool, fallback: bool}>  $values */
    private function compared(Enrollment $row, PreparedStep $fresh, array $values): PreparedStep
    {
        $stored = $row->prepared ?? [];
        $current = $stored[$fresh->stepId] ?? [];
        $frozen = isset($current['revision']) ? PreparedStep::fromArray($fresh->stepId, $current)->withHold([], []) : null;
        $accepted = $current['accepted'] ?? [];
        $earlier = collect($stored)->except($fresh->stepId)->sortBy('reviewed_at')->pluck('accepted')->filter()->all();
        $approved = [...($row->baselines ?? []), ...array_merge(...array_values($earlier)), ...($frozen->values ?? []), ...$accepted];
        $changes = [];
        foreach (array_intersect_key($approved, $values) as $path => $was) {
            $now = $fresh->values[$path] ?? ['value' => null, 'text' => null];
            if (! $this->same($was['value'], $now['value'])) {
                $changes[$path] = ['field' => $values[$path]['field'], 'approved' => $was['text'], 'current' => $now['text'], 'value' => $now['value']];
            }
        }
        $review = [$accepted, $current['reviewed_by'] ?? null, $current['reviewed_at'] ?? null];

        if ($changes !== [] || $fresh->reasons !== []) {
            return ($frozen ?? new PreparedStep($fresh->stepId))->withHold($changes, $fresh->reasons)->reviewed(...$review);
        }
        if ($frozen instanceof PreparedStep && $this->same(Arr::pluck($frozen->values, 'value'), Arr::pluck($fresh->values, 'value'))) {
            return $frozen->reviewed(...$review);
        }

        return $fresh->frozen(now()->toIso8601String())->reviewed(...$review);
    }

    private function same(mixed $approved, mixed $current): bool
    {
        $plain = static function (mixed $value) use (&$plain): mixed {
            return match (true) {
                is_array($value) => array_map($plain, $value),
                is_numeric($value) => (float) $value,
                default => $value,
            };
        };

        return json_encode($plain($approved)) === json_encode($plain($current));
    }
}
