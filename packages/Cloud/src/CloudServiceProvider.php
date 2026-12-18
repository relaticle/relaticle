<?php

declare(strict_types=1);

namespace Relaticle\Cloud;

use App\Contracts\Billing as BillingContract;
use App\Contracts\Entitlements;
use App\Enums\Plan;
use App\Events\WorkspaceCreated;
use App\Events\WorkspaceDeleted;
use App\Events\WorkspaceSetupCompleted;
use App\Features\Billing;
use App\Features\Documentation;
use App\Models\User;
use App\Models\Workspace;
use App\Providers\Filament\AppPanelProvider;
use App\Services\NoBilling;
use App\Services\SelfHostedEntitlements;
use App\Support\Http\JsonErrors;
use App\Support\Locales;
use App\Support\Mail\MailPreview;
use Carbon\CarbonImmutable;
use Filament\Auth\Events\Registered;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Cashier\Events\WebhookHandled;
use Laravel\Horizon\Events\MasterSupervisorDeployed;
use Laravel\Horizon\Events\MasterSupervisorLooped;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Relaticle\Cloud\Admin\CloudAdminPlugin;
use Relaticle\Cloud\Admin\Mail\ManagedPlanInvoiceMail;
use Relaticle\Cloud\Analytics\Actions\AssociateAcquisitionWorkspace;
use Relaticle\Cloud\Analytics\Actions\CompleteAcquisitionSetup;
use Relaticle\Cloud\Analytics\Actions\RecordAcquisition;
use Relaticle\Cloud\Analytics\Attribution;
use Relaticle\Cloud\Analytics\Http\Middleware\CaptureAcquisition;
use Relaticle\Cloud\Analytics\Listeners\CaptureSubscriptionOutcome;
use Relaticle\Cloud\Billing\Commands\AnnounceInactivityRuleCommand;
use Relaticle\Cloud\Billing\Commands\ProcessTrialsCommand;
use Relaticle\Cloud\Billing\Commands\ReconcileSubscriptionPaymentsCommand;
use Relaticle\Cloud\Billing\Commands\ScheduleInactiveTrialDeletionsCommand;
use Relaticle\Cloud\Billing\Filament\Billing as BillingPage;
use Relaticle\Cloud\Billing\Filament\BillingPanelHooks;
use Relaticle\Cloud\Billing\Jobs\RefreshRenewal;
use Relaticle\Cloud\Billing\Listeners\CancelInactivityDeletionOnLogin;
use Relaticle\Cloud\Billing\Listeners\SendInactiveWorkspaceDeletedMail;
use Relaticle\Cloud\Billing\Listeners\SyncPlanOnStripeSubscriptionChange;
use Relaticle\Cloud\Billing\Livewire\UpgradeModal;
use Relaticle\Cloud\Billing\Mail\InactiveWorkspaceDeletedMail;
use Relaticle\Cloud\Billing\Mail\InactiveWorkspaceDeletionReminderMail;
use Relaticle\Cloud\Billing\Mail\InactiveWorkspaceDeletionWarningMail;
use Relaticle\Cloud\Billing\Mail\InactivityRuleNoticeMail;
use Relaticle\Cloud\Billing\Mail\ProEndedMail;
use Relaticle\Cloud\Billing\Mail\ProTrialEndingSoonMail;
use Relaticle\Cloud\Billing\Notifications\ManagedInvoiceOverdueNotification;
use Relaticle\Cloud\Billing\Notifications\PaymentFailedNotification;
use Relaticle\Cloud\Billing\StripeBilling;
use Relaticle\Cloud\Blog\BlogMcpStreams;
use Relaticle\Cloud\Blog\Jobs\GenerateBlogCover;
use Relaticle\Cloud\Commands\BlogMcpCommand;
use Relaticle\Cloud\Console\Commands\BackfillBlogCoversCommand;
use Relaticle\Cloud\Console\Commands\ClearRenderedBlogCacheCommand;
use Relaticle\Cloud\Console\Commands\DeployCheckCommand;
use Relaticle\Cloud\Console\Commands\SyncGoodUsersCommand;
use Relaticle\Cloud\Docs\Console\DocsReportCommand;
use Relaticle\Cloud\Docs\Console\ExportSearchRecordsCommand;
use Relaticle\Cloud\Docs\Facts\CloudFacts;
use Relaticle\Cloud\Docs\Http\Controllers\DocsNotFoundController;
use Relaticle\Cloud\Docs\Listeners\RecordDocsSearchMiss;
use Relaticle\Cloud\Docs\Models\DocFeedback;
use Relaticle\Cloud\Docs\Models\DocSearchGap;
use Relaticle\Cloud\Docs\Support\DocsMcpLinks;
use Relaticle\Cloud\Entitlements\PlanEntitlements;
use Relaticle\Cloud\Marketing\Console\Commands\GenerateSitemapCommand;
use Relaticle\Cloud\Marketing\Console\Commands\ReportStaleCompetitorFactsCommand;
use Relaticle\Cloud\Marketing\Http\Controllers\AssistantPagesController;
use Relaticle\Cloud\Marketing\Http\Middleware\AddVaryAcceptHeader;
use Relaticle\Cloud\Marketing\Http\Middleware\SetPublicLocale;
use Relaticle\Cloud\Marketing\Mail\NewContactSubmissionMail;
use Relaticle\Cloud\Marketing\Services\DockerHubService;
use Relaticle\Cloud\Marketing\Services\GitHubService;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Events\DocsSearchMissed;
use Relaticle\Documentation\Facts\DocFacts;
use Relaticle\Enrichment\Data\LinkedInSuggestion;
use Relaticle\Enrichment\LinkedInReview;
use Relaticle\Ink\Models\Post;
use RuntimeException;
use Spatie\Health\Checks\Checks\PingCheck;
use Spatie\Health\Facades\Health;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class CloudServiceProvider extends ServiceProvider
{
    private const string APP_THEME = 'packages/Cloud/resources/css/filament/app/theme.css';

    public function register(): void
    {
        $this->app->bind(BlogMcpStreams::class, static fn (): BlogMcpStreams => new BlogMcpStreams(STDIN, STDOUT));
        $this->app->bind(Entitlements::class, static fn (Application $app): Entitlements => Feature::active(Billing::class)
            ? $app->make(PlanEntitlements::class)
            : $app->make(SelfHostedEntitlements::class));

        $this->app->bind(BillingContract::class, static fn (Application $app): BillingContract => Feature::active(Billing::class)
            ? $app->make(StripeBilling::class)
            : $app->make(NoBilling::class));

        $this->callAfterResolving(DocFacts::class, CloudFacts::register(...));

        $this->mergeConfigFrom(__DIR__.'/../config/comparisons.php', 'comparisons');
        $this->mergeConfigFrom(__DIR__.'/../config/analytics.php', 'analytics');
        $this->mergeConfigFrom(__DIR__.'/../config/marketing.php', 'marketing');
        $this->mergeConfigFrom(__DIR__.'/../config/self_hosted.php', 'self_hosted');
        $this->mergeConfigFrom(__DIR__.'/../config/hq.php', 'hq');

        $this->configureWorkers();
        $this->configureBlog();

        // Laravel finds errors::404 under each view path, so this root holds error pages only.
        config(['view.paths' => array_values(array_unique([...config('view.paths', []), __DIR__.'/../resources/views/overrides']))]);

        $this->aliasPreMoveClassNames();
        $this->extendAppPanel();
        $this->extendSystemAdminPanel();
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'cloud');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'cloud');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->configureAnalytics();

        $this->loadRoutesFrom(__DIR__.'/../routes/webhooks.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/self-hosted.php');
        $this->registerMarketingRoutes();
        $this->registerDocsRoutes();

        if (config('app.health_checks_enabled')) {
            Health::checks([
                ...(config('queue.default') === 'cloud' ? [] : [WorkerCapacityCheck::new()]),
                PingCheck::new()->name('Homepage')->url(url()->getPublicUrl('/').'/')->timeout(5),
                PingCheck::new()->name('Sign in')->url(url()->getAppUrl('login'))->timeout(5),
            ]);
        }

        Blade::componentNamespace('Relaticle\\Cloud\\Marketing\\View\\Components', 'cloud');
        $this->speakTheLanguageOfALocalizedNotFound();

        Livewire::component('app.billing.upgrade-modal', UpgradeModal::class);
        Livewire::component('App\\Filament\\Pages\\Billing', BillingPage::class);

        Event::listen(WebhookHandled::class, [SyncPlanOnStripeSubscriptionChange::class, 'handle']);
        Event::listen(WebhookHandled::class, [CaptureSubscriptionOutcome::class, 'handle']);
        Event::listen(Login::class, [CancelInactivityDeletionOnLogin::class, 'handle']);
        Event::listen(WorkspaceDeleted::class, [SendInactiveWorkspaceDeletedMail::class, 'handle']);
        Event::listen(DocsSearchMissed::class, [RecordDocsSearchMiss::class, 'handle']);

        $this->commands([ProcessTrialsCommand::class, ReconcileSubscriptionPaymentsCommand::class, ScheduleInactiveTrialDeletionsCommand::class, AnnounceInactivityRuleCommand::class, GenerateSitemapCommand::class, ReportStaleCompetitorFactsCommand::class, BlogMcpCommand::class, BackfillBlogCoversCommand::class, ClearRenderedBlogCacheCommand::class, ExportSearchRecordsCommand::class, DocsReportCommand::class, SyncGoodUsersCommand::class]);
        $this->registerBlogPreviewRoute();
        Post::saved(static function (Post $post): void {
            $source = $post->getAttribute('featured_image');
            if ($source && $post->isDirty('featured_image')) {
                DB::afterCommit(static fn (): PendingDispatch => dispatch(new GenerateBlogCover($source)));
            }
        });

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('billing:process-trials')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
            $schedule->command('billing:reconcile-subscription-payments --force')->hourly()->withoutOverlapping()->onOneServer();
            $schedule->command('billing:schedule-inactive-deletions')->dailyAt('02:00')->withoutOverlapping()->onOneServer();
            $schedule->command('app:generate-sitemap')->daily()->onOneServer();
            $schedule->command('model:prune', ['--model' => [DocFeedback::class, DocSearchGap::class]])->daily()->onOneServer();

            if (filled(config('hq.workspace_id'))) {
                $schedule->command('cloud:sync-good-users', ['--force'])->dailyAt('05:00')->withoutOverlapping()->onOneServer();
            }
        });

        $this->linkWebsiteFromCore();
        $this->registerMailPreviews();
        $this->registerCommunityCounts();
    }

    private function configureWorkers(): void
    {
        // Each single-queue supervisor can reach its maximum with one waiting job.
        foreach (config('horizon.environments.production') as $name => $supervisor) {
            [$min, $max] = match ($supervisor['queue'][0]) {
                'emails-priority' => [3, 3],
                'emails-bulk' => [2, 2],
                'emails-sync', 'chat' => [1, 2],
                default => [1, 1],
            };
            config([
                "horizon.environments.production.{$name}.minProcesses" => $min,
                "horizon.environments.production.{$name}.maxProcesses" => $max,
            ]);
        }

        if (! laravel_cloud()) {
            $this->commands([DeployCheckCommand::class]);
        }

        if (! $this->app->environment('production')) {
            return;
        }

        Event::listen(MasterSupervisorDeployed::class, static function (): void {
            RateLimiter::hit('health:horizon-starts', 300);
        });

        if (laravel_cloud()) {
            return;
        }

        Event::listen(MasterSupervisorLooped::class, WorkerCapacityCheck::sample(...));
        Event::listen(CommandStarting::class, static function (CommandStarting $event): void {
            if ($event->command === 'down' && Artisan::call('deploy:check', ['--paused' => true]) !== 0) {
                throw new RuntimeException('Maintenance blocked. Use bin/deploy.sh maintenance. '.Artisan::output());
            }
        });
    }

    private function configureAnalytics(): void
    {
        Route::pushMiddlewareToGroup('web', CaptureAcquisition::class);

        Event::listen(Registered::class, static function (Registered $event): void {
            $user = $event->getUser();

            if ($user instanceof User && request()->hasSession() && ! Attribution::optedOut(request())) {
                resolve(RecordAcquisition::class)->execute($user, session('analytics.acquisition'));
                DB::afterCommit(static fn () => session()->forget('analytics.acquisition'));
            }
        });

        Event::listen(Verified::class, static function (Verified $event): void {
            if ($event->user instanceof User && request()->hasSession()) {
                DB::afterCommit(static fn () => session()->put('fathom.track_email_verified', (string) Str::uuid()));
            }
        });

        Event::listen(WorkspaceCreated::class, static function (WorkspaceCreated $event): void {
            resolve(AssociateAcquisitionWorkspace::class)->execute($event->workspace);
        });

        Event::listen(WorkspaceSetupCompleted::class, static function (WorkspaceSetupCompleted $event): void {
            resolve(CompleteAcquisitionSetup::class)->execute($event->workspace);

            if (request()->hasSession()) {
                session()->put('fathom.track_setup_completed', (string) Str::uuid());
            }
        });
    }

    private function configureBlog(): void
    {
        // Ink registers its routes from packageBooted(), after every register(), before Pennant is bound:
        // read the config key App\Features\Blog resolves from.
        config([
            'ink.features.public_routes' => (bool) config('relaticle.features.blog', false),
            'ink.features.mcp' => false,
            'ink.locales' => LocalizedUrl::locales(),
            'ink.default_locale' => LocalizedUrl::DEFAULT_LOCALE,
            'ink.middleware' => array_values(array_unique([...config('ink.middleware', ['web']), AddVaryAcceptHeader::class, SetPublicLocale::class])),
            'ink.views' => [
                'index' => 'cloud::blog.index',
                'show' => 'cloud::blog.show',
                'category' => 'cloud::blog.index',
                'tag' => 'cloud::blog.index',
                'preview' => 'cloud::blog.preview',
                'feed' => 'cloud::blog.feed',
            ],
        ]);
    }

    private function registerBlogPreviewRoute(): void
    {
        if (! config('ink.features.public_routes')) {
            $this->loadRoutesFrom(base_path('vendor/relaticle/ink/routes/preview.php'));
        }
    }

    private function speakTheLanguageOfALocalizedNotFound(): void
    {
        View::composer('errors::404', static function (): void {
            $locale = LocalizedUrl::localeOfPath(request()->path());

            if ($locale !== null) {
                Locales::apply($locale);
            }
        });
    }

    private function registerMarketingRoutes(): void
    {
        $this->registerGlobalRoutes();
        $this->registerLocalizedRoutes(__DIR__.'/../routes/marketing.php');
    }

    private function registerDocsRoutes(): void
    {
        if (! Feature::for(null)->active(Documentation::class)) {
            return;
        }

        $this->registerLocalizedRoutes(__DIR__.'/../routes/docs.php');

        RateLimiter::for('docs-mcp', static fn (Request $request): Limit => Limit::perMinute(60)->by('docs-mcp:'.$request->ip()));
        RateLimiter::for('docs-search-gaps', static fn (Request $request): array => [
            Limit::perMinute(10)->by('docs-search-gaps:'.$request->ip()),
            Limit::perDay(200)->by('docs-search-gaps-day:'.$request->ip()),
        ]);

        // Outside the web group: an MCP client sends no CSRF token and keeps no session.
        $this->loadRoutesFrom(__DIR__.'/../routes/ai.php');

        config(['documentation.mcp_url' => url()->getPublicUrl(DocsMcpLinks::PATH)]);

        $this->renderMissingDocsPagesInTheShell();
    }

    // A route fallback only sees URLs no route matched, and most docs misses are a controller's abort(404).
    private function renderMissingDocsPagesInTheShell(): void
    {
        $this->callAfterResolving(Handler::class, static function (Handler $handler): void {
            $handler->renderable(static function (NotFoundHttpException $exception, Request $request): ?Response {
                $area = DocsNotFoundController::areaOf($request->path());

                return $area === null || JsonErrors::for($request) ? null : resolve(DocsNotFoundController::class)($request, $area);
            });
        });
    }

    private function registerGlobalRoutes(): void
    {
        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/global.php');
        });
    }

    private function registerLocalizedRoutes(string $file): void
    {
        Route::middleware(['web', SetPublicLocale::class.':'.LocalizedUrl::DEFAULT_LOCALE])->group(function () use ($file): void {
            $this->loadRoutesFrom($file);
        });

        foreach (array_diff(LocalizedUrl::locales(), [LocalizedUrl::DEFAULT_LOCALE]) as $locale) {
            Route::middleware(['web', SetPublicLocale::class.':'.$locale])
                ->prefix($locale)
                ->name("{$locale}.")
                ->group(function () use ($file): void {
                    $this->loadRoutesFrom($file);
                });
        }
    }

    private function linkWebsiteFromCore(): void
    {
        config([
            'relaticle.legal.privacy_url' => config('relaticle.legal.privacy_url') ?: url()->getPublicUrl('privacy-policy'),
            'relaticle.legal.terms_url' => config('relaticle.legal.terms_url') ?: url()->getPublicUrl('terms-of-service'),
            'relaticle.legal.contact_url' => config('relaticle.legal.contact_url') ?: url()->getPublicUrl('contact'),
            'documentation.public_url' => url()->getPublicUrl(),
            'chat.chatgpt_plugin_url' => config('chat.chatgpt_plugin_url') ?: AssistantPagesController::CHATGPT_PLUGIN_URL,
        ]);
    }

    private function extendAppPanel(): void
    {
        Panel::configureUsing(static function (Panel $panel): void {
            if ($panel->getId() !== 'app') {
                return;
            }

            $panel
                ->pages([BillingPage::class])
                ->bootUsing(static fn (Panel $panel): Panel => $panel->viteTheme(self::APP_THEME))
                ->renderHook(PanelsRenderHook::BODY_END, static fn (): string => resolve(BillingPanelHooks::class)->upgradeModal())
                ->renderHook(AppPanelProvider::SIDEBAR_FOOTER_ACTIONS, static fn (): string => resolve(BillingPanelHooks::class)->sidebarBilling());
        });
    }

    private function extendSystemAdminPanel(): void
    {
        Panel::configureUsing(static function (Panel $panel): void {
            if ($panel->getId() !== 'sysadmin') {
                return;
            }

            $panel->plugin(new CloudAdminPlugin);
        });
    }

    private function aliasPreMoveClassNames(): void
    {
        // Stored bell rows and queued mail and job payloads name these pre-move classes. Queued notifications
        // still lose their private properties under a new class name, so the deploy drains the queue first.
        $aliases = [
            'App\Notifications\PaymentFailedNotification' => PaymentFailedNotification::class,
            'App\Notifications\ManagedInvoiceOverdueNotification' => ManagedInvoiceOverdueNotification::class,
            'App\Mail\ProEndedMail' => ProEndedMail::class,
            'App\Mail\ProTrialEndingSoonMail' => ProTrialEndingSoonMail::class,
            'App\Jobs\RefreshManagedRenewal' => RefreshRenewal::class,
            'Relaticle\Cloud\Billing\Jobs\RefreshManagedRenewal' => RefreshRenewal::class,
            'Relaticle\SystemAdmin\Mail\ManagedPlanInvoiceMail' => ManagedPlanInvoiceMail::class,
            'App\Mail\NewContactSubmissionMail' => NewContactSubmissionMail::class,
            // A review lives ten minutes in Redis, so these two matter only across the deploy that moved them.
            'Relaticle\Cloud\Enrichment\LinkedInReview' => LinkedInReview::class,
            'Relaticle\Cloud\Enrichment\Data\LinkedInSuggestion' => LinkedInSuggestion::class,
        ];

        spl_autoload_register(static function (string $class) use ($aliases): void {
            if (isset($aliases[$class])) {
                class_alias($aliases[$class], $class);
            }
        });
    }

    private function registerMailPreviews(): void
    {
        MailPreview::register('trial-ending', static function (User $owner, Workspace $workspace): Mailable {
            $workspace->setRelation('owner', $owner);

            return new ProTrialEndingSoonMail($workspace, $workspace->trial_ends_at ?? now()->addDays(3));
        });

        MailPreview::register('trial-ended', static fn (User $owner, Workspace $workspace): Mailable => ProEndedMail::afterTrial(self::pausedTrial($workspace)));

        MailPreview::register('extension-ended', static fn (User $owner, Workspace $workspace): Mailable => ProEndedMail::afterTrial(self::pausedTrial($workspace, now()->subWeek())));

        MailPreview::register('subscription-ended', static fn (User $owner, Workspace $workspace): Mailable => ProEndedMail::afterSubscription($workspace));

        MailPreview::register('inactive-deletion-warning', static function (User $owner, Workspace $workspace): Mailable {
            $workspace->setRelation('owner', $owner);

            return new InactiveWorkspaceDeletionWarningMail($workspace, now()->addDays(14), now()->subDays(46));
        });

        MailPreview::register('inactive-deletion-reminder', static function (User $owner, Workspace $workspace): Mailable {
            $workspace->setRelation('owner', $owner);

            return new InactiveWorkspaceDeletionReminderMail($workspace, now()->addDays(5));
        });

        MailPreview::register('inactivity-rule-notice', static function (User $owner, Workspace $workspace): Mailable {
            $workspace->setRelation('owner', $owner);

            return new InactivityRuleNoticeMail($workspace, now()->addDays(60));
        });

        MailPreview::register('inactive-deleted', static fn (User $owner, Workspace $workspace): Mailable => new InactiveWorkspaceDeletedMail($workspace->name));

        MailPreview::register('contact-submission', static fn (): Mailable => new NewContactSubmissionMail([
            'name' => 'Ana Reyes',
            'email' => 'ana@acme-robotics.example',
            'company' => 'Acme Robotics',
            'message' => 'We are evaluating CRMs for a 12-person sales workspace and need SSO. Can we talk this week?',
        ]));
    }

    private static function pausedTrial(Workspace $workspace, ?CarbonImmutable $extendedAt = null): Workspace
    {
        return $workspace->forceFill([
            'plan' => Plan::Baseline,
            'trial_ends_at' => null,
            'pro_trial_used_at' => now()->subDay(),
            'trial_extended_at' => $extendedAt,
            'scheduled_deletion_at' => null,
        ]);
    }

    private function registerCommunityCounts(): void
    {
        View::composer(['cloud::components.layout.community-links', 'cloud::marketing.home.partials.hero', 'cloud::marketing.home.partials.community', 'cloud::marketing.press', 'cloud::marketing.about', 'cloud::marketing.self-hosted', 'cloud::marketing.pricing'], static function (ViewContract $view): void {
            $gitHubService = resolve(GitHubService::class);

            $view->with([
                'githubStars' => $gitHubService->getStarsCount(),
                'formattedGithubStars' => $gitHubService->getFormattedStarsCount(),
            ]);
        });

        View::composer(['cloud::marketing.home.partials.community', 'cloud::marketing.self-hosted'], static function (ViewContract $view): void {
            $view->with('formattedDockerPulls', resolve(DockerHubService::class)->getFormattedPullCount());
        });
    }
}
