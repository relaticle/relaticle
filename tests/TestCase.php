<?php

declare(strict_types=1);

namespace Tests;

use App\Features\OnboardSeed;
use App\Features\SetupConversation;
use App\Support\Email\MailExchangers;
use App\Support\Http\HostResolver;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Knuckles\Scribe\ScribeServiceProvider;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportDisablingBackButtonCache\SupportDisablingBackButtonCache;
use Pest\Arch\Repositories\ObjectsRepository;
use ReflectionProperty;
use Spatie\Activitylog\Actions\LogActivityAction;

abstract class TestCase extends BaseTestCase
{
    use WithCachedConfig;
    use WithCachedRoutes;

    /**
     * LogActivityAction keeps its beforeLogging callbacks in a STATIC array that
     * outlives the application. AppServiceProvider appends one per boot, so from
     * the second test in a process the first-registered closure still wins, and
     * it resolves RequestActivityBatch from a container that was flushed at the
     * previous teardown: every activity row gets its own batch_uuid and a single
     * save stops looking like a single save. Clearing here, BEFORE the fresh app
     * boots, leaves exactly this application's closure registered. Clearing in
     * setUp() would be too late and would strip that closure too.
     */
    public function createApplication(): Application
    {
        LogActivityAction::clearBeforeLoggingCallbacks();

        // Scribe marks its translation layer loaded in a static, so a second `scribe:generate`
        // in one process renders against a fresh translator that never received it.
        ScribeServiceProvider::$customTranslationLayerLoaded = false;

        // TrustHosts writes its patterns into Symfony's static Request state, so a test that
        // fakes production would otherwise answer every later request in the worker with a 400.
        Request::setTrustedHosts([]);

        // Livewire sets this static at every component boot and only a finished response clears
        // it, so a test whose component throws stamps no-cache headers on the next test's response.
        SupportDisablingBackButtonCache::$disableBackButtonCache = false;

        // Pest keeps every class ArchTest parsed in this static, over 1 GB, so the worker that ran
        // it crossed the 2 GB limit in a later test.
        new ReflectionProperty(ObjectsRepository::class, 'instance')->setValue(null, null);

        return parent::createApplication();
    }

    protected function fakeExceptions(): void
    {
        Exceptions::fake();
    }

    protected function setUp(): void
    {
        parent::setUp();

        // A controller's set_time_limit() outlives its request in a test worker and kills
        // whichever test is running once the worker has used that much CPU.
        set_time_limit(0);

        Http::preventStrayRequests();
        $this->app->instance(HostResolver::class, new HostResolver(
            fn (string $host): array => filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : [],
        ));
        $this->app->instance(MailExchangers::class, new MailExchangers(fn (): array => []));
        Sleep::fake(syncWithCarbon: true);
        $this->fakeExceptions();

        // InstallCommand shells out to composer, npm and vite. Running those for
        // real cost ~110s and rewrote public/build on every suite run, so any new
        // stray process should fail loudly rather than quietly slow the suite.
        // Only covers the Process facade. Vendor code using Symfony's Process
        // directly is not intercepted.
        Process::preventStrayProcesses();

        // WorkspaceFactory creates personal workspaces, which fire CreateWorkspaceCustomAttributes
        // and seed a full demo workspace, ~91 extra rows per workspace, the majority
        // of every insert this suite performs. Tests that exercise onboarding or
        // read demo data re-enable it explicitly.
        Feature::define(OnboardSeed::class, false);

        // Every personal workspace otherwise opens with a setup conversation,
        // which lands in conversation lists, counts and titles across the chat
        // suite. Onboarding tests re-enable it explicitly.
        Feature::define(SetupConversation::class, false);

        // Browser tests drive a real browser and need the built front-end
        // assets (chat.js registers the `chatEditor` Alpine factory, etc.).
        // Stubbing @vite would leave those scripts out and break the page.
        if (! str_contains(static::class, '\\Browser\\')) {
            $this->withoutVite();
        }
    }
}
