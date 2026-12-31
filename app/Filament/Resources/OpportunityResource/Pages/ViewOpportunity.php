<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpportunityResource\Pages;

use App\Actions\Opportunity\UpdateOpportunity;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Filament\Actions\MoveCardAction;
use App\Filament\Components\Infolists\RecordChipEntry;
use App\Filament\Components\Infolists\RecordOverview;
use App\Filament\Concerns\HasRecordPageLayout;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PeopleResource;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Presenters\RecordSummary;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Icon;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Relaticle\EmailIntegration\Filament\Concerns\ProvidesComposerToAddress;
use Relaticle\Flowforge\Column;

final class ViewOpportunity extends ViewRecord
{
    use HasRecordPageLayout;
    use ProvidesComposerToAddress;

    protected static string $resource = OpportunityResource::class;

    protected static string|array $routeMiddleware = 'react.pages:'.RecordPageController::class.',show,opportunities';

    public static function highlightNames(): array
    {
        return [
            RecordOverview::STAGE_PROGRESS,
            'custom_attributes.amount',
            'custom_attributes.close_date',
            'company.name',
            'contact.name',
            RecordSummary::NEXT_TASK,
        ];
    }

    public static function nativeDetailEntries(): array
    {
        return [
            RecordChipEntry::make('company.name')
                ->label(__('filament/resources/opportunity.pages.view.infolist.fields.company.label'))
                ->beforeLabel(Icon::make(CrmEntity::Company->icon()))
                ->color('primary')
                ->url(fn (Opportunity $record): ?string => $record->company ? CompanyResource::getUrl('view', [$record->company]) : null),
            RecordChipEntry::make('contact.name')
                ->label(__('filament/resources/opportunity.pages.view.infolist.fields.contact.label'))
                ->beforeLabel(Icon::make(CrmEntity::People->icon()))
                ->color('primary')
                ->url(fn (Opportunity $record): ?string => $record->contact ? PeopleResource::getUrl('view', [$record->contact]) : null),
        ];
    }

    /** @return list<?string> */
    protected function phoneRecordLine(): array
    {
        return [$this->phoneFact(OpportunityField::STAGE->value), $this->phoneFact(OpportunityField::AMOUNT->value)];
    }

    /** @return list<Action> */
    protected function phoneQuickActions(): array
    {
        return [
            Action::make('move')
                ->label(__('filament/pages/boards.move_to.label'))
                ->icon('lucide-arrow-right-left')
                ->color('gray')
                ->authorize('update')
                ->visible(fn (): bool => $this->stageField() instanceof CustomAttribute)
                ->extraAttributes(['class' => 'fi-phone-only', 'data-phone-label' => __('filament/record-page.phone.move')])
                ->modalHeading(__('filament/pages/boards.move_to.label'))
                ->modalWidth(Width::Small)
                ->modalAlignment(Alignment::Start)
                ->modalSubmitAction(false)
                ->modalCancelAction(false)
                ->modalContent(fn (): View => view('filament.app.board-move-card', [
                    'columns' => $this->stageField()?->options->map(fn (CustomAttributeOption $option): Column => Column::make((string) $option->getKey())
                        ->label((string) $option->getAttribute('name'))
                        ->color($option->settings->color ?? null))->all() ?? [],
                    'currentColumn' => $this->currentStage(),
                ]))
                ->action(fn (array $arguments) => $this->moveToStage((string) ($arguments['to'] ?? ''), canUndo: true)),
        ];
    }

    #[On('undo-card-move')]
    public function undoStageMove(string $card, string $column): void
    {
        if ($card === (string) $this->getRecord()->getKey()) {
            $this->moveToStage($column, canUndo: false);
        }
    }

    private function moveToStage(string $optionId, bool $canUndo): void
    {
        $stage = $this->stageField();
        $option = $stage?->options->first(fn (CustomAttributeOption $option): bool => (string) $option->getKey() === $optionId);

        if (! $option instanceof CustomAttributeOption) {
            return;
        }

        $from = $this->currentStage();
        /** @var User $user */
        $user = Filament::auth()->user();

        resolve(UpdateOpportunity::class)->execute($user, $this->opportunity(), ['custom_attributes' => [$stage->code => $optionId]]);
        $this->reloadRecord();

        if ($canUndo) {
            MoveCardAction::notifyMoved((string) $this->getRecord()->getKey(), $from, (string) $option->getAttribute('name'));
        }
    }

    private function currentStage(): string
    {
        $stage = $this->stageField();

        return $stage instanceof CustomAttribute ? (string) $this->opportunity()->getCustomAttributeValue($stage) : '';
    }

    private function opportunity(): Opportunity
    {
        /** @var Opportunity */
        return $this->getRecord();
    }

    private function stageField(): ?CustomAttribute
    {
        return resolve(WorkspaceCustomAttributes::class)
            ->forEntity($this->opportunity()->workspace_id, $this->opportunity()->getMorphClass())
            ->first(fn (CustomAttribute $field): bool => $field->code === OpportunityField::STAGE->value && $field->active);
    }
}
