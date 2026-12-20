<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Filament;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;

final readonly class SequenceLinks
{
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
                SequenceOperation::LIST, SequenceOperation::GET, SequenceOperation::SAVE, SequenceOperation::PUBLISH => [$row['id'] ?? null, null],
                SequenceOperation::PREVIEW => [$row['sequence_id'] ?? null, $row['existing_id'] ?? null],
                default => [$row['sequence_id'] ?? null, $row['id'] ?? null],
            };

            if (! is_string($sequenceId)) {
                continue;
            }

            $links[$sequenceId] ??= $this->sequence($user, $sequenceId);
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
