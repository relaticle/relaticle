<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Enums\CrmEntity;
use App\Filament\Components\PhoneValue;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Favorite;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CustomAttributes\RestoreConflictMessage;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Filament\Actions\Action;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Text;
use Illuminate\Contracts\View\View;

/**
 * Below 640px a record has a short header, its actions in one row, and all its details in a sheet.
 */
trait HasPhoneRecord
{
    use CompletesTasks;

    abstract private function crmRecord(): Company|People|Opportunity;

    /**
     * What stands under the name, such as a job title and a company.
     *
     * @return list<?string>
     */
    abstract protected function phoneRecordLine(): array;

    /**
     * Actions only a phone shows, before the ones every screen has.
     *
     * @return list<Action>
     */
    protected function phoneQuickActions(): array
    {
        return [];
    }

    public function getHeadingEnd(): ?View
    {
        if ($this->isEmbedded) {
            return null;
        }

        $record = $this->crmRecord();
        /** @var User $user */
        $user = Filament::auth()->user();

        return view('filament.app.phone-record-actions', [
            'canStar' => ! $record->trashed(),
            'isStarred' => Favorite::ownedFor($user, $record) instanceof Favorite,
            'mount' => ['recordKey' => $record->getKey(), 'schemaComponent' => 'infolist.recordActions'],
        ]);
    }

    protected function tickableTask(string $taskId): ?Task
    {
        return $this->crmRecord()->tasks()->whereKey($taskId)->first();
    }

    protected function tasksTicked(): void
    {
        $this->refreshRelatedRecordCounts();
    }

    protected function phoneFact(string $code): ?string
    {
        $record = $this->crmRecord();
        $field = resolve(WorkspaceCustomAttributes::class)
            ->forEntity($record->workspace_id, $record->getMorphClass())
            ->first(fn (CustomAttribute $field): bool => $field->code === $code && $field->active);

        return $field instanceof CustomAttribute ? PhoneValue::of($record, $field) : null;
    }

    private function phoneDeletedNotice(): Flex
    {
        return Flex::make([
            Text::make(__('filament/record-page.phone.deleted')),
            Actions::make([
                RestoreAction::make()
                    ->authorize('restore')
                    ->failureNotificationTitle(fn (RestoreAction $action): ?string => resolve(RestoreConflictMessage::class)->for($this->crmRecord(), $action->getRecordTitle(...)))
                    ->after(function (): void {
                        $this->reloadRecord();
                        unset($this->cachedSchemas['infolist'], $this->cachedSchemas['content']);
                    }),
            ])->key('deletedActions')->grow(false),
        ])
            ->visible(fn (): bool => $this->crmRecord()->trashed())
            ->extraAttributes(['class' => 'fi-phone-record-deleted']);
    }

    private function phoneRecordKind(): string
    {
        return CrmEntity::tryFromModel($this->crmRecord())?->label() ?? '';
    }
}
