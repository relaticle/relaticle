<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Support\RecordTable;
use App\Features\EmailIntegration;
use App\Filament\Pages\Records;
use App\Filament\Pages\Workspace\CustomAttributes;
use App\Models\Company;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\PageLinks;
use App\Support\Words;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCells;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Presenters\RecordPageDetails;
use App\Web\Records\Presenters\RecordPageProps;
use App\Web\Records\Presenters\RecordTableProps;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\Support\Header;
use Laravel\Pennant\Feature;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\ImportWizard\Filament\Pages\ImportCompanies;

final readonly class RecordPageController
{
    public const string OPENED = 'records.opened';

    public function __construct(
        private RecordTable $table,
        private RecordTableProps $props,
        private RecordCells $cells,
        private RecordTableQuery $query,
        private RecordPageProps $page,
        private RecordPageDetails $details,
        private RecordForm $form,
        private CanonicalRecordUrl $urls,
    ) {}

    public function index(Request $request, #[RouteParameter('records')] RecordPage $records, #[CurrentUser] User $user): Response|RedirectResponse
    {
        $workspace = $this->table->workspace();
        abort_unless($user->can('viewAny', $records->entity()->model()), 403);

        if ($request->query->has('view')) {
            return $this->openView($records, $request, $user, $workspace);
        }

        $isBareArrival = $request->query->count() === 0 && ! $request->hasHeader(Header::PARTIAL_COMPONENT) && ! $request->session()->has(self::OPENED);
        $opened = $this->table->open($records, $user, $workspace, $request->query->all(), $isBareArrival);

        return Inertia::render('Records/Index', [
            'entity' => $records->entity(),
            'shape' => $records->shape(),
            'table' => fn (): array => $this->props->table($records, $user, $workspace, $opened),
            'fields' => fn (): array => $this->props->fields($records, $user, $workspace, $opened),
            'views' => fn (): array => $this->props->views($records, $opened, $user->effectiveTimezone()),
            'rows' => Inertia::defer(fn (): array => $this->rows($records, $user, $workspace, $opened, max(1, $request->integer('page', 1)))),
            'limits' => $this->props->limits(...),
            'periodUnits' => $this->props->periodUnits(...),
            'icon' => $records->entity()->iconPath(),
            'viewerId' => $user->getKey(),
            'can' => fn (): array => [
                'create' => $user->can('create', $records->entity()->model()),
                'import' => ImportCompanies::canAccess(),
                'export' => $user->can('exportAny', $records->entity()->model()),
                'manageAttributes' => CustomAttributesPlugin::get()->isAuthorized(),
            ],
            'bulk' => fn (): array => $this->props->bulkActions($records, $user, $workspace),
            'attributeTypes' => fn (): array => $this->props->attributeTypes($user, $workspace),
            'attributeTargets' => Entities::getLookupOptions(...),
            'urls' => [
                'list' => $this->urls->listPageUrl($records->entity(), $workspace),
                'import' => ImportCompanies::getUrl(),
                'editAttribute' => CustomAttributes::getUrl(['currentEntityType' => $records->entity()->value, 'action' => 'editField', 'actionComponent' => 'fields']),
                'back' => Records::getUrl(),
                'sortHelp' => DocUrl::helpPage('getting-started', 'find-anything-with-search-and-filters').'#sort-and-group-a-list',
            ],
            'strings' => fn (): array => [
                ...Words::of('filament/panel.tables'),
                'phone' => Words::of('filament/panel.phone'),
                'resource' => Words::of($records->words()),
                'export' => Words::of('filament-actions::export.modal'),
                'autofill' => Words::of('enrichment::enrichment.autofill'),
                'confidence' => Words::of('custom-attributes::custom-attributes.confidence'),
                'history' => Words::of('custom-attributes::custom-attributes.history'),
                'value_menu' => Words::of('custom-attributes::custom-attributes.value_menu'),
                'no_columns' => Words::of('filament-actions::export.notifications.no_columns'),
                'ui' => $this->props->interfaceStrings($records),
                'form' => $this->form->interfaceStrings(),
            ],
        ]);
    }

    public function show(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user): Response
    {
        $workspace = $this->table->workspace();
        $found = $this->table->recordWithValues($records, $record);
        Gate::authorize('view', $found);
        $this->page->arrive($found);
        $hasEmail = Feature::active(EmailIntegration::class);
        $zone = $user->effectiveTimezone();

        return Inertia::render('Records/Show', [
            'record' => fn (): array => $this->page->record($records, $found, $workspace),
            'can' => fn (): array => $this->page->can($user, $workspace, $found),
            'compose' => fn (): ?array => $this->page->compose($user, $workspace, $found),
            'emailStart' => fn (): ?array => $hasEmail ? $this->page->emailStart($found) : null,
            'favorite' => fn (): array => $this->page->favorite($user, $found),
            'details' => fn (): array => $this->details->all($records, $found, $workspace, $zone),
            'highlights' => fn (): array => $this->details->highlights($records, $found, $user, $zone),
            'recordInfo' => fn (): array => $this->details->recordInfo($found, $zone),
            'nextTask' => fn (): ?array => $this->page->nextTask($found, $zone),
            'tabs' => fn (): array => $this->page->tabs($records, $user, $workspace, $found),
            'lateBadges' => Inertia::defer(fn (): array => $this->page->lateBadges($records, $user, $found), 'badges'),
            'activity' => Inertia::defer(fn (): array => $this->page->latestActivity($found), 'activity'),
            'related' => Inertia::defer(fn (): array => $this->page->related($records, $user, $found, $zone), 'related'),
            'communication' => Inertia::optional(fn (): array => $this->details->communicationIntelligence($found, $user, $zone)),
            'hasEmail' => $hasEmail,
            'assistant' => config()->string('chat.assistant_name'),
            'icon' => $records->entity()->iconPath(),
            'urls' => ['list' => $this->urls->listPageUrl($records->entity(), $workspace)],
            'strings' => fn (): array => $this->page->words($records),
        ]);
    }

    private function openView(RecordPage $records, Request $request, User $user, Workspace $workspace): RedirectResponse
    {
        if (! $this->table->openView($records, $user, $workspace, $request->string('view')->toString())) {
            Inertia::flash('toast', ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);
        }

        $request->session()->flash(self::OPENED, true);

        return $this->table->redirect($records, $user, $workspace);
    }

    /**
     * @return array<string, mixed>
     */
    private function rows(RecordPage $records, User $user, Workspace $workspace, OpenedTable $opened, int $page): array
    {
        $shown = array_values($opened->shownColumns());
        $found = $this->query->paginate($records, $user, $workspace, $this->table->rows($records, $user, $workspace, $opened, $page));

        return [
            'data' => $this->cells->rows($records->entity(), $workspace, $found->getCollection()->whereInstanceOf(Company::class), $shown, $user->effectiveTimezone()),
            'palettes' => (object) $this->cells->palettes($shown),
            ...PageLinks::of($found),
        ];
    }
}
