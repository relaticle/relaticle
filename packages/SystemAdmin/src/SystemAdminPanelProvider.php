<?php

declare(strict_types=1);

namespace Relaticle\SystemAdmin;

use Exception;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Livewire\Notifications;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Schemas\Schema;
use Filament\Support\Assets\Js;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\Column;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use Relaticle\Ink\Models\Category;
use Relaticle\Ink\Models\Post;
use Relaticle\SystemAdmin\Auth\RequiredAppAuthentication;
use Relaticle\SystemAdmin\Console\Commands\CheckForUpdatesCommand;
use Relaticle\SystemAdmin\Filament\Pages\Auth\EditProfile;
use Relaticle\SystemAdmin\Filament\Pages\Auth\Login;
use Relaticle\SystemAdmin\Filament\Pages\Dashboard;
use Relaticle\SystemAdmin\Http\Controllers\PasskeyLoginController;
use Relaticle\SystemAdmin\Http\Controllers\PasskeyRegistrationController;
use Relaticle\SystemAdmin\Http\Middleware\DenySearchIndexing;
use Relaticle\SystemAdmin\Http\Middleware\IsolateAuthenticationSession;
use Relaticle\SystemAdmin\Http\Middleware\RequireSecondFactor;
use Relaticle\SystemAdmin\Livewire\ResilientNotifications;
use Relaticle\SystemAdmin\Models\SystemAdministrator;
use Relaticle\SystemAdmin\Models\SystemAdministratorPasskey;
use Relaticle\SystemAdmin\Policies\CategoryPolicy;
use Relaticle\SystemAdmin\Policies\PostPolicy;

final class SystemAdminPanelProvider extends PanelProvider
{
    /**
     * Single source of truth for which ink models the blog policies below cover
     * Both Gate::policy() registration and the Gate::before() guard read from
     * this array, so the two can never drift apart.
     *
     * @var array<class-string, class-string>
     */
    private const array BLOG_MODEL_POLICIES = [
        Post::class => PostPolicy::class,
        Category::class => CategoryPolicy::class,
    ];

    /**
     * Datetime format for this panel. The zone is opt-in per administrator on the
     * profile page and defaults to UTC, because this panel is used to correlate
     * incidents against Horizon, Flare and server logs, which are all UTC.
     *
     * `T` prints the zone the value is actually rendered in, so a timestamp is never
     * ambiguous: an administrator who has opted out of UTC can still see they did,
     * and two administrators in different zones cannot read the same row as the same
     * numbers. This is why the suffix must stay. Dropping it, not the conversion
     * itself, is what would break incident correlation.
     */
    private const string DATE_TIME_FORMAT = 'M j, Y H:i:s T';

    public function register(): void
    {
        parent::register();

        $this->mergeConfigFrom(__DIR__.'/../config/system-admin.php', 'system-admin');

        // Lazy mount-parameter snapshots bypass component lifecycle hooks.
        Livewire::listen('dehydrate', function (Component $component, ComponentContext $context): void {
            $context->addMemo('authContext', IsolateAuthenticationSession::context(request()));
        });

        Livewire::listen('snapshot-verified', function (array $snapshot): void {
            abort_unless(
                ($snapshot['memo']['authContext'] ?? null) === IsolateAuthenticationSession::context(request()),
                419,
            );
        });
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'system-admin');
        $this->commands([CheckForUpdatesCommand::class]);

        // Livewire resolves a component by its class and by its name, so both point at the subclass.
        Livewire::component('filament.livewire.notifications', ResilientNotifications::class);
        Livewire::component(Notifications::class, ResilientNotifications::class);

        // Blog MCP requests are not Filament panel requests, so the panel-scoped
        // policy discovery in AppServiceProvider never sees them.
        foreach (self::BLOG_MODEL_POLICIES as $model => $policy) {
            Gate::policy($model, $policy);
        }

        Action::configureUsing(fn (Action $action): Action => $action->size(Size::Small));
        DeleteAction::configureUsing(fn (DeleteAction $action): DeleteAction => $action->label(__('filament/panel.actions.delete_record')));

        Column::configureUsing(fn (Column $column): Column => $column->toggleable());

        Table::configureUsing(fn (Table $table): Table => $table
            ->defaultDateTimeDisplayFormat(self::DATE_TIME_FORMAT)
            ->reorderableColumns());

        Schema::configureUsing(fn (Schema $schema): Schema => $schema->defaultDateTimeDisplayFormat(self::DATE_TIME_FORMAT));

        // Every policy in this package answers for staff only, but Gate never checks a
        // policy method's parameter type, so a caller of any other type (a customer's
        // User, or an MCP token minted for one) is answered by whatever the method
        // returns. Deny those before Gate reaches the policy: while this panel is
        // current for any of them, and always for the blog models, which resolve
        // globally and so are reachable with no panel at all.
        Gate::before(function (Authenticatable $user, string $ability, array $arguments = []): ?bool {
            if ($user instanceof SystemAdministrator) {
                return null;
            }

            if ($this->isCurrentPanel()) {
                return false;
            }

            $target = $arguments[0] ?? null;
            $modelClass = is_string($target) ? $target : ($target instanceof Model ? $target::class : null);

            return $modelClass !== null && array_key_exists($modelClass, self::BLOG_MODEL_POLICIES)
                ? false
                : null;
        });
    }

    private function isCurrentPanel(): bool
    {
        return Filament::getCurrentPanel()?->getId() === 'sysadmin';
    }

    /**
     * @throws Exception
     */
    public function panel(Panel $panel): Panel
    {
        $panel = $panel->default()->id('sysadmin');

        // Configure domain or path based on environment
        if ($domain = config('app.sysadmin_domain')) {
            $panel->domain($domain);
        } else {
            $panel->path(config('app.sysadmin_path', 'sysadmin'));
        }

        return $panel
            ->login(Login::class)
            ->profile(EditProfile::class)
            ->emailVerification(isRequired: config('app.require_email_verification'))
            // A SuperAdministrator password reaches every customer's data and, through
            // impersonation, a signed-in session as any of them.
            ->multiFactorAuthentication(
                RequiredAppAuthentication::make()->recoverable(),
                isRequired: true,
            )
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireSecondFactor::class)
            ->authGuard('sysadmin')
            ->authPasswordBroker('system_administrators')
            ->strictAuthorization()
            ->spa()
            ->colors([
                'primary' => Color::Indigo,
                'purple' => Color::Purple,
                'indigo' => Color::Indigo,
            ])
            ->brandName('Relaticle System Admin')
            ->discoverResources(in: base_path('packages/SystemAdmin/src/Filament/Resources'), for: 'Relaticle\\SystemAdmin\\Filament\\Resources')
            ->discoverPages(in: base_path('packages/SystemAdmin/src/Filament/Pages'), for: 'Relaticle\\SystemAdmin\\Filament\\Pages')
            ->discoverWidgets(in: base_path('packages/SystemAdmin/src/Filament/Widgets'), for: 'Relaticle\\SystemAdmin\\Filament\\Widgets')
            ->navigationGroups([
                NavigationGroup::make()
                    ->label('Dashboards'),
                NavigationGroup::make()
                    ->label('User Management'),
                NavigationGroup::make()
                    ->label('AI'),
                NavigationGroup::make()
                    ->label('Email'),
                NavigationGroup::make()
                    ->label('CRM'),
                NavigationGroup::make()
                    ->label('Task Management'),
                NavigationGroup::make()
                    ->label('Content'),
            ])
            ->globalSearch()
            ->darkMode()
            ->maxContentWidth('full')
            ->sidebarCollapsibleOnDesktop()
            ->pages([
                Dashboard::class,
            ])
            ->widgets([])
            ->databaseNotifications()
            // Reverb admits the app panel's origin only, and nothing here streams.
            ->broadcasting(false)
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                'auth.context',
                'auth.lifetime:system-admin.session,idle',
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                DenySearchIndexing::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                RequireSecondFactor::class,
                'workspaces.across',
            ], isPersistent: true)
            ->routes(function () use ($panel): void {
                Route::prefix('passkeys')
                    ->name('passkeys.')
                    ->group(function () use ($panel): void {
                        Route::get('/login/options', [PasskeyLoginController::class, 'index'])
                            ->middleware(['guest:sysadmin', 'throttle:passkeys'])
                            ->name('login-options');
                        Route::post('/login', [PasskeyLoginController::class, 'store'])
                            ->middleware(['guest:sysadmin', 'throttle:passkeys'])
                            ->name('login');

                        // Behind the panel's own stack, so registering a passkey is
                        // reachable only once the required second factor is enrolled.
                        Route::get('/options', [PasskeyRegistrationController::class, 'index'])
                            ->middleware([...$panel->getAuthMiddleware(), 'throttle:passkeys'])
                            ->name('options');
                        Route::post('/', [PasskeyRegistrationController::class, 'store'])
                            ->middleware([...$panel->getAuthMiddleware(), 'throttle:passkeys'])
                            ->name('store');
                    });
            })
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): View|string => SystemAdministratorPasskey::hasDedicatedRelyingParty()
                    ? view('system-admin::auth.passkey-login')
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE,
                fn (): View|string => app()->isLocal() && Route::has('loginLinkLogin')
                    ? view('system-admin::auth.login-link', [
                        'userModel' => SystemAdministrator::class,
                        'redirectUrl' => $this->sysadminHomeUrl(),
                    ])
                    : '',
            )
            // The browser loads the published copy: run `php artisan filament:assets` after editing it.
            ->assets([Js::make('payload-guard', __DIR__.'/../resources/js/payload-guard.js')], 'relaticle/system-admin')
            ->viteTheme('resources/css/filament/admin/theme.css');
    }

    private function sysadminHomeUrl(): string
    {
        if ($domain = config('app.sysadmin_domain')) {
            return 'https://'.$domain.'/';
        }

        return url('/'.config('app.sysadmin_path', 'sysadmin'));
    }
}
