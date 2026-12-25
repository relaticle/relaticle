<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Contracts\Entitlements;
use App\Data\SequenceSettings;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;

final readonly class SetPostalAddress
{
    public function __construct(private Entitlements $entitlements) {}

    public function execute(User $user, Workspace $workspace, ?string $address): void
    {
        abort_unless($user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::EmailManage), 403);
        abort_unless($this->entitlements->allowsSequences($workspace), 402, (string) __('sequences::subscribe.required'));

        $address = trim((string) $address);
        $workspace->update(['sequence_settings' => SequenceSettings::from([...$workspace->sequence_settings->toArray(), 'postal_address' => $address === '' ? null : $address])]);
    }
}
