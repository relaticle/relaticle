<?php

declare(strict_types=1);

namespace App\Livewire\App\Concerns;

use App\Enums\CrmEntity;
use App\Filament\Actions\CreateTaskAction;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\NoteResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\TaskResource;
use Filament\Actions\CreateAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource as FilamentResource;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Relaticle\EmailIntegration\Filament\Infolists\MeetingDetailInfolist;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Services\ListMeetingsForDay;

trait MountsCommandForms
{
    #[Locked]
    public ?string $viewingMeetingId = null;

    public function createTaskAction(): CreateAction
    {
        return $this->createAction(CreateTaskAction::make('createTask'), CrmEntity::Task, TaskResource::class);
    }

    public function createNoteAction(): CreateAction
    {
        return $this->createAction(CreateAction::make('createNote'), CrmEntity::Note, NoteResource::class);
    }

    public function createCompanyAction(): CreateAction
    {
        return $this->createAction(CreateAction::make('createCompany'), CrmEntity::Company, CompanyResource::class);
    }

    public function createPeopleAction(): CreateAction
    {
        return $this->createAction(CreateAction::make('createPeople'), CrmEntity::People, PeopleResource::class);
    }

    public function createOpportunityAction(): CreateAction
    {
        return $this->createAction(CreateAction::make('createOpportunity'), CrmEntity::Opportunity, OpportunityResource::class);
    }

    public function openMeeting(string $id): void
    {
        abort_unless($this->visibleMeeting($id) instanceof Meeting, 404);

        $this->viewingMeetingId = $id;
        $this->mountAction('view');
    }

    public function viewAction(): ViewAction
    {
        return MeetingDetailInfolist::viewAction()
            ->record(fn (): ?Meeting => $this->viewingMeetingId === null ? null : $this->visibleMeeting($this->viewingMeetingId));
    }

    abstract protected function findRecord(?string $type, ?string $id): ?Model;

    abstract protected function hasCalendar(): bool;

    private function visibleMeeting(string $id): ?Meeting
    {
        return $this->hasCalendar() ? resolve(ListMeetingsForDay::class)->find($this->authUser(), $id) : null;
    }

    /**
     * @param  class-string<FilamentResource>  $resource
     */
    private function createAction(CreateAction $action, CrmEntity $entity, string $resource): CreateAction
    {
        $isLinked = in_array($entity, [CrmEntity::Task, CrmEntity::Note], true);

        return $action
            ->model($entity->model())
            ->modelLabel($resource::getModelLabel())
            ->authorize(fn (): bool => $this->authUser()->can('create', $entity->model()))
            ->slideOver()
            ->schema(fn (Schema $schema): Schema => $resource::form($schema->columns(2)))
            ->mountUsing(fn (Schema $schema, array $arguments) => $this->fillCreateForm($schema, $entity, $arguments))
            ->preserveFormDataWhenCreatingAnother(['relations'])
            ->after(function (array $arguments) use ($isLinked): void {
                // Leaving for the record: a refresh of the page left behind, or of a form without its data, throws.
                if (! $isLinked && ! ($arguments['another'] ?? false)) {
                    $this->forceRender();

                    return;
                }

                $this->dispatch('related-record-created');
                $this->dispatch('ai-write-completed');
            })
            ->successRedirectUrl(fn (Model $record): ?string => $isLinked ? null : $resource::getUrl('view', ['record' => $record]));
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function fillCreateForm(Schema $schema, CrmEntity $entity, array $arguments): void
    {
        $record = $this->findRecord($arguments['type'] ?? null, $arguments['id'] ?? null);
        $state = array_filter([
            $entity->titleColumn() => Str::limit((string) ($arguments['name'] ?? ''), 255, ''),
            'relations' => $record instanceof Model ? ["{$record->getMorphClass()}:{$record->getKey()}"] : [],
        ]);

        $schema->fill();
        $schema->fillPartially($state, array_keys($state), shouldFillStateWithNull: false);
    }
}
