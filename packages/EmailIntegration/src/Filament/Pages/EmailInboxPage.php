<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Pages;

use App\Models\User;
use App\Models\Workspace;
use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Relaticle\EmailIntegration\Enums\EmailPageTab;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Enums\SendFailureRemedy;
use Relaticle\EmailIntegration\Filament\Actions\ConnectMailboxAction;
use Relaticle\EmailIntegration\Filament\Concerns\HasEmailFeatureFlag;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailTemplate;

/**
 * @property-read EmailPageTab $activeTab
 * @property-read bool $hasConnectedMailbox
 * @property-read array<string, int> $tabCounts
 */
final class EmailInboxPage extends Page
{
    use HasEmailFeatureFlag;

    protected string $view = 'email-integration::filament.pages.email-inbox';

    protected static ?string $navigationLabel = null;

    protected static ?string $slug = 'email';

    protected static string|\BackedEnum|null $navigationIcon = 'lucide-mail';

    protected static ?int $navigationSort = 6;

    public static function getNavigationLabel(): string
    {
        return __('filament/pages/email-inbox.navigation_label');
    }

    public function getTitle(): string
    {
        return __('filament/pages/email-inbox.navigation_label');
    }

    public function getHeadingIcon(): string|\BackedEnum|Htmlable|null
    {
        return self::getNavigationIcon();
    }

    #[Unexposed]
    public function getHeadingEnd(): ?View
    {
        return $this->getSelectionLabel() === null ? null : view('email-integration::components.select-button');
    }

    /** What the phone's top bar says while rows are being ticked. */
    #[Unexposed]
    public function getSelectionLabel(): ?string
    {
        if (! $this->hasConnectedMailbox || $this->tabCounts[$this->activeTab->value] === 0) {
            return null;
        }

        $records = $this->activeTab === EmailPageTab::TEMPLATES ? $this->activeTab->getLabel() : $this->getTitle();

        return __('filament/panel.phone.select', ['records' => Str::lower($records)]);
    }

    /**
     * Which of the lists (drafts, outbox, templates) the page is showing. The tab
     * bodies are nested Livewire components shared with their standalone pages.
     */
    #[Url(as: 'tab')]
    public string $tab = EmailPageTab::DRAFTS->value;

    private const string RETIRED_FAILED_TAB = 'failed';

    public function mount(): void
    {
        $workspace = filament()->getTenant();

        // Send-failure notifications already delivered still link to the retired Failed tab.
        if ($this->tab === self::RETIRED_FAILED_TAB && $workspace instanceof Workspace) {
            $this->redirect(SendFailureRemedy::Retry->url($workspace));
        }
    }

    #[Computed]
    public function activeTab(): EmailPageTab
    {
        return EmailPageTab::tryFrom($this->tab) ?? EmailPageTab::DRAFTS;
    }

    /**
     * @return array<string, string>
     */
    protected function getListeners(): array
    {
        return [
            // The composer saves/discards drafts and queues mail from outside this
            // component, so the tab badges have to be told when those counts move.
            'drafts:changed' => 'refreshTabCounts',
            'outbox:changed' => 'refreshTabCounts',
        ];
    }

    public function refreshTabCounts(): void
    {
        unset($this->tabCounts);
    }

    public function setTab(string $tab): void
    {
        $this->tab = EmailPageTab::from($tab)->value;
        unset($this->activeTab);
    }

    #[Computed]
    public function hasConnectedMailbox(): bool
    {
        $workspace = filament()->getTenant();

        return ConnectedAccount::hasConnectedFor($this->authUser(), $workspace instanceof Workspace ? $workspace : null);
    }

    public function connectMailboxAction(): ConnectMailboxAction
    {
        return ConnectMailboxAction::make();
    }

    public function connectAzureAction(): ConnectMailboxAction
    {
        return ConnectMailboxAction::microsoft();
    }

    /**
     * Badge counts for the tab bar. Drafts are the user's own unsent messages,
     * the outbox counts what is still waiting to go out, and templates count what
     * the user may actually apply.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function tabCounts(): array
    {
        $user = $this->authUser();
        $workspaceId = $user->current_workspace_id;

        return [
            EmailPageTab::DRAFTS->value => Email::query()
                ->forWorkspace($workspaceId)
                ->where('user_id', $user->getKey())
                ->where('status', EmailStatus::DRAFT)
                ->count(),
            EmailPageTab::OUTBOX->value => Email::query()
                ->forWorkspace($workspaceId)
                ->where('user_id', $user->getKey())
                ->where('status', EmailStatus::QUEUED)
                ->count(),
            EmailPageTab::TEMPLATES->value => EmailTemplate::query()
                ->where('workspace_id', $workspaceId)
                ->where(fn (Builder $q): Builder => $q
                    ->where('is_shared', true)
                    ->orWhere('created_by', $user->getKey()))
                ->count(),
        ];
    }

    private function authUser(): User
    {
        /** @var User */
        return auth()->user();
    }
}
