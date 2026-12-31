<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Data\Notice;
use App\Models\User;
use App\Models\Workspace;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Relaticle\Cloud\Billing\Actions\ExtendEndedTrial;
use Relaticle\Cloud\Billing\Filament\Billing;

final readonly class TrialExtensionController
{
    public function store(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ExtendEndedTrial $extend): JsonResponse
    {
        if (! $extend->execute($user, $workspace)) {
            return response()->json(['notice' => new Notice('danger', __('cloud::billing.trial.not_available'))]);
        }

        // The open workspace has another document, and that one tells the member.
        Notification::make()
            ->title(__('cloud::billing.paused.extended.title'))
            ->body(__('cloud::billing.paused.extended.body', ['days' => Workspace::TRIAL_EXTENSION_DAYS]))
            ->success()
            ->send();

        return response()->json(['url' => Billing::getUrl(panel: 'app', tenant: $workspace)]);
    }
}
