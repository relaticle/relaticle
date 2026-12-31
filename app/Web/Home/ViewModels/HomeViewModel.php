<?php

declare(strict_types=1);

namespace App\Web\Home\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Enums\CrmEntity;
use App\Enums\FilterCondition;
use App\Enums\PhoneTab;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use App\Services\FilterBar\FilterRuleCompiler;
use App\Services\FilterBar\FilterRules;
use App\Support\CanonicalRecordUrl;
use App\Support\Words;
use App\Web\Home\Presenters\Greeting;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordPageProps;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Data\MyTaskItem;
use Relaticle\Chat\Http\Presenters\ChatClient;
use Relaticle\Chat\Services\MyTasksService;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Services\MeetingDayPresenter;

final readonly class HomeViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[CurrentUser] private User $user,
        #[ActiveWorkspace] private Workspace $workspace,
        private MyTasksService $tasks,
        private MeetingDayPresenter $meetings,
        private ChatClient $chat,
        private CanonicalRecordUrl $urls,
        private RecordPageProps $recordPage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'greeting' => fn (): string => Greeting::of($this->user),
            'chat' => fn (): array => $this->chat->forUser($this->user, $this->workspace),
            'meetings' => fn (): ?array => Feature::active(EmailIntegration::class) ? $this->meetings->present($this->user, $this->workspace) : null,
            'tasks' => $this->myTasks(...),
            'creatable' => $this->creatable(...),
            'urls' => [
                'chat' => PhoneTab::Rela->url(),
                'tasks' => $this->urls->recordsUrl(CrmEntity::Task, $this->workspace),
                'myTasks' => $this->myTasksUrl(),
                'calendarSettings' => EmailAccountsPage::getUrl(),
            ],
            'strings' => $this->strings(...),
        ];
    }

    /**
     * @return array{items: list<array<string, mixed>>, canTick: bool, canUpdate: bool, canCreate: bool}
     */
    private function myTasks(): array
    {
        return [
            'items' => array_values($this->tasks->forUser($this->user, $this->workspace)->map(static fn (MyTaskItem $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'company' => $task->companyName,
                'url' => $task->editUrl,
                'due' => $task->dueAt instanceof CarbonImmutable ? [
                    'date' => $task->dueAt->toDateString(),
                    'full' => $task->dueAt->isoFormat('LL'),
                    'text' => $task->dueAt->isoFormat($task->dueAt->isCurrentYear() ? __('formats.iso.date_without_year') : 'll'),
                    'isPressing' => in_array($task->severity, ['overdue', 'today'], true),
                ] : null,
            ])->all()),
            'canTick' => $this->tasks->hasCompletedStatusOption($this->workspace),
            'canUpdate' => $this->user->hasWorkspaceCapability($this->workspace->getKey(), WorkspaceCapability::RecordsUpdate),
            'canCreate' => $this->user->can('create', CrmEntity::Task->model()),
        ];
    }

    /**
     * What the "+" of the phone makes. A record is made on its own list.
     *
     * @return list<array{label: string, icon: string, url: string}>
     */
    private function creatable(): array
    {
        return array_values(array_map(
            fn (CrmEntity $entity): array => [
                'label' => $entity->label(),
                'icon' => $entity->iconPath(),
                'url' => $this->urls->recordsUrl($entity, $this->workspace, ['action' => 'create']),
            ],
            array_filter(
                [CrmEntity::People, CrmEntity::Company, CrmEntity::Opportunity, CrmEntity::Task, CrmEntity::Note],
                fn (CrmEntity $entity): bool => $this->user->can('create', $entity->model()),
            ),
        ));
    }

    private function myTasksUrl(): string
    {
        return $this->urls->recordsUrl(CrmEntity::Task, $this->workspace, ['filters' => [FilterRules::CONDITIONS => [
            'match' => 'all',
            'rules' => [['field' => 'assignees', 'condition' => FilterCondition::IsAnyOf->value, 'value' => [FilterRuleCompiler::ME]]],
        ]]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function strings(): array
    {
        return [
            // The task form and the window of a meeting are the ones the record pages open.
            ...$this->recordPage->words(RecordPage::Tasks),
            'home' => [
                ...Words::of('filament/pages/dashboard'),
                'title' => __('filament/navigation.items.dashboard'),
                'recent_chat' => __('Recent chat'),
                'not_saved' => __('Could not save message. Try again.'),
            ],
        ];
    }
}
