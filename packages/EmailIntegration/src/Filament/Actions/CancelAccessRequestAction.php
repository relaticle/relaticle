<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Actions;

use App\Models\User;
use Filament\Actions\Action;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;

final class CancelAccessRequestAction extends Action
{
    public static function getDefaultName(): string
    {
        return 'cancelAccessRequest';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament/pages/email-access-requests.actions.cancel.label'))
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('filament/pages/email-access-requests.actions.cancel.modal_heading'))
            ->modalDescription(function (EmailAccessRequest $record): string {
                /** @var User $viewer */
                $viewer = auth()->user();

                return collect([
                    __('filament/pages/email-access-requests.actions.cancel.modal_description', [
                        'name' => $record->owner->name ?? __('filament/pages/email-access-requests.actions.fallback_user'),
                    ]),
                    $record->visibleSubject($viewer),
                    $record->visibleContext($viewer),
                ])->filter(filled(...))->implode("\n");
            })
            ->extraModalWindowAttributes(['class' => 'wrap-anywhere [&_.fi-modal-description]:whitespace-pre-line'])
            ->modalCancelActionLabel(__('filament/pages/email-access-requests.actions.cancel.keep'))
            ->modalCancelAction(fn (Action $action): Action => $action->extraAttributes(['autofocus' => true]))
            ->modalSubmitActionLabel(__('filament/pages/email-access-requests.actions.cancel.modal_submit_label'));
    }
}
