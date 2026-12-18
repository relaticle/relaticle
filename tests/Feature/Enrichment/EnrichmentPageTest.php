<?php

declare(strict_types=1);

use App\Actions\People\UpdatePeople;
use App\Enums\WorkspaceRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\PeopleResource;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Actions\RequestEnrichments;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Filament\Pages\EnrichmentPage;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Models\Enrichment;

mutates(EnrichmentPage::class, HandleEnrichment::class, RequestEnrichments::class);

beforeEach(function (): void {
    Http::fake();
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    config([
        'enrichment.allowance' => 500,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);
});

afterEach(function (): void {
    Http::assertNothingSent();
});

it('hides the page from a workspace without an allowance', function (int $allowance, bool $shown): void {
    config(['enrichment.allowance' => $allowance]);
    $page = EnrichmentPage::getUrl(['tenant' => $this->workspace]);

    $dashboard = $this->get(Dashboard::getUrl(['tenant' => $this->workspace]))->assertOk();
    $shown ? $dashboard->assertSee($page, escape: false) : $dashboard->assertDontSee($page, escape: false);
    $this->get($page)->assertStatus($shown ? 200 : 403);
})->with([
    'an allowance' => [500, true],
    'no allowance' => [0, false],
]);

it('shows how many people qualify and the cost ceiling before a run', function (): void {
    Queue::fake();
    enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    enrichablePerson($this->user, 'sam@example.test');
    enrichablePerson($this->user, 'info@example.test', 'Shared Inbox');

    livewire(EnrichmentPage::class)
        ->mountAction('enrich')
        ->assertMountedActionModalSee(trans_choice('enrichment::enrichment.page.qualify', 2, ['count' => 2]))
        ->assertMountedActionModalSee('$0.11')
        ->assertMountedActionModalSee('GetLeads');

    expect(Queue::pushed(LookUpEnrichment::class))->toHaveCount(0);
});

it('queues the eligible people on confirm', function (): void {
    Queue::fake();
    $people = collect(range(1, 51))->map(fn (int $n): People => enrichablePerson($this->user, "person{$n}@example.test", "Person Number{$n}"));
    $shared = enrichablePerson($this->user, 'sales@example.test', 'Shared Inbox');

    livewire(EnrichmentPage::class)
        ->callAction('enrich')
        ->assertNotified(trans_choice('enrichment::enrichment.page.queued', 51, ['count' => 51]));

    $queued = Enrichment::query()->where('status', EnrichmentStatus::Queued)->pluck('record_id');
    expect(Queue::pushed(LookUpEnrichment::class))->toHaveCount(51)
        ->and(Queue::pushed(LookUpEnrichment::class, fn (LookUpEnrichment $job): bool => $job->queue === 'imports'))->toHaveCount(51)
        ->and($queued->sort()->values()->all())->toBe($people->pluck('id')->sort()->values()->all())
        ->and(Enrichment::query()->where('record_id', $shared->id)->exists())->toBeFalse();
});

it('saves and dismisses a match from the review list', function (): void {
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    linkedInMatch($calls, 'nora');
    linkedInMatch($calls, 'sam-thomas');
    $nora = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $sam = enrichablePerson($this->user, 'sam@example.test');
    enrichOnPage($nora);
    enrichOnPage($sam);

    $page = livewire(EnrichmentPage::class)
        ->assertSee('Nora Reyes')
        ->assertSee('Sam Thomas')
        ->assertSeeHtml('https://www.linkedin.com/in/nora')
        ->assertSeeHtml('https://www.linkedin.com/in/sam-thomas');

    $page->callAction(TestAction::make('save')->arguments(['id' => enrichmentRow($nora)->id, 'candidate' => enrichmentRow($nora)->candidates[0]['id']]))
        ->assertNotified(__('enrichment::enrichment.saved'))
        ->assertDontSee('Nora Reyes');
    $page->callAction(TestAction::make('dismiss')->arguments(['id' => enrichmentRow($sam)->id]))
        ->assertNotified(__('enrichment::enrichment.page.dismissed'))
        ->assertDontSee('Sam Thomas')
        ->assertSee(__('enrichment::enrichment.page.empty'));

    expect(savedLinkedIn($nora))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(enrichmentRow($nora)->status)->toBe(EnrichmentStatus::Applied)
        ->and(savedLinkedIn($sam))->toBeEmpty()
        ->and(enrichmentRow($sam)->status)->toBe(EnrichmentStatus::Dismissed);
});

it('asks for the company choice the record page asks for', function (): void {
    $person = companyChoicePerson($this->user, $this->workspace);
    enrichOnPage($person);
    $row = enrichmentRow($person);
    $second = collect($row->candidates)->firstWhere('values.linkedin', 'https://www.linkedin.com/in/second')['id'];

    livewire(EnrichmentPage::class)
        ->mountAction(TestAction::make('save')->arguments(['id' => $row->id, 'candidate' => $second]))
        ->assertMountedActionModalSee(__('enrichment::enrichment.company_create', ['company' => 'Oak Works']))
        ->fillForm(['company' => 'none'])
        ->callMountedAction()
        ->assertNotified(__('enrichment::enrichment.saved'));

    expect(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/second'])
        ->and($person->fresh()->company_id)->toBeNull()
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
});

it('lets a review whose person changed only be dismissed', function (): void {
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    enrichOnPage($person);
    resolve(UpdatePeople::class)->execute($this->user, $person->fresh(), ['custom_attributes' => ['emails' => ['info@example.test']]]);
    $id = enrichmentRow($person)->id;

    livewire(EnrichmentPage::class)
        ->assertSee(__('enrichment::enrichment.page.stale'))
        ->assertActionHidden(TestAction::make('save')->arguments(['id' => $id]))
        ->assertActionVisible(TestAction::make('dismiss')->arguments(['id' => $id]))
        ->callAction(TestAction::make('dismiss')->arguments(['id' => $id]))
        ->assertNotified(__('enrichment::enrichment.page.dismissed'));

    expect(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Dismissed)
        ->and(savedLinkedIn($person))->toBeEmpty();
});

it('shows the matches left this month', function (): void {
    $usage = EnrichmentUsage::for($this->workspace->id);
    $usage->reserve();
    $usage->reserve();

    livewire(EnrichmentPage::class)
        ->assertSee(__('enrichment::enrichment.page.matches', ['left' => 498, 'total' => 500]));
});

it('shows an empty state with nothing to review', function (): void {
    enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');

    livewire(EnrichmentPage::class)
        ->assertSee(__('enrichment::enrichment.page.empty'))
        ->assertActionVisible('enrich');
});

it('runs only the people the preview disclosed', function (): void {
    Queue::fake();
    enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    enrichablePerson($this->user, 'sam@example.test');

    $page = livewire(EnrichmentPage::class)
        ->mountAction('enrich')
        ->assertMountedActionModalSee(trans_choice('enrichment::enrichment.page.qualify', 2, ['count' => 2]));
    $late = enrichablePerson($this->user, 'lee@example.test', 'Lee Park');
    $page->callMountedAction()
        ->assertNotified(trans_choice('enrichment::enrichment.page.queued', 2, ['count' => 2]));

    expect(Queue::pushed(LookUpEnrichment::class))->toHaveCount(2)
        ->and(Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->where('record_id', $late->id)->exists())->toBeFalse();
});

it('moves back a page when the last row of a page is gone', function (): void {
    $people = collect(range(1, 26))->map(fn (int $n): People => enrichablePerson($this->user, "person{$n}@example.test", sprintf('Person Number%02d', $n)));
    $people->each(fn (People $person): Enrichment => Enrichment::factory()->forPerson($person)->status(EnrichmentStatus::Review)->create());
    $names = $people->pluck('name', 'id');
    $rows = Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->orderByDesc('id')->get();

    livewire(EnrichmentPage::class)
        ->set('reviewPage', 2)
        ->assertSee($names[$rows->last()->record_id])
        ->callAction(TestAction::make('dismiss')->arguments(['id' => $rows->last()->id]))
        ->assertNotified(__('enrichment::enrichment.page.dismissed'))
        ->assertSet('reviewPage', 1)
        ->assertSee($names[$rows->first()->record_id])
        ->assertDontSee(__('enrichment::enrichment.page.empty'));
});

it('refuses the next request after the member loses enrichment mid-session', function (string $when): void {
    Queue::fake();
    $nora = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    Enrichment::factory()->forPerson($nora)->status(EnrichmentStatus::Review)->create();
    enrichablePerson($this->user, 'sam@example.test');

    $page = livewire(EnrichmentPage::class)->assertSee('Nora Reyes');
    if ($when === 'on confirm') {
        $page->mountAction('enrich');
    }
    config(['enrichment.allowance' => 0]);
    match ($when) {
        'on open' => $page->call('mountAction', 'enrich'),
        'on confirm' => $page->call('callMountedAction'),
        'on render' => $page->call('$refresh'),
    };

    $page->assertForbidden();
    expect(Queue::pushed(LookUpEnrichment::class))->toHaveCount(0);
})->with(['on open', 'on confirm', 'on render']);

it('lists a review whose person was deleted by name without a link', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $row = Enrichment::factory()->forPerson($person)->status(EnrichmentStatus::Review)->create();
    $url = PeopleResource::getUrl('view', ['record' => $person, 'tenant' => $this->workspace]);
    $person->delete();

    livewire(EnrichmentPage::class)
        ->assertSee('Nora Reyes')
        ->assertDontSeeHtml($url)
        ->callAction(TestAction::make('dismiss')->arguments(['id' => $row->id]))
        ->assertNotified(__('enrichment::enrichment.page.dismissed'));

    expect(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Dismissed);
});

it('neither lists nor changes a review from another workspace', function (): void {
    $other = User::factory()->withWorkspace()->create();
    $stranger = enrichablePerson($other, 'lee@example.test', 'Lee Park');
    $candidates = [['id' => 'lee-candidate', 'values' => ['linkedin' => 'https://www.linkedin.com/in/lee'], 'profile' => [], 'evidence' => []]];
    $row = Enrichment::factory()->forPerson($stranger)->status(EnrichmentStatus::Review)->create(['candidates' => $candidates]);

    livewire(EnrichmentPage::class)
        ->assertDontSee('Lee Park')
        ->assertActionHidden(TestAction::make('save')->arguments(['id' => $row->id, 'candidate' => 'lee-candidate']))
        ->assertActionHidden(TestAction::make('dismiss')->arguments(['id' => $row->id]))
        ->call('mountAction', 'save', ['id' => $row->id, 'candidate' => 'lee-candidate'])
        ->call('callMountedAction', ['company' => 'none'])
        ->call('mountAction', 'dismiss', ['id' => $row->id])
        ->call('callMountedAction');

    expect(enrichmentRow($stranger)->status)->toBe(EnrichmentStatus::Review)
        ->and(enrichmentRow($stranger)->candidates)->toBe($candidates)
        ->and(savedLinkedIn($stranger))->toBeEmpty();
});

it('refuses a member who cannot update records', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);
    $page = EnrichmentPage::getUrl(['tenant' => $this->workspace]);

    $this->get(Dashboard::getUrl(['tenant' => $this->workspace]))->assertOk()->assertDontSee($page, escape: false);
    $this->get($page)->assertForbidden();
});

it('creates no rows until the member opens the preview', function (): void {
    enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');

    livewire(EnrichmentPage::class)->assertOk()->assertActionVisible('enrich');

    expect(Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->count())->toBe(0);
});
