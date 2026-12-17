<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Filament\Support;

use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Relaticle\Cloud\Admin\Actions\EndWorkspaceTrial;
use Relaticle\SystemAdmin\Models\SystemAdministrator;

final class EndTrial
{
    public static function action(): Action
    {
        return Action::make('endTrial')
            ->label(__('cloud::admin.trials.end_trial'))
            ->icon('lucide-ban')
            ->color('danger')
            ->authorize('endTrial')
            ->requiresConfirmation()
            ->modalHeading(__('cloud::admin.trials.end_trial_heading'))
            ->modalDescription(__('The trial ends now. The workspace pauses unless it has legacy access. Trial processing runs every five minutes and queues the owner email for eligible workspaces.'))
            ->modalSubmitActionLabel('End trial')
            ->action(function (Workspace $record): void {
                resolve(EndWorkspaceTrial::class)->execute(self::administrator(), $record);

                Notification::make()->title(__('cloud::admin.trials.ended'))->success()->send();
            });
    }

    public static function bulkAction(): BulkAction
    {
        $guidance = __('Only active local trials end here. End Stripe trials in Stripe.');

        return BulkAction::make('endTrials')
            ->label(__('cloud::admin.trials.end_trials'))
            ->icon('lucide-ban')
            ->color('danger')
            ->visible(fn (): bool => self::administrator()->role->canManageCustomerAccess())
            ->authorizeIndividualRecords('endTrial')
            ->requiresConfirmation()
            ->modalDescription($guidance.' '.__('Workspaces pause unless they have legacy access. Trial processing runs every five minutes and queues owner emails for eligible workspaces.'))
            ->deselectRecordsAfterCompletion()
            ->successNotificationTitle('Trials ended')
            ->failureNotificationTitle(fn (int $successCount, int $totalCount): string => $successCount === 0
                ? __('No active local trials selected')
                : __('Ended trials for :ended of :total workspaces', ['ended' => $successCount, 'total' => $totalCount]))
            ->failureNotificationBody($guidance)
            ->failureNotification(fn (Notification $notification): Notification => $notification->warning())
            ->action(function (Collection $records): void {
                $administrator = self::administrator();

                $records->each(function (Workspace $record) use ($administrator): void {
                    resolve(EndWorkspaceTrial::class)->execute($administrator, $record);
                });
            });
    }

    private static function administrator(): SystemAdministrator
    {
        $administrator = auth('sysadmin')->user();

        abort_unless($administrator instanceof SystemAdministrator, 403);

        return $administrator;
    }
}
