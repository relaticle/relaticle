<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\SetCustomAttributeValue;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Queries\CustomAttributes\ValueHistoryQuery;
use App\Support\ActivityLog\MergedActivityRenderer;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Filament\Integration\Support\ValueMenuTarget;
use Relaticle\CustomAttributes\Livewire\ValueMenu;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;

mutates(
    ValueMenu::class,
    ValueMenuTarget::class,
    ValueHistoryQuery::class,
    SetCustomAttributeValue::class,
    MergedActivityRenderer::class,
);

beforeEach(function (): void {
    Queue::fake([EnrichNewRecord::class]);
    Http::preventStrayRequests();
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Manuk Minasyan']);
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    $this->jobTitle = enrichedAttribute($this->workspace, 'people', 'job_title');
    $this->key = ValueMenuTarget::key($this->person);
});

it('lists a value\'s changes newest first with who and when', function (): void {
    $this->user->update(['timezone' => 'Asia/Tokyo']);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $edit = fn (string $title) => livewire(ViewPeople::class, ['record' => $this->person->id])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: [
            'name' => 'Nora Reyes',
            'custom_attributes' => ['job_title' => $title],
        ])
        ->assertHasNoActionErrors();

    $this->travelTo('2026-12-18 08:46:00');
    $edit('Founder');
    $this->travelTo('2026-12-18 16:23:00');
    $edit('Advisor');

    $menu = livewire(ValueMenu::class)->call('loadHistory', $this->key, $this->jobTitle->id);

    expect($menu->get('entries'))->toBe([
        ['source' => 'user', 'actor' => 'Manuk Minasyan', 'avatar' => $this->user->profile_photo_url, 'at' => '19 Dec 2026 1:23 AM', 'value' => 'Advisor'],
        ['source' => 'user', 'actor' => 'Manuk Minasyan', 'avatar' => $this->user->profile_photo_url, 'at' => '18 Dec 2026 5:46 PM', 'value' => 'Founder'],
    ]);
    $menu->assertSeeHtml('data-value-history-entry')->assertSee(['Updated:', 'Advisor', '19 Dec 2026 1:23 AM']);
});

it('names Enrichment and AI autofill as the actor', function (): void {
    config([
        'enrichment.allowance' => 500,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);
    storedProfile($this->person, ['headline' => 'Head of Growth']);
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $description = enrichedAttribute($this->workspace, 'people', 'description');

    $pricing = mappingAttribute($this->workspace, 'people', 'Pricing model', 'text');
    $pricing->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'ai', 'prompt' => 'Name the pricing model.']])]);
    AutofillAgent::fake([['value' => 'Usage based', 'confidence' => 0.8, 'sources' => []]]);
    livewire(ViewPeople::class, ['record' => $this->person->id])
        ->callAction(TestAction::make('autofill')->schemaComponent('quickActions', schema: 'infolist'));

    $actor = fn (CustomAttribute $attribute): array => array_map(
        static fn (array $entry): array => [$entry['source'], $entry['actor'], $entry['avatar'], $entry['value']],
        livewire(ValueMenu::class)->call('loadHistory', $this->key, $attribute->id)->get('entries'),
    );
    expect($actor($description))->toBe([['enrichment', 'Enrichment', null, 'Head of Growth']])
        ->and($actor($pricing->fresh()))->toBe([['ai_inferred', 'AI autofill', null, 'Usage based']]);

    $feed = $this->person->timeline()->get()->map(fn ($entry): string => (new MergedActivityRenderer)->render($entry)->render())->implode('');
    $actorHtml = fn (string $name): string => "<span class=\"font-medium text-gray-900 dark:text-gray-100\">{$name}</span>";
    expect($feed)->toContain($actorHtml('Enrichment'))
        ->toContain($actorHtml('AI autofill'))
        ->toContain('Pricing model')
        ->not->toContain('Via Enrichment')
        ->not->toContain('Via AI autofill');
});

it('pastes and clears a value from the menu and logs both', function (): void {
    $menu = livewire(ValueMenu::class);

    $menu->call('paste', $this->key, $this->jobTitle->id, 'Founder')->assertReturned(true);
    expect(mappedValue($this->person, $this->jobTitle))->toBe('Founder');

    $menu->call('clear', $this->key, $this->jobTitle->id)->assertReturned(true);
    expect(mappedValue($this->person, $this->jobTitle))->toBeNull();

    expect(array_column($menu->call('loadHistory', $this->key, $this->jobTitle->id)->get('entries'), 'value'))->toBe([null, 'Founder']);
    $menu->assertSee('Cleared');
});

it('refuses to paste or clear for a viewer and on a read-only attribute', function (): void {
    livewire(ValueMenu::class)->call('paste', $this->key, $this->jobTitle->id, 'Founder');
    $this->jobTitle->update(['settings' => new CustomAttributeSettingsData(read_only: true)]);

    livewire(ValueMenu::class)->call('clear', $this->key, $this->jobTitle->id)->assertReturned(false)->assertNotified();
    expect(mappedValue($this->person, $this->jobTitle))->toBe('Founder');

    $this->jobTitle->update(['settings' => new CustomAttributeSettingsData]);
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire(ValueMenu::class)->call('clear', $this->key, $this->jobTitle->id)->assertReturned(false)->assertNotified();
    livewire(ValueMenu::class)->call('paste', $this->key, $this->jobTitle->id, 'Advisor')->assertReturned(false);
    expect(mappedValue($this->person, $this->jobTitle))->toBe('Founder')
        ->and(livewire(ValueMenu::class)->call('loadHistory', $this->key, $this->jobTitle->id)->get('entries'))->toHaveCount(1);
    livewire(ListPeople::class)->assertSeeHtml('data-value-menu-locked');
});

it('adds no query to the people table', function (): void {
    $renderQueries = function (): array {
        livewire(ListPeople::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        livewire(ListPeople::class)->assertSeeHtml('data-value-menu=')->assertSee('Title 1');
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    };
    $addPeople = function (int $from, int $to): void {
        foreach (range($from, $to) as $row) {
            $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => "Person {$row}"]);
            $person->saveCustomAttributes(['job_title' => "Title {$row}"]);
            $person->saveCustomAttributes(['job_title' => "Title {$row} again"]);
        }
    };

    $addPeople(1, 3);
    $three = $renderQueries();
    $addPeople(4, 9);
    $nine = $renderQueries();

    expect($nine)->toHaveSameSize($three)
        ->and(array_filter($nine, static fn (string $sql): bool => str_contains($sql, 'activity_log')))->toBe([]);
});
