<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Filament;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Arr;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\AuthorityQuery;

final readonly class SequenceLinks
{
    /** @var list<string> the automation states in which nobody has to review steps that run without a person */
    private const array SETTLED = ['tasks', 'earlier', 'active', 'off'];

    public function __construct(private AuthorityQuery $authority) {}

    /** The Settings group while a person still has to review steps that run without one, otherwise the sequence. */
    public function review(User $user, string $sequenceId): ?string
    {
        $link = $this->sequence($user, $sequenceId);
        if ($link === null) {
            return null;
        }
        $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $user->currentWorkspace?->getKey())->findOrFail($sequenceId);

        return in_array($this->authority->states([$sequence])[$sequence->id]['state'], self::SETTLED, true) ? $link : $link.'?tab=settings';
    }

    public function sequence(User $user, string $sequenceId, ?string $enrollmentId = null): ?string
    {
        $workspace = $user->currentWorkspace;
        $sequence = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $workspace?->getKey())
            ->find($sequenceId);

        if (! $sequence instanceof Sequence || $user->cannot('update', $sequence)) {
            return null;
        }

        return EditSequence::getUrl(
            array_filter(['sequenceId' => $sequence->id, 'enrollment' => $enrollmentId]),
            panel: 'app',
            tenant: $workspace,
        );
    }

    public function run(User $user, string $enrollmentId): ?string
    {
        if ($user->cannot('viewAny', Sequence::class)) {
            return null;
        }

        $sequenceId = Enrollment::query()->visibleTo($user)->whereKey($enrollmentId)->value('sequence_id');

        return is_string($sequenceId) ? $this->sequence($user, $sequenceId, $enrollmentId) : null;
    }

    /**
     * Every total of a report links to the Recipients list that shows exactly its runs.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function report(array $report, ?string $link): array
    {
        $open = static fn (array $criteria): ?string => $link === null ? null
            : $link.'?'.http_build_query(['tab' => 'recipients', ...Arr::except($criteria, ['sequence_id'])]);
        foreach (['statuses', 'events', 'exits', 'owners'] as $group) {
            $report[$group] = array_map(static fn (array $total): array => [...$total, 'url' => $open($total['criteria'])], $report[$group]);
        }

        return [...$report, 'url' => $open(array_filter($report['filters']))];
    }

    /**
     * @param  array{data: list<array<string, mixed>>, total?: int, from?: int, page?: int, has_more?: bool}  $result
     * @return array{data: list<array<string, mixed>>, total?: int, from?: int, page?: int, has_more?: bool}
     */
    public function attach(User $user, string $operation, array $result): array
    {
        $links = [];

        foreach ($result['data'] as $index => $row) {
            if (isset($row['error'])) {
                continue;
            }

            [$sequenceId, $enrollmentId] = match ($operation) {
                SequenceOperation::LIST, SequenceOperation::GET, SequenceOperation::SAVE, SequenceOperation::PUBLISH, SequenceOperation::MANAGE => [$row['id'] ?? null, null],
                SequenceOperation::PREVIEW => [$row['sequence_id'] ?? null, $row['existing_id'] ?? null],
                default => [$row['sequence_id'] ?? null, $row['id'] ?? null],
            };

            if (! is_string($sequenceId)) {
                continue;
            }

            $links[$sequenceId] ??= $this->sequence($user, $sequenceId);
            if ($operation === SequenceOperation::REPORT) {
                $result['data'][$index] = $this->report($row, $links[$sequenceId]);

                continue;
            }
            if (! in_array($row['automation'] ?? 'tasks', ['tasks', null], true)) {
                $result['data'][$index]['review_url'] = $links[$sequenceId] === null ? null : $links[$sequenceId].'?tab=settings';
            }
            $result['data'][$index]['url'] = $links[$sequenceId] === null || ! is_string($enrollmentId)
                ? $links[$sequenceId]
                : $links[$sequenceId].'?'.http_build_query(['enrollment' => $enrollmentId]);
        }

        return $result;
    }
}
