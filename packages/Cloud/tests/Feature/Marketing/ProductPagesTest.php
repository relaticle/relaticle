<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Features\Billing as BillingFeature;
use App\Features\Documentation;
use App\Features\EmailIntegration;
use App\Models\Workspace;
use Illuminate\Support\Number;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Actions\StoreChatAttachment;
use Relaticle\Chat\Agents\CrmAssistant;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Enums\ProposalOutcome;
use Relaticle\Cloud\CloudServiceProvider;
use Symfony\Component\DomCrawler\Crawler;

mutates(CloudServiceProvider::class);

function relaPageAnswers(string $html): string
{
    return (new Crawler($html))->filter('#ai-faq')->text();
}

it('renders the Rela page with verified capability claims', function (): void {
    $html = $this->get('/ai')->assertOk()->getContent();

    expect($html)->toContain(config('chat.assistant_name'))
        ->and($html)->toContain(__('MCP server'))
        ->and($html)->toContain('"FAQPage"')
        ->and($html)->toContain('"BreadcrumbList"');
});

it('describes the Cloud Pro trial when billing is on', function (): void {
    withHostedBilling();

    $html = $this->get('/ai')->assertOk()->getContent();

    expect(relaPageAnswers($html))->toContain(Workspace::PRO_TRIAL_DAYS.'-day')
        ->and(relaPageAnswers($html))->toContain(Number::format(Plan::Pro->credits()).'-credit')
        ->and($html)->not->toContain(Number::format(Plan::Baseline->credits()).'-credit')
        ->and($html)->not->toContain('every workspace, free or paid');
});

it('says AI credits are not metered when billing is off', function (): void {
    Feature::define(BillingFeature::class, false);

    $html = $this->get('/ai')->assertOk()->getContent();

    expect(relaPageAnswers($html))->not->toContain(Workspace::PRO_TRIAL_DAYS.'-day')
        ->and($html)->not->toContain(Number::format(Plan::Pro->credits()).'-credit')
        ->and($html)->not->toContain(Number::format(Plan::Baseline->credits()).'-credit');
});

it('offers every model without a plan gate when billing is off', function (): void {
    Feature::define(BillingFeature::class, false);
    $withoutBilling = relaPageAnswers($this->get('/ai')->assertOk()->getContent());

    Feature::define(BillingFeature::class, true);
    Feature::purge(BillingFeature::class);
    $withBilling = relaPageAnswers($this->get('/ai')->assertOk()->getContent());

    expect($withoutBilling)->not->toBe('')
        ->and($withoutBilling)->not->toBe($withBilling);
});

it('describes batch approval as leaving out records, matching how the service resolves batches', function (): void {
    $html = $this->get('/ai')->assertOk()->getContent();

    expect($html)->not->toContain('all-or-nothing')
        ->and($html)->not->toContain('no partial approval');
});

it('shows an expired proposal as its own settled line, never under an applied receipt', function (): void {
    $expired = ProposalOutcome::Expired->label();
    $control = (new Crawler((string) $this->get('/ai')->assertOk()->getContent()))->filter('[data-ai-control="approval"]');
    $settled = $control->filter('[data-mock-settled]')->reduce(fn (Crawler $line): bool => str_contains($line->text(), $expired));

    expect($settled)->toHaveCount(1)
        ->and(substr_count($control->text(), $expired))->toBe(1);
});

it('names the assistant from config rather than a hardcoded literal', function (): void {
    config()->set('chat.assistant_name', 'Testbot');

    $this->get('/ai')->assertOk()->assertSee('Testbot');
});

it('renders the ask playground at the #demo anchor the hero points to', function (): void {
    $html = $this->get('/ai')->assertOk()->getContent();
    $demo = (new Crawler($html))->filter('#demo');

    expect($demo)->toHaveCount(1)
        ->and($demo->filter('[data-ai-scenario]'))->toHaveCount(3)
        ->and($demo->filter('[data-ai-batch-card]'))->toHaveCount(1)
        ->and($demo->filter('[data-ai-batch-save]'))->toHaveCount(1)
        ->and($demo->filter('[data-ai-create-card]'))->toHaveCount(1)
        ->and($demo->filter('[data-ai-create-confirm]'))->toHaveCount(1)
        ->and($html)->toContain(ProposalEntity::Opportunity->batchSummary(PendingActionOperation::Update, 3))
        ->and($html)->not->toContain('Approve or discard the proposal to keep chatting')
        ->and($html)->not->toContain('bg-amber-500 text-white');
});

it('quotes a line the assistant instructions really contain', function (): void {
    $quote = (new Crawler($this->get('/ai')->assertOk()->getContent()))->filter('[data-ai-open-rules] blockquote')->text();
    $rule = trim($quote, " \u{201C}\u{201D}");

    expect($rule)->not->toBe('')
        ->and((string) resolve(CrmAssistant::class)->instructions())->toContain($rule);
});

it('shows a plan, a docs answer and an email proposal as product fragments', function (): void {
    Feature::activate([Documentation::class, EmailIntegration::class]);

    $html = $this->get('/ai')->assertOk()->getContent();
    $page = new Crawler($html);

    expect($page->filter('[data-ai-plan-step]')->count())->toBeBetween(2, (int) config('chat.max_plan_steps'))
        ->and($page->filter('[data-ai-docs-answer]'))->toHaveCount(1)
        ->and($page->filter('[data-ai-email]'))->toHaveCount(1)
        ->and($html)->not->toContain(__('Approved together, in order'))
        ->and($html)->toContain(route('help.show', ['category' => 'ai-assistant', 'slug' => 'connect-claude-or-chatgpt']));
});

it('leaves the email showcase out when email integration is off', function (): void {
    Feature::deactivate(EmailIntegration::class);

    expect($this->get('/ai')->assertOk()->getContent())->not->toContain('data-ai-email');
});

it('lists no limit that is really a capability', function (): void {
    $html = $this->get('/ai')->assertOk()->getContent();

    expect($html)->not->toContain('It proposes each email on a card')
        ->and($html)->not->toContain('cannot import a file');
});

it('says Rela searches the web only after the user allows it', function (): void {
    $html = $this->get('/ai')->assertOk()->getContent();

    expect($html)->not->toContain('cannot open a web page')
        ->and($html)->not->toContain('Reading never needs your approval');
});

it('says Rela takes an attached file and hands a bigger CSV to the import wizard', function (): void {
    $answers = relaPageAnswers($this->get('/ai')->assertOk()->getContent());

    expect($answers)->toContain(intdiv(StoreChatAttachment::MAX_KILOBYTES, 1024).' MB')
        ->and($answers)->toMatch('/\b'.config('chat.max_batch_size').'\b/');
});

it('builds its own walkthrough instead of replaying the homepage mockup', function (): void {
    $html = $this->get('/ai')->assertOk()->getContent();

    expect($html)->not->toContain('heroChat()')
        ->and($html)->not->toContain('hero-chat-animate');
});

it('renders the self-hosted page with the real quick start', function (): void {
    $html = $this->get('/self-hosted')->assertOk()->getContent();

    expect($html)->toContain('docker compose up -d')
        ->and($html)->toContain('AGPL')
        ->and($html)->toContain(__('Ollama'))
        ->and($html)->toContain('"FAQPage"');
});

it('tells self-hosters their provider key is not metered', function (): void {
    $this->get('/self-hosted')
        ->assertOk()
        ->assertDontSee('still meters');
});

it('links the full self-hosting guide', function (): void {
    $this->get('/self-hosted')->assertOk()->assertSee('/developers/self-hosting');
});

it('offers a copy control whose payload is runnable shell without prompt glyphs', function (): void {
    $html = $this->get('/self-hosted')->assertOk()->getContent();

    expect($html)->toContain(__('Copy'))
        ->and($html)->toContain('navigator.clipboard.writeText')
        ->and($html)->toContain('select-none');
});

it('keeps the comment marker selectable so a select-and-copy stays runnable shell', function (): void {
    $html = $this->get('/self-hosted')->assertOk()->getContent();

    expect($html)->toContain('<span>#</span>')
        ->and($html)->not->toContain('<span class="select-none" aria-hidden="true">#</span>');
});

it('renders the install with shell-generated secrets before the browser generates its own', function (): void {
    $html = $this->get('/self-hosted')->assertOk()->getContent();

    expect($html)->toContain('APP_KEY=base64:$(openssl rand -base64 32)')
        ->and($html)->toContain('DB_PASSWORD=$(openssl rand -hex 24)')
        ->and($html)->toContain('APP_URL=https://crm.example.com')
        ->and($html)->toContain('docker compose exec app php artisan make:filament-user')
        ->and($html)->toContain('data-self-hosted-host')
        ->and($html)->toContain('https://crm.example.com/app');
});

it('tells self-hosters the stack serves plain HTTP and links the reverse proxy guide', function (): void {
    $html = $this->get('/self-hosted')->assertOk()->getContent();

    expect($html)->toContain('data-self-hosted-tls')
        ->and($html)->toContain('/developers/self-hosting#reverse-proxy-and-ssl');
});

it('names the six containers the compose file starts', function (): void {
    $html = $this->get('/self-hosted')->assertOk()->getContent();

    foreach (['app', 'horizon', 'scheduler', 'reverb', 'postgres', 'redis'] as $container) {
        expect($html)->toContain('<h3 class="font-mono text-sm font-semibold text-gray-950 dark:text-white">'.$container.'</h3>');
    }

    expect($html)->toContain('postgres:17-alpine')
        ->and($html)->toContain('redis:7-alpine');
});

it('ends the self-hosted page on the closing band with a cloud signup', function (): void {
    $signup = (new Crawler($this->get('/self-hosted')->assertOk()->getContent()))
        ->filter('a[data-analytics-intent="signup"][data-analytics-placement="footer"]');

    expect($signup)->toHaveCount(1)
        ->and($signup->attr('href'))->toBe(route('login'))
        ->and($signup->closest('section')?->filter('a[href="https://github.com/relaticle/relaticle"]'))->toHaveCount(1);
});

it('gives each product page its own social card instead of the sitewide one', function (string $path, string $image, int $version): void {
    $html = $this->get($path)->assertOk()->getContent();

    expect($html)->toContain('content="'.url("/images/{$image}")."?v={$version}\"")
        ->and($html)->not->toContain('/images/open-graph.jpg');

    expect(public_path("images/{$image}"))->toBeReadableFile();
})->with([
    ['/ai', 'open-graph-ai.jpg', 3],
    ['/self-hosted', 'open-graph-self-hosted.jpg', 2],
]);
