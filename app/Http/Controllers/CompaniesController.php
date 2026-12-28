<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\OpenedTable;
use App\Enums\CrmEntity;
use App\Features\EmailIntegration;
use App\Filament\Pages\Records;
use App\Filament\Pages\Workspace\CustomAttributes;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\CompanyResource\Pages\CompanyDialogs;
use App\Models\Company;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Companies\CompanyTableQuery;
use App\Services\Companies\CompaniesTable;
use App\Services\Companies\CompaniesTableProps;
use App\Services\Companies\CompanyDetails;
use App\Services\Companies\CompanyRecordProps;
use App\Services\Records\RecordCells;
use App\Services\Records\RecordForm;
use App\Support\PageLinks;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\Support\Header;
use Laravel\Pennant\Feature;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\ImportWizard\Filament\Pages\ImportCompanies;

final readonly class CompaniesController
{
    public const string OPENED = 'companies.opened';

    public function __construct(
        private CompaniesTable $table,
        private CompaniesTableProps $props,
        private RecordCells $cells,
        private CompanyTableQuery $companies,
        private CompanyRecordProps $record,
        private CompanyDetails $details,
        private RecordForm $form,
    ) {}

    public function index(Request $request, #[CurrentUser] User $user): Response|RedirectResponse
    {
        $workspace = $this->table->workspace();
        abort_unless($user->can('viewAny', Company::class), 403);

        if ($request->query->has('view')) {
            return $this->openView($request, $user, $workspace);
        }

        $isBareArrival = $request->query->count() === 0 && ! $request->hasHeader(Header::PARTIAL_COMPONENT) && ! $request->session()->has(self::OPENED);
        $opened = $this->table->open($user, $workspace, $request->query->all(), $isBareArrival);

        return Inertia::render('Companies/Index', [
            'table' => fn (): array => $this->props->table($user, $workspace, $opened),
            'fields' => fn (): array => $this->props->fields($user, $workspace, $opened),
            'views' => fn (): array => $this->props->views($opened, FilamentTimezone::get()),
            'rows' => Inertia::defer(fn (): array => $this->rows($user, $workspace, $opened, max(1, $request->integer('page', 1)))),
            'limits' => $this->props->limits(...),
            'periodUnits' => $this->props->periodUnits(...),
            'icon' => CrmEntity::Company->iconPath(),
            'viewerId' => $user->getKey(),
            'can' => fn (): array => [
                'create' => $user->can('create', Company::class),
                'import' => ImportCompanies::canAccess(),
                'export' => $user->can('exportAny', Company::class),
                'manageAttributes' => CustomAttributesPlugin::get()->isAuthorized(),
            ],
            'bulk' => fn (): array => $this->props->bulkActions($user, $workspace),
            'attributeTypes' => fn (): array => $this->props->attributeTypes($user, $workspace),
            'attributeTargets' => Entities::getLookupOptions(...),
            'urls' => [
                'list' => CompanyResource::getUrl(),
                'import' => ImportCompanies::getUrl(),
                'editAttribute' => CustomAttributes::getUrl(['currentEntityType' => CrmEntity::Company->value, 'action' => 'editField', 'actionComponent' => 'fields']),
                'back' => Records::getUrl(),
                'sortHelp' => DocUrl::helpPage('getting-started', 'find-anything-with-search-and-filters').'#sort-and-group-a-list',
            ],
            'strings' => fn (): array => [
                ...$this->strings('filament/panel.tables'),
                'phone' => $this->strings('filament/panel.phone'),
                'company' => $this->strings('filament/resources/company'),
                'export' => $this->strings('filament-actions::export.modal'),
                'autofill' => $this->strings('enrichment::enrichment.autofill'),
                'no_columns' => $this->strings('filament-actions::export.notifications.no_columns'),
                'ui' => $this->props->interfaceStrings(),
                'form' => $this->form->interfaceStrings(),
            ],
        ])->withViewData('dialogs', CompanyDialogs::class);
    }

    public function show(#[RouteParameter('record')] string $record, #[CurrentUser] User $user): Response
    {
        $workspace = $this->table->workspace();
        $company = CompanyResource::resolveRecordRouteBinding($record);
        abort_unless($company instanceof Company, 404);
        CompanyResource::authorizeView($company);
        $this->record->arrive($company);
        $hasEmail = Feature::active(EmailIntegration::class);
        $zone = FilamentTimezone::get();

        return Inertia::render('Companies/Show', [
            'company' => fn (): array => $this->record->company($company, $workspace),
            'can' => fn (): array => $this->record->can($user, $workspace, $company),
            'compose' => fn (): ?array => $this->record->compose($user, $workspace, $company),
            'favorite' => fn (): array => $this->record->favorite($user, $company),
            'details' => fn (): array => $this->details->all($company, $workspace, $zone),
            'highlights' => fn (): array => $this->details->highlights($company, $zone),
            'recordInfo' => fn (): array => $this->details->recordInfo($company, $zone),
            'nextTask' => fn (): ?array => $this->record->nextTask($company),
            'tabs' => fn (): array => $this->record->tabs($user, $workspace, $company),
            'lateBadges' => Inertia::defer(fn (): array => $this->record->lateBadges($company), 'badges'),
            'activity' => Inertia::defer(fn (): array => $this->record->latestActivity($company), 'activity'),
            'related' => Inertia::defer(fn (): array => $this->record->related($company), 'related'),
            'communication' => Inertia::optional(fn (): array => $this->details->communicationIntelligence($company, $user, $zone)),
            'hasEmail' => $hasEmail,
            'assistant' => config()->string('chat.assistant_name'),
            'icon' => CrmEntity::Company->iconPath(),
            'urls' => ['list' => CompanyResource::getUrl()],
            'strings' => fn (): array => [
                'record' => $this->strings('filament/record-page'),
                'favorites' => $this->strings('favorites.actions'),
                'communication' => __('filament/communication-intelligence.heading'),
                'autofill' => $this->strings('enrichment::enrichment.autofill'),
                'confidence' => $this->strings('custom-attributes::custom-attributes.confidence'),
                'phone' => $this->strings('filament/panel.phone'),
                'views' => $this->strings('filament/panel.tables.views'),
                'bulk_bar' => $this->strings('filament/panel.tables.bulk_bar'),
                'load_failed' => $this->strings('filament/panel.tables.load_failed'),
                'emails' => $this->strings('filament/pages/email-inbox'),
                'record_emails' => $this->strings('filament/pages/record-emails'),
                'access_requests' => $this->strings('filament/pages/email-access-requests.actions'),
                'mailbox' => $this->strings('filament/pages/email-accounts.not_connected.record'),
                'composer' => $this->strings('filament/emails/composer.actions'),
                'meeting' => $this->strings('filament/resources/meeting'),
                'meetings' => $this->strings('filament/relation-managers/meetings'),
                'ui' => [...$this->props->interfaceStrings(), ...$this->record->interfaceStrings()],
                'form' => $this->form->interfaceStrings(),
            ],
        ])->withViewData(['hasComposer' => $hasEmail]);
    }

    private function openView(Request $request, User $user, Workspace $workspace): RedirectResponse
    {
        if (! $this->table->openView($user, $workspace, $request->string('view')->toString())) {
            Inertia::flash('toast', ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);
        }

        $request->session()->flash(self::OPENED, true);

        return $this->table->redirect($user, $workspace);
    }

    /**
     * @return array<string, mixed>
     */
    private function rows(User $user, Workspace $workspace, OpenedTable $opened, int $page): array
    {
        $shown = array_values($opened->shownColumns());
        $companies = $this->companies->paginate($user, $workspace, $this->table->rows($user, $workspace, $opened, $page));

        return [
            'data' => $this->cells->rows(CrmEntity::Company, $workspace, $companies->getCollection()->whereInstanceOf(Company::class), $shown, FilamentTimezone::get()),
            'palettes' => (object) $this->cells->palettes($shown),
            ...PageLinks::of($companies),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function strings(string $key): array
    {
        return array_replace_recursive((array) trans($key, locale: config()->string('app.fallback_locale')), (array) trans($key));
    }
}
