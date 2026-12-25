<?php

declare(strict_types=1);

namespace Relaticle\Chat\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;

final readonly class ApplySequenceChange
{
    public function __construct(private HandleSequence $handler) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public function execute(User $user, array $data): Sequence|Enrollment
    {
        $workspace = $user->currentWorkspace;
        abort_if($workspace === null, 403);

        // A fresh actor: the role cached on the signed-in user may predate a change made since the proposal.
        $actor = User::query()->memberOf($workspace)->whereKey($user->getKey())->firstOrFail();
        $actor->setRelation('currentWorkspace', $workspace);

        $operation = is_string($data['operation'] ?? null) ? $data['operation'] : '';
        abort_unless(in_array($operation, SequenceOperation::WRITES, true), 403);

        $result = $this->handler->execute($actor, $operation, ['records' => [$data['record'] ?? null]])['data'][0];

        if (is_string($result['error'] ?? null)) {
            throw ValidationException::withMessages(['record' => $result['error']]);
        }

        $id = is_string($result['id'] ?? null) ? $result['id'] : null;

        if ($operation === SequenceOperation::SAVE || $operation === SequenceOperation::PUBLISH) {
            return Sequence::query()->withoutGlobalScope(WorkspaceScope::class)
                ->where('workspace_id', $workspace->getKey())
                ->findOrFail($id);
        }

        if ($operation === SequenceOperation::MANAGE) {
            // A deleted sequence leaves only its id for the receipt.
            return Sequence::query()->visibleTo($actor)->find($id) ?? new Sequence()->forceFill(['id' => $id]);
        }

        if ($operation === SequenceOperation::ENROLL && ! in_array($result['disposition'] ?? null, ['started', 'pending'], true)) {
            throw ValidationException::withMessages([
                'record' => __('sequences::progress.'.(($result['disposition'] ?? null) === 'existing' ? 'existing' : 'changed')),
            ]);
        }

        return Enrollment::query()->visibleTo($actor)->findOrFail($id);
    }
}
