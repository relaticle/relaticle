<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\OpenedTable;
use App\Enums\CrmEntity;
use App\Filament\Pages\Records;
use App\Filament\Pages\Workspace\CustomAttributes;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\CompanyResource\Pages\CompanyDialogs;
use App\Http\Tables\CompaniesTable;
use App\Http\Tables\CompaniesTableProps;
use App\Http\Tables\CompanyCells;
use App\Models\Company;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Companies\CompanyTableQuery;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\Support\Header;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\ImportWizard\Filament\Pages\ImportCompanies;

final readonly class CompaniesController
{
    public const string OPENED = 'companies.opened';

    public function __construct(
        private CompaniesTable $table,
        private CompaniesTableProps $props,
        private CompanyCells $cells,
        private CompanyTableQuery $companies,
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
            'periodUnits' => fn (): array => $this->props->periodUnits(),
            'icon' => CrmEntity::Company->iconPath(),
            'viewerId' => $user->getKey(),
            'can' => fn (): array => [
                'create' => $user->can('create', Company::class),
                'import' => ImportCompanies::canAccess(),
                'export' => $user->can('exportAny', Company::class),
                'manageAttributes' => CustomAttributesPlugin::get()->isAuthorized(),
            ],
            'bulk' => fn (): array => $this->props->bulkActions($user),
            'attributeTypes' => fn (): array => $this->props->attributeTypes($user, $workspace),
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
                'ui' => $this->props->interfaceStrings(),
            ],
        ])->withViewData('dialogs', CompanyDialogs::class);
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
            'data' => $this->cells->rows($companies->getCollection()->whereInstanceOf(Company::class), $shown, FilamentTimezone::get()),
            'palettes' => (object) $this->cells->palettes($shown),
            'total' => $companies->total(),
            'overview' => trans_choice('filament::components/pagination.overview', $companies->total(), [
                'first' => Number::format($companies->firstItem() ?? 0),
                'last' => Number::format($companies->lastItem() ?? 0),
                'total' => Number::format($companies->total()),
            ]),
            'page' => $companies->currentPage(),
            'lastPage' => $companies->lastPage(),
            'pages' => $companies->linkCollection()->slice(1, -1)->pluck('label')->all(),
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
