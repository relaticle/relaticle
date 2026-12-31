<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\ActivityLog\AppEventPalette;
use App\ActivityLog\AppEventRenderer;
use App\Enums\AccentColor;
use App\Enums\OptionColor;
use App\Enums\SupportFormType;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Features\ReactPages;
use App\Features\SupportMenu;
use App\Filament\Pages\AccessTokens;
use App\Filament\Pages\AllSettings;
use App\Filament\Pages\Auth\EmailVerificationPrompt;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Pages\Auth\ResetPassword;
use App\Filament\Pages\CreateWorkspace;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\EditProfile;
use App\Filament\Pages\EditWorkspace;
use App\Filament\Pages\Workspace\ActivityLog;
use App\Filament\Pages\Workspace\CustomAttributes;
use App\Filament\Pages\Workspace\Members;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\NoteResource\Pages\ManageNotes;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\OpportunityResource\Pages\ListOpportunities;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Pages\ManageTasks;
use App\Http\Controllers\SyncUserTimezoneController;
use App\Http\Middleware\ApplyTenantScopes;
use App\Http\Middleware\CheckScheduledDeletion;
use App\Http\Middleware\DenySearchIndexing;
use App\Http\Middleware\EnsureAuthenticationComplete;
use App\Http\Middleware\EnsureHostedWorkspaceAccess;
use App\Http\Middleware\RedirectToWorkspaceSetup;
use App\Http\Middleware\ResumeConnectorAuthorization;
use App\Http\Middleware\SetUserLocale;
use App\Http\Middleware\StopImpersonationOnLogout;
use App\Http\Middleware\SuperviseImpersonation;
use App\Livewire\App\AppDatabaseNotifications;
use App\Livewire\App\AppSidebar;
use App\Livewire\App\Profile\ScheduledDeletionInterstitial;
use App\Models\User;
use App\Models\Workspace;
use App\Support\BrandColors;
use App\Support\Impersonation\Impersonator;
use App\Support\SupportForms;
use App\Web\Auth\Controllers\AccountDeletionController;
use App\Web\Frame\Support\ReactAddresses;
use Exception;
use Filament\Actions\Action;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Enums\DatabaseNotificationsPosition;
use Filament\Enums\GlobalSearchPosition;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\EmptyState;
use Filament\Schemas\Schema;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Platform;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Jetstream\Features;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Relaticle\ActivityLog\Filament\ActivityLogPlugin;
use Relaticle\CustomAttributes\CustomAttributes as CustomAttributesConfig;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\EmailIntegration\ActivityLog\TimelineEventRenderer;
use Throwable;

final class AppPanelProvider extends PanelProvider
{
    public const string SIDEBAR_FOOTER_ACTIONS = 'app::sidebar.footer.actions';

    public const string SIGN_IN_DOCUMENT = 'app::sign-in.document';

    private const int DEFAULT_PAGINATION_PAGE_OPTION = 25;

    private const int SKELETON_ROWS = 12;

    private const array LIST_PAGES = [ListCompanies::class, ListPeople::class, ListOpportunities::class, ManageTasks::class, ManageNotes::class];

    /**
     * Perform post-registration booting of components.
     */
    public function boot(): void
    {
        Action::configureUsing(fn (Action $action): Action => $action
            ->size(Size::Small)
            ->iconPosition('before')
            ->databaseTransaction(fn (): bool => $this->isCurrentPanel()
                && ($action instanceof CreateAction || $action instanceof EditAction || $action->getName() === 'edit')
                && is_a($action->getModel() ?? '', HasCustomAttributes::class, true)));

        Livewire::listen('exception', function (object $component, Throwable $exception): void {
            if (! $this->isCurrentPanel() || ! $component instanceof HasActions || ! $exception instanceof ValidationException) {
                return;
            }

            foreach ($exception->errors() as $attribute => $messages) {
                if (str_starts_with($attribute, 'custom_attributes.')) {
                    Notification::make()->title($messages[0])->danger()->send();

                    break;
                }
            }
        });

        DeleteAction::configureUsing(fn (DeleteAction $action): DeleteAction => $action->label(__('filament/panel.actions.delete_record')));

        // Filament defaults searchDebounce to 1000ms, which reads as a hung field.
        // configureUsing is global across panels, so this is guarded like the callbacks below.
        Select::configureUsing(fn (Select $select): Select => $this->isCurrentPanel()
            ? $select->searchDebounce(250)
            : $select);

        EmptyState::configureUsing(fn (EmptyState $emptyState): EmptyState => $this->isCurrentPanel()
            ? $emptyState->compact()
            : $emptyState);

        // Table and Schema configuration is global, so both callbacks have to check
        // which panel is actually serving the request before they touch the format.
        $this->configureTables();
        $this->formatDateTimesInSchemas();
        $this->registerFavoritesSidebar();

        /**
         * Filament's calendar decides which cell to circle as "today" with
         * `dayjs.tz.guess()`, the device zone, and takes no server timezone. A user in
         * Tokyo on a laptop still set elsewhere therefore saw the app say one date
         * everywhere and the picker circle another, and clicking the circled cell books
         * the wrong day.
         *
         * Only the highlight is wrong: the picker emits a naive wall-clock string that
         * the server reads back in the panel zone, so typed values were always stored
         * correctly. Overriding `dayIsToday` on the component's own element keeps the fix
         * to that single comparison rather than forking the vendor component.
         *
         * The zone is baked in, the date is not: `Intl` recomputes it per call, so a tab
         * left open across midnight still circles the right cell.
         */
        DateTimePicker::configureUsing(fn (DateTimePicker $picker): DateTimePicker => $this->isCurrentPanel()
            ? $picker->extraAlpineAttributes(['x-init' => $this->todayInViewerZoneExpression()], merge: true)
            : $picker);
    }

    private function registerFavoritesSidebar(): void
    {
        // Not a panel hook: those register per request, after ChatServiceProvider's,
        // and hooks render in registration order. Favorites goes above Chats.
        FilamentView::registerRenderHook(
            PanelsRenderHook::SIDEBAR_NAV_END,
            fn (): View|Factory|string => $this->isCurrentPanel() ? view('filament.app.favorites-sidebar-nav-hook') : '',
        );
    }

    private function configureTables(): void
    {
        Table::configureUsing(fn (Table $table): Table => $this->isCurrentPanel()
            ? $table
                ->defaultDateDisplayFormat(fn (): string => __('formats.php.date'))
                ->defaultDateTimeDisplayFormat(fn (): string => __('formats.php.date_time'))
                ->reorderableColumns()
                ->stackedOnMobile()
                ->columnManager(! $table->getLivewire() instanceof RelationManager)
                ->filtersTriggerAction(fn (Action $action): Action => $action
                    ->extraAttributes(fn (): array => $table->getActiveFiltersCount() > 0 ? ['data-filtered' => 'true'] : []))
                ->defaultPaginationPageOption(self::DEFAULT_PAGINATION_PAGE_OPTION)
                ->paginationPageOptions(fn (HasTable $livewire): array => $this->paginationPageOptions($livewire))
                ->contentFooter(fn (HasTable $livewire, Table $table): ?View => $this->isListPage($livewire)
                    ? view('filament.app.tables.pagination-footer', ['table' => $table])
                    : null)
                ->persistColumnsInSession(false)
                ->lazyLoaded()
                ->loadingPlaceholder(fn (Table $table): View => $this->loadingPlaceholder($table))
            : $table);
    }

    private function loadingPlaceholder(Table $table): View
    {
        return view('filament.app.tables.loading-placeholder', [
            'columns' => $table->getVisibleColumns(),
            'rows' => self::SKELETON_ROWS,
            'selectable' => $table->isSelectionEnabled(),
            'stackedOnMobile' => $table->isStackedOnMobile(),
        ]);
    }

    private function useCustomAttributeDateFormats(string $locale): void
    {
        CustomAttributesConfig::useDateDisplayFormat(trans('formats.php.date', [], $locale));
        CustomAttributesConfig::useDateTimeDisplayFormat(trans('formats.php.date_time', [], $locale));
    }

    private function formatDateTimesInSchemas(): void
    {
        Schema::configureUsing(fn (Schema $schema): Schema => $this->isCurrentPanel()
            ? $schema->defaultDateDisplayFormat(fn (): string => __('formats.php.date'))->defaultDateTimeDisplayFormat(fn (): string => __('formats.php.date_time'))
            : $schema);

        $this->useCustomAttributeDateFormats(app()->getLocale());
        Event::listen(LocaleUpdated::class, fn (LocaleUpdated $event) => $this->useCustomAttributeDateFormats($event->locale));
    }

    /**
     * `en-CA` is chosen for its output shape, not its language: it is the locale whose
     * short date is already `YYYY-MM-DD`, so the parts split cleanly without parsing a
     * localised order.
     */
    private function todayInViewerZoneExpression(): string
    {
        $timezone = Js::from(FilamentTimezone::get());

        return <<<JS
            dayIsToday = (day) => {
                const [year, month, date] = new Intl.DateTimeFormat('en-CA', { timeZone: {$timezone} })
                    .format(new Date())
                    .split('-')
                    .map(Number);

                return day === date && focusedMonth === month - 1 && focusedYear === year;
            }; usePhoneDatePicker(\$el, \$data)
            JS;
    }

    private function isListPage(HasTable $livewire): bool
    {
        return in_array($livewire::class, self::LIST_PAGES, true);
    }

    /** @return list<int> */
    private function paginationPageOptions(HasTable $livewire): array
    {
        $pageOptions = self::pageSizeOptions($livewire->getTable());
        $onePage = $pageOptions[0];

        // Mount reads these before any query runs; afterwards the count comes from the
        // already-fetched paginator, and a single option is what hides the select.
        if ($livewire->getTableRecordsPerPage() === null) {
            return $pageOptions;
        }

        if ($livewire->getAllTableRecordsCount() > $onePage) {
            return $pageOptions;
        }

        return [$onePage];
    }

    /** @return list<int> */
    public static function pageSizeOptions(Table $table): array
    {
        $onePage = (int) $table->getDefaultPaginationPageOption();

        return [$onePage, $onePage * 2, $onePage * 4];
    }

    private function customAttributesPlugin(): CustomAttributesPlugin
    {
        return CustomAttributesPlugin::make()
            ->authorize(function (): bool {
                $user = auth()->user();

                return $user instanceof User
                    && $user->hasWorkspaceCapability(Filament::getTenant()?->getKey(), WorkspaceCapability::FieldsManage);
            })
            ->managementPage(CustomAttributes::class)
            ->optionColors(OptionColor::options(...));
    }

    /**
     * @return array<string, mixed>
     */
    private function panelColors(): array
    {
        return [
            'primary' => BrandColors::primary(),
            'purple' => Color::Purple,
            'indigo' => Color::Indigo,
        ];
    }

    private function isCurrentPanel(): bool
    {
        return Filament::getCurrentPanel()?->getId() === 'app';
    }

    /**
     * @return list<class-string|string>
     */
    private function middlewareStack(): array
    {
        return [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            'auth.context',
            'auth.lifetime',
            AuthenticateSession::class,
            SetUserLocale::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
            SubstituteBindings::class,
            DisableBladeIconComponents::class,
            DispatchServingFilamentEvent::class,
            DenySearchIndexing::class,
        ];
    }

    /**
     * @return list<class-string>
     */
    private function authMiddleware(): array
    {
        return [
            Authenticate::class,
            StopImpersonationOnLogout::class,
            SuperviseImpersonation::class,
            EnsureAuthenticationComplete::class,
            CheckScheduledDeletion::class,
        ];
    }

    /**
     * Gates the browser timezone detection script below, which posts to an app-panel
     * route. Panel rendering itself no longer reads this; that resolution is global
     * and lives in AppServiceProvider::configureFilament(), because TimezoneManager
     * holds a single slot and a second writer here would silently win on boot order.
     *
     * The web guard is shared with the sysadmin panel's SystemAdministrator, whose
     * zone is chosen on its own profile page and never detected, so narrow to the
     * customer model rather than assuming.
     */
    private function signedInUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    private function discoverPackagePages(Panel $panel): void
    {
        foreach (['ImportWizard', 'Chat'] as $package) {
            $panel->discoverPages(in: base_path("packages/{$package}/src/Filament/Pages"), for: "Relaticle\\{$package}\\Filament\\Pages");
        }
    }

    private function registerHeadHooks(Panel $panel): void
    {
        $panel
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): View|Factory => view('filament.app.analytics')
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): View|Factory => view('filament.app.web-app-meta')
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                static function (): View|Factory|string {
                    $workspace = Filament::getTenant();

                    return $workspace instanceof Workspace && Feature::for($workspace)->active(ReactPages::class)
                        ? view('filament.app.react-pages', ['pages' => resolve(ReactAddresses::class)->of($workspace)])
                        : '';
                },
            )
            // Filament loads the reveal script on demand, and the password field binds only then,
            // overwriting anything typed or autofilled before it arrived.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): View|Factory => view('filament.app.password-reveal-preload'),
                scopes: [Login::class, ResetPassword::class],
            );
    }

    private function registerTopbarHooks(Panel $panel): void
    {
        $this->registerSidebarToggles($panel);
        $this->registerPhoneHomeBar($panel);
    }

    private function registerPhoneHomeBar(Panel $panel): void
    {
        $panel
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                fn (): string => Filament::getTenant() instanceof Workspace
                    ? Blade::render('<x-filament-panels::tenant-menu is-phone teleport class="fi-phone-home-only" />')
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_AFTER,
                fn (): View|Factory => view('filament.app.phone-home-actions')
            );
    }

    private function registerSidebarToggles(Panel $panel): void
    {
        // Collapse sits in the sidebar, level with the workspace switcher.
        // Expand sits at the start of the top bar while the rail is collapsed.
        $panel
            ->renderHook(
                PanelsRenderHook::TENANT_MENU_AFTER,
                fn (): View|Factory => view('filament.app.sidebar-toggle', ['placement' => 'sidebar'])
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_START,
                fn (): View|Factory => view('filament.app.sidebar-toggle', ['placement' => 'topbar'])
            );
    }

    /**
     * BODY_START rather than a topbar slot: a banner has to be present on every
     * page of the panel, including the ones that render no topbar.
     */
    private function registerBanners(Panel $panel): void
    {
        $panel
            ->renderHook(
                PanelsRenderHook::BODY_START,
                function (): View|Factory|string {
                    $user = $this->signedInUser();

                    if (! $user instanceof User || ! resolve(Impersonator::class)->active(request())) {
                        return '';
                    }

                    return view('filament.app.impersonation-banner', ['user' => $user]);
                }
            )
            ->renderHook(
                PanelsRenderHook::BODY_START,
                $this->workspaceDeletionBanner(...),
            );
    }

    private function workspaceDeletionBanner(): string
    {
        $workspace = Filament::getTenant();

        if (! $workspace instanceof Workspace || ! $workspace->isScheduledForDeletion()) {
            return '';
        }

        return Blade::render(
            '@livewire(\App\Livewire\App\Workspaces\WorkspaceDeletionBanner::class, [\'workspace\' => $workspace])',
            ['workspace' => $workspace],
        );
    }

    private function registerNotifications(Panel $panel): void
    {
        $panel
            ->databaseNotifications(
                livewireComponent: AppDatabaseNotifications::class,
                position: DatabaseNotificationsPosition::Sidebar,
            )
            ->databaseNotificationsPolling('120s');
    }

    private function registerTableHooks(Panel $panel): void
    {
        $panel
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => '<span class="fi-ta-fill-screen" hidden></span>',
                scopes: self::LIST_PAGES,
            )
            ->renderHook(
                TablesRenderHook::TOOLBAR_BEFORE,
                fn (): View|Factory => view('filament.app.tables.filter-bar'),
                scopes: self::LIST_PAGES,
            )
            ->renderHook(
                TablesRenderHook::TOOLBAR_BEFORE,
                fn (): View|Factory => view('filament.app.tables.column-menu'),
                scopes: self::LIST_PAGES,
            )
            ->renderHook(
                TablesRenderHook::TOOLBAR_BEFORE,
                fn (): View|Factory => view('filament.app.tables.add-column-menu-hook'),
                scopes: self::LIST_PAGES,
            )
            ->renderHook(
                TablesRenderHook::CONTENT_AFTER,
                fn (array $data): View|Factory|string => $data['records'] === null ? view('filament.app.tables.load-failed') : '',
            );
    }

    private function registerInvitationHooks(Panel $panel): void
    {
        $panel
            // Mounted on the body: a modal inside the sidebar is clipped to its width.
            ->renderHook(
                PanelsRenderHook::BODY_END,
                $this->inviteMembersModal(...),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => $this->signedInUser() instanceof User
                    ? Blade::render('@livewire(\App\Livewire\App\Workspaces\PendingInvitationsForUser::class)')
                    : '',
            );
    }

    private function linkFirstWorkspaceSettingsTab(Action $action): Action
    {
        $url = collect(EditWorkspace::workspaceSettingsTabs())
            ->first(fn (NavigationItem $tab): bool => $tab->isVisible())
            ?->getUrl();

        return $action->url($url)->visible($url !== null);
    }

    private function inviteMembersModal(): string
    {
        $workspace = Filament::getTenant();

        if (! $workspace instanceof Workspace || $this->signedInUser()?->can('manageMembers', $workspace) !== true) {
            return '';
        }

        return Blade::render(
            '@livewire(\App\Livewire\App\Workspaces\InviteWorkspaceMembersModal::class, [\'workspace\' => $workspace])',
            ['workspace' => $workspace],
        );
    }

    /**
     * Configure the Filament admin panel.
     *
     * @throws Exception
     */
    public function panel(Panel $panel): Panel
    {
        $panel
            ->default()
            ->id('app');

        if ($domain = config('app.app_panel_domain')) {
            $panel->domain($domain);
        } else {
            $panel->path(config('app.app_panel_path', 'app'));
        }

        $panel
            ->homeUrl(fn (): string => Dashboard::getUrl())
            ->brandName('Relaticle')
            ->brandLogo(fn (): View|Factory => Auth::user()?->hasVerifiedEmail()
                ? view('filament.app.logo-empty')
                : view('filament.app.logo'))
            ->brandLogoHeight('2.6rem')
            ->login(Login::class)
            ->authGuard('web')
            ->authPasswordBroker('users')
            ->passwordReset(RequestPasswordReset::class, ResetPassword::class)
            ->emailVerification(EmailVerificationPrompt::class, isRequired: config('app.require_email_verification'))
            ->emailChangeVerification()
            ->strictAuthorization()
            /**
             * Search and notifications share one row at the top of the sidebar,
             * above the navigation. AppSidebar is what puts them on the same row
             * rather than in separate slots.
             */
            ->sidebarLivewireComponent(AppSidebar::class)
            ->globalSearch(position: GlobalSearchPosition::Sidebar)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            /** Filament's own suffix helper renders "⌘+K"; the key cap reads better without the plus. */
            ->globalSearchFieldSuffix(fn (): string => Platform::detect() === Platform::Mac ? '⌘K' : 'Ctrl K')
            ->colors($this->panelColors())
            ->viteTheme('resources/css/filament/app/theme.css')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\\Filament\\Clusters')
            ->readOnlyRelationManagersOnResourceViewPagesByDefault(false)
            ->spa()
            ->sidebarWidth('18rem')
            ->maxContentWidth(Width::Full)
            // The socialite entry points answer with a 302 to the provider's own
            // domain, and wire:navigate cannot follow a cross-origin redirect.
            ->spaUrlExceptions([
                '*/auth/redirect/*',
                '*/auth/link/redirect/*',
                '*/auth/confirm/redirect/*',
                '*/email-accounts/redirect/*',
            ])
            ->routes(function () use ($panel): void {
                Route::get('/register', fn (): RedirectResponse => redirect()->to(Filament::getLoginUrl()))
                    ->name('auth.register');
                Route::get('/scheduled-deletion', ScheduledDeletionInterstitial::class)
                    ->middleware([...$panel->getAuthMiddleware(), 'react.pages:'.AccountDeletionController::class.',show'])
                    ->name('scheduled-deletion');
                require base_path('routes/standalone.php');
                Route::post('/timezone', SyncUserTimezoneController::class)
                    ->middleware($panel->getAuthMiddleware())
                    ->name('timezone.sync');

                Route::get('/{tenant}/tasks-board', fn (string $tenant) => redirect()->to(TaskResource::getUrl('board', ['tenant' => $tenant]), status: 301))
                    ->name('tasks-board.redirect');
                Route::get('/{tenant}/opportunities-board', fn (string $tenant) => redirect()->to(OpportunityResource::getUrl('board', ['tenant' => $tenant]), status: 301))
                    ->name('opportunities-board.redirect');

                Route::get('/{tenant}/team/{page?}', fn (string $tenant, ?string $page = null) => redirect()->to(match ($page) {
                    'members' => Members::getUrl(['tenant' => $tenant]),
                    'activity' => ActivityLog::getUrl(['tenant' => $tenant]),
                    'custom-attributes' => CustomAttributes::getUrl(['tenant' => $tenant]),
                    default => EditWorkspace::getUrl(['tenant' => $tenant]),
                }, status: 301))
                    ->where('page', 'members|activity|custom-attributes')
                    ->name('team.redirect');
            })
            ->breadcrumbs(false)
            ->sidebarCollapsibleOnDesktop()
            // Navigation icons stay start-aligned so they hold their column
            // while the sidebar animates; the theme pads the rail so that
            // column is also its centre.
            ->collapsedSidebarWidth('3rem')
            ->navigationGroups([
                NavigationGroup::make()
                    ->label(fn (): string => __('filament/panel.navigation_groups.tasks'))
                    ->icon('lucide-shopping-cart'),
            ])
            ->middleware($this->middlewareStack())
            ->authGuard('web')
            ->authPasswordBroker('users')
            ->authMiddleware($this->authMiddleware())
            ->persistentMiddleware([EnsureAuthenticationComplete::class])
            ->tenantMiddleware([ResumeConnectorAuthorization::class])
            ->tenantMiddleware($this->tenantMiddlewareStack(), isPersistent: true)
            ->plugins([
                $this->customAttributesPlugin(),
                ActivityLogPlugin::make()
                    ->renderers(array_fill_keys(
                        array_column(AppEventPalette::cases(), 'value'),
                        AppEventRenderer::class,
                    ))
                    ->renderers(array_fill_keys(
                        TimelineEventRenderer::events(),
                        TimelineEventRenderer::class,
                    )),
            ])
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): View|Factory => view('filament.auth.developer_login'),
            )
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE,
                fn (): View|Factory => view('filament.auth.login_options'),
            )
            ->renderHook(
                PanelsRenderHook::SIMPLE_LAYOUT_START,
                fn (): View|Factory => view('filament.auth.header'),
                scopes: [
                    Login::class,
                    RequestPasswordReset::class,
                    ResetPassword::class,
                    EmailVerificationPrompt::class,
                ],
            )
            ->renderHook(
                PanelsRenderHook::SIMPLE_LAYOUT_END,
                fn (): View|Factory => view('filament.auth.footer'),
                scopes: [
                    Login::class,
                    RequestPasswordReset::class,
                    ResetPassword::class,
                    EmailVerificationPrompt::class,
                ],
            );

        if (Feature::for(null)->active(EmailIntegration::class)) {
            $panel
                ->discoverResources(in: base_path('packages/EmailIntegration/src/Filament/Resources'), for: 'Relaticle\\EmailIntegration\\Filament\\Resources')
                ->discoverPages(in: base_path('packages/EmailIntegration/src/Filament/Pages'), for: 'Relaticle\\EmailIntegration\\Filament\\Pages');
        }

        $this->discoverPackagePages($panel);
        $this->registerHeadHooks($panel);
        $this->registerTopbarHooks($panel);

        $panel
            // STYLES_AFTER renders past the panel stylesheet, which is what lets the
            // `html[data-accent]` ramps outrank the `:root` defaults it emits.
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): View|Factory => view('filament.app.accent-palettes', [
                    'accents' => AccentColor::cases(),
                ])
            )
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): View|Factory => view('filament.app.appearance-preference')
            )
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): View|Factory => view('filament.app.resizable-width-preferences')
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_START,
                fn (): View|Factory => view('filament.app.sidebar-resize-handle')
            )
            /**
             * The activation checklist lives here rather than on the dashboard
             * so it follows the user into People or Opportunities instead of
             * existing only on Home. SIDEBAR_FOOTER renders after the nav and
             * outside Filament's own conditional footer, so it does not depend
             * on the user menu or notifications being in the sidebar.
             */
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn (): View|Factory => view('filament.app.sidebar-footer')
            )
            /**
             * Only rendered for a signed-in user who has no timezone yet. The guest
             * check matters: the panel's own login and registration pages render this
             * hook too, and there the endpoint could only ever answer 401.
             */
            ->renderHook(
                PanelsRenderHook::BODY_END,
                function (): View|Factory|string {
                    $user = $this->signedInUser();

                    if (! $user instanceof User || $user->timezone !== null) {
                        return '';
                    }

                    return view('filament.app.detect-timezone', ['endpoint' => route('filament.app.timezone.sync')]);
                },
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): View|Factory => view('filament.scripts.identity-confirmation'),
            );

        $this->registerBanners($panel);
        $this->registerInvitationHooks($panel);
        $this->registerTableHooks($panel);
        $this->registerNotifications($panel);

        $panel->userMenuItems([
            $this->accountMenuItems(),
            $this->supportMenuItems(),
            [],
        ]);

        $this->registerTenancy($panel);

        return $panel;
    }

    private function registerTenancy(Panel $panel): void
    {
        $panel
            ->tenant(Workspace::class, slugAttribute: 'slug', ownershipRelationship: 'workspace')
            ->authenticatedTenantRoutes(function (Panel $panel): void {
                require base_path('routes/frame.php');
                require base_path('routes/records.php');
            })
            ->tenantRegistration(CreateWorkspace::class)
            ->tenantProfile(EditWorkspace::class)
            // A negative sort is what puts an item in the group above the
            // workspace switcher, next to Workspace Settings (sort -2), instead
            // of stranding it below the workspace list.
            ->tenantMenuItems([
                'profile' => $this->linkFirstWorkspaceSettingsTab(...),
                Action::make('billing')
                    ->label(fn (): string => __('billing.title'))
                    ->icon('lucide-credit-card')
                    ->sort(-1)
                    ->url(fn (): ?string => EditWorkspace::workspaceBillingUrl())
                    ->visible(fn (): bool => EditWorkspace::workspaceBillingUrl() !== null),
            ]);
    }

    /**
     * @return list<Action>
     */
    private function accountMenuItems(): array
    {
        // Hidden without a bound tenant: the old panel-root fallback sent these
        // to the dashboard, silently abandoning the create-workspace wizard.
        $items = [
            Action::make('settings')
                ->label(fn (): string => __('filament/panel.user_menu.settings'))
                ->icon('lucide-settings')
                ->extraAttributes(['class' => 'max-sm:hidden!'])
                ->visible(fn (): bool => $this->shouldRegisterMenuItem())
                ->url(fn (): string => EditProfile::getUrl()),
            Action::make('phone_settings')
                ->label(fn (): string => __('filament/panel.user_menu.settings'))
                ->icon('lucide-settings')
                ->extraAttributes(['class' => 'sm:hidden!'])
                ->visible(fn (): bool => $this->shouldRegisterMenuItem())
                ->url(fn (): string => AllSettings::getUrl()),
        ];

        if (Features::hasApiFeatures()) {
            $items[] = Action::make('api_tokens')
                ->label(fn (): string => __('access-tokens.user_menu'))
                ->icon('lucide-key')
                ->visible(fn (): bool => $this->shouldRegisterMenuItem())
                ->url(fn (): string => url(AccessTokens::getUrl()));
        }

        return $items;
    }

    /**
     * @return list<class-string>
     */
    private function tenantMiddlewareStack(): array
    {
        return [
            EnsureHostedWorkspaceAccess::class,
            RedirectToWorkspaceSetup::class,
            ApplyTenantScopes::class,
        ];
    }

    /**
     * Support entries for the user menu: every support form type that resolves
     * to a URL, opening its Maxforms form in a new tab. Empty when nothing is
     * configured, so the user menu simply shows no support entries.
     *
     * Everything is resolved lazily: the URL carries the signed-in user and
     * workspace as prefill, and the feature flag is only decided per request.
     * Neither is known while the panel is being configured.
     *
     * @return list<Action>
     */
    private function supportMenuItems(): array
    {
        return array_map(
            fn (SupportFormType $type): Action => Action::make("support_{$type->value}")
                ->label(fn (): string => $type->label())
                ->icon($type->icon())
                ->url(fn (): ?string => $this->supportFormUrl($type))
                ->visible(fn (): bool => $this->supportFormUrl($type) !== null)
                ->openUrlInNewTab(),
            SupportFormType::cases(),
        );
    }

    private function supportFormUrl(SupportFormType $type): ?string
    {
        if (! Feature::active(SupportMenu::class)) {
            return null;
        }

        return resolve(SupportForms::class)->publicUrl($type, $this->supportPrefill());
    }

    /**
     * Context carried into the support form as prefilled hidden fields. Blank
     * values are stripped at the boundary in SupportForms::publicUrl().
     *
     * @return array<string, string>
     */
    private function supportPrefill(): array
    {
        $user = Auth::user();

        return [
            'user_email' => $user->email,
            'user_name' => $user->name,
            'workspace_id' => (string) (Filament::getTenant()?->getKey() ?? ''),
            'source_url' => url()->current(),
            'app_version' => (string) config('app.version', ''),
        ];
    }

    public function shouldRegisterMenuItem(): bool
    {
        $hasVerifiedEmail = Auth::user()?->hasVerifiedEmail();

        return Filament::hasTenancy()
            ? $hasVerifiedEmail && Filament::getTenant()
            : $hasVerifiedEmail;
    }
}
