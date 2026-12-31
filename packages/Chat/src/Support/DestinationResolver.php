<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

use App\Contracts\Billing;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Models\Workspace;
use Laravel\Pennant\Feature;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\EmailIntegration\Enums\EmailPageTab;
use Throwable;

final readonly class DestinationResolver
{
    /** @var list<string> */
    public const array DESTINATIONS = [
        'custom_attributes',
        'import_companies',
        'import_people',
        'import_opportunities',
        'import_tasks',
        'import_notes',
        'export_companies',
        'export_people',
        'export_opportunities',
        'export_tasks',
        'export_notes',
        'workspace_members',
        'access_tokens',
        'connect_assistant',
        'email_accounts',
        'email_drafts',
        'email_outbox',
        'billing',
    ];

    /**
     * Query parameters that open the record list's export modal on page load.
     *
     * Filament binds `?action=` to `InteractsWithActions::$defaultAction`, so this
     * lands the user in the export dialog itself rather than on the list page with
     * the export button still hidden inside the "Import / Export" dropdown.
     *
     * @var array<string, string>
     */
    private const array EXPORT_ACTION = ['action' => 'export'];

    public function __construct(private Billing $billing) {}

    public function requiredCapability(string $destination): ?WorkspaceCapability
    {
        return match (true) {
            $destination === 'custom_attributes' => WorkspaceCapability::FieldsManage,
            $destination === 'workspace_members' => WorkspaceCapability::MembersManage,
            str_starts_with($destination, 'import_') => WorkspaceCapability::DataImport,
            str_starts_with($destination, 'export_') => WorkspaceCapability::DataExport,
            default => null,
        };
    }

    /**
     * Resolve a destination key to an absolute app-panel URL for the given workspace.
     *
     * Passes the panel and tenant explicitly so this works inside the queued chat
     * job, where no Filament panel/tenant is bound. Returns null when the
     * destination is unknown or the URL cannot be built.
     */
    public function resolve(string $destination, Workspace $workspace): ?string
    {
        try {
            return match ($destination) {
                'custom_attributes' => route('app.workspace.custom-attributes', $workspace),
                'import_companies' => route('app.companies.import', $workspace),
                'import_people' => route('app.people.import', $workspace),
                'import_opportunities' => route('app.opportunities.import', $workspace),
                'import_tasks' => route('app.tasks.import', $workspace),
                'import_notes' => route('app.notes.import', $workspace),
                'export_companies' => route('app.companies.index', ['workspace' => $workspace, ...self::EXPORT_ACTION]),
                'export_people' => route('app.people.index', ['workspace' => $workspace, ...self::EXPORT_ACTION]),
                'export_opportunities' => route('app.opportunities.index', ['workspace' => $workspace, ...self::EXPORT_ACTION]),
                'export_tasks' => route('app.tasks.index', ['workspace' => $workspace, ...self::EXPORT_ACTION]),
                'export_notes' => route('app.notes.index', ['workspace' => $workspace, ...self::EXPORT_ACTION]),
                'workspace_members' => route('app.workspace.members', $workspace),
                'access_tokens' => route('app.settings.access-tokens', $workspace),
                'connect_assistant' => DocUrl::helpPage('ai-assistant', 'connect-claude-or-chatgpt'),
                'email_accounts' => Feature::active(EmailIntegration::class) ? route('app.workspace.email', $workspace) : null,
                'email_drafts' => Feature::active(EmailIntegration::class) ? route('app.email', ['workspace' => $workspace, 'tab' => EmailPageTab::DRAFTS->value]) : null,
                'email_outbox' => Feature::active(EmailIntegration::class) ? route('app.email', ['workspace' => $workspace, 'tab' => EmailPageTab::OUTBOX->value]) : null,
                'billing' => $this->billing->url($workspace),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }
}
