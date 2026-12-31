<?php

declare(strict_types=1);

namespace Relaticle\Chat;

use App\Contracts\AiCredits;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Events\AgentFailed;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\ProviderFailedOver;
use Laravel\Ai\Events\StepFailed;
use Laravel\Ai\Events\ToolFailed;
use Relaticle\Chat\Commands\ChatHealthCommand;
use Relaticle\Chat\Commands\ChatModelsCommand;
use Relaticle\Chat\Commands\ExpirePendingActionsCommand;
use Relaticle\Chat\Commands\PurgeUnsentAttachmentsCommand;
use Relaticle\Chat\Commands\ReleaseOrphanedReservationsCommand;
use Relaticle\Chat\Commands\ResetCreditsCommand;
use Relaticle\Chat\Listeners\EnsureMemberOnToolCallListener;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Services\MeteredAiCredits;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Chat\Settings\ChatSettings;
use Relaticle\Chat\Storage\SupersededAwareConversationStore;
use Relaticle\Chat\Support\AgentRunTelemetry;
use Relaticle\Chat\Support\ChatTelemetry;
use Relaticle\Chat\Support\SignedOutDrafts;

final class ChatServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/chat.php', 'chat');

        $this->app->singleton(ModelRegistry::class);
        $this->app->bind(AiCredits::class, MeteredAiCredits::class);

        $this->registerRoutes();

        // Replace laravel/ai's store so superseded (regenerated/edited-away)
        // turns disappear from the agent's history, not just the UI.
        $this->app->singleton(ConversationStore::class, fn (): SupersededAwareConversationStore => new SupersededAwareConversationStore(
            config('ai.conversations.connection'),
        ));
    }

    public function boot(): void
    {
        Relation::morphMap(['agent_conversation' => AgentConversation::class]);

        $this->applyStoredSettings();
        $this->registerCommands();
        $this->registerChannels();
        $this->registerViews();
        $this->registerMigrations();
        Event::listen(Logout::class, static fn () => SignedOutDrafts::mark());
        $this->registerInsightsCacheInvalidation();
        $this->registerRunTelemetry();
    }

    /**
     * Push the runtime-editable model catalog over the config seed defaults.
     *
     * Guarded because the settings table does not exist on a fresh install's
     * first `migrate`, nor while the app boots to run that migration; until then
     * the config values in chat.php simply stay in force. Runs before
     * ModelRegistry can be resolved (it is a singleton that reads config once in
     * its constructor), which is why this is the first line of boot().
     */
    private function applyStoredSettings(): void
    {
        rescue(fn () => config(resolve(ChatSettings::class)->toConfig()), report: false);
    }

    /**
     * Correlate a failed turn to the step or tool that killed it, which the
     * job-level failure hook cannot see.
     */
    private function registerRunTelemetry(): void
    {
        Event::listen(
            [AgentFailed::class, StepFailed::class, ToolFailed::class],
            AgentRunTelemetry::class,
        );
        Event::listen(InvokingTool::class, EnsureMemberOnToolCallListener::class);
        Event::listen(static function (ProviderFailedOver $event): void {
            ChatTelemetry::providerFailed($event->exception, $event->model);
        });
    }

    private function registerCommands(): void
    {
        $this->commands([
            ChatHealthCommand::class,
            ChatModelsCommand::class,
            ExpirePendingActionsCommand::class,
            PurgeUnsentAttachmentsCommand::class,
            ReleaseOrphanedReservationsCommand::class,
            ResetCreditsCommand::class,
        ]);
    }

    /**
     * Registered from register(), not boot(), and pinned to the app panel's own
     * domain when there is one. Both halves are load-bearing in production,
     * where the panel is subdomain-routed (APP_PANEL_DOMAIN) and its tenant
     * routes lose the "/app" prefix: `{tenant:slug}/{resource}/{record}` then
     * reads `/r/people/{id}` as tenant "r" plus the People resource, and every
     * chip in a transcript 404s.
     *
     * - RouteCollection::get() returns every domain route ahead of every
     *   domainless one, so an unqualified chat route loses to the panel no
     *   matter which provider registered first.
     * - Filament registers panel routes from its own vendor provider's boot(),
     *   which runs before every app provider's boot(), so a chat route added
     *   during boot is always the later of the two.
     *
     * Both "r" and "chat" are reserved workspace slugs, so no legitimate tenant URL
     * can live under either prefix and winning the match here is correct.
     * tests/Feature/Routing/AppPanelRoutingTest.php pins both routing modes.
     */
    private function registerRoutes(): void
    {
        $route = Route::middleware('web');

        if (is_string($domain = config('app.app_panel_domain')) && $domain !== '') {
            $route->domain($domain);
        }

        $route->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/chat.php');
        });
    }

    private function registerChannels(): void
    {
        require __DIR__.'/../routes/channels.php';
    }

    private function registerViews(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'chat');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'chat');
    }

    private function registerMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    private function registerInsightsCacheInvalidation(): void
    {
        $invalidate = function (Model $model): void {
            $workspaceId = $model->getAttribute('workspace_id');
            if (is_string($workspaceId) || is_int($workspaceId)) {
                Cache::forget("crm_insights_{$workspaceId}");
            }
        };

        foreach ([Company::class, People::class, Opportunity::class, Task::class, Note::class] as $model) {
            $model::saved($invalidate);
            $model::deleted($invalidate);
        }
    }
}
