<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSuppression;

final readonly class AddSuppression
{
    public function __construct(private SuppressAddress $suppress) {}

    public function execute(User $user, string $address): void
    {
        $workspace = $user->currentWorkspace;
        $actor = $workspace === null ? null : User::query()->memberOf($workspace)->find($user->id);
        $actor?->setRelation('currentWorkspace', $workspace);
        abort_unless($actor && $actor->can('viewAny', Sequence::class) && $actor->can('create', Task::class), 403);
        Validator::make(['address' => trim($address)], ['address' => ['required', 'email', 'max:255']], attributes: ['address' => __('sequences::suppressions.address')])->validate();

        $this->suppress->execute($workspace, $address, SequenceSuppression::OPTED_OUT, 'member:'.Str::ulid(), $actor->id);
    }
}
