<?php

declare(strict_types=1);

use App\Filament\Concerns\HasCustomAttributeColumns;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\People\UpdatePersonTool;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Filament\Integration\Factories\FieldColumnFactory;
use Relaticle\CustomAttributes\Filament\Integration\Support\SourceMark;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;

mutates(
    SourceMark::class,
    FieldColumnFactory::class,
    HasCustomAttributeColumns::class,
);

beforeEach(function (): void {
    Queue::fake([EnrichNewRecord::class]);
    Http::fake();
    Queue::fake();
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    config(['enrichment.allowance' => 500]);
    $this->travelTo('2026-12-12 10:00:00');
});

afterEach(function (): void {
    Http::assertNothingSent();
});

it('marks an enriched value with its source and date', function (string $writtenAt, string $timezone, string $date): void {
    $this->user->update(['timezone' => $timezone]);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $this->travelTo('2025-06-01 09:00:00');
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    $person->saveCustomAttributes(['job_title' => null]);
    $this->travelTo($writtenAt);
    CustomAttributes::writing(WriteSource::Enrichment, fn () => $person->saveCustomAttributes(['job_title' => 'Founder']));
    $this->travelTo('2026-12-15 09:00:00');

    expect(CustomAttributeValue::query()->where('entity_id', $person->id)->whereRelation('customAttribute', 'code', 'job_title')->count())->toBe(1);
    livewire(ListPeople::class)
        ->assertSeeHtml('data-enriched="enrichment"')
        ->assertSee("Filled from enrichment, {$date}");
})->with([
    'this year' => ['2026-12-12 10:00:00', 'UTC', 'Dec 12'],
    'a previous year' => ['2025-11-30 10:00:00', 'UTC', 'Nov 30, 2025'],
    'the viewer timezone past midnight' => ['2026-12-12 23:30:00', 'Asia/Tokyo', 'Dec 13'],
]);

it('draws no mark on the record page', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    CustomAttributes::writing(WriteSource::Enrichment, fn () => $person->saveCustomAttributes(['job_title' => 'Founder']));

    livewire(ViewPeople::class, ['record' => $person->id])
        ->assertSee('Founder')
        ->assertDontSeeHtml('data-enriched')
        ->assertDontSee('Filled from enrichment');
});

it('marks a value filled by AI', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    Auth::guard('web')->setUser($this->user);
    $conversation = (string) str()->uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversation, 'participant_type' => 'user', 'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(), 'title' => '', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $tool = resolve(UpdatePersonTool::class);
    $tool->setConversationId($conversation);
    $tool->handle(new Request(['records' => [['id' => (string) $person->id, 'custom_attributes' => ['job_title' => 'Founder']]]]));

    resolve(PendingActionService::class)->approve(PendingAction::query()->where('conversation_id', $conversation)->sole(), $this->user);

    expect(CustomAttributeValue::query()->where('entity_id', $person->id)->whereRelation('customAttribute', 'code', 'job_title')->sole()->source)
        ->toBe(WriteSource::Ai);
    livewire(ListPeople::class)
        ->assertSeeHtml('data-enriched="ai_inferred"')
        ->assertSee('Filled by AI, Dec 12');
});

it('drops the mark when a member edits the value', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    CustomAttributes::writing(WriteSource::Enrichment, fn () => $person->saveCustomAttributes(['job_title' => 'Founder']));

    livewire(ListPeople::class)->assertSeeHtml('data-enriched="enrichment"');

    livewire(ViewPeople::class, ['record' => $person->id])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: [
            'name' => 'Nora Reyes',
            'custom_attributes' => ['job_title' => 'Advisor'],
        ])
        ->assertHasNoActionErrors();

    livewire(ListPeople::class)
        ->assertSee('Advisor')
        ->assertDontSeeHtml('data-enriched=');

    expect(CustomAttributeValue::query()->where('entity_id', $person->id)->whereRelation('customAttribute', 'code', 'job_title')->sole()->source)
        ->toBe(WriteSource::User);
});

it('keeps the mark on a value the edit left unchanged', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    CustomAttributes::writing(WriteSource::Enrichment, fn () => $person->saveCustomAttributes(['job_title' => 'Founder']));

    livewire(ViewPeople::class, ['record' => $person->id])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: ['name' => 'Nora R.'])
        ->assertHasNoActionErrors();

    livewire(ListPeople::class)
        ->assertSee('Nora R.')
        ->assertSeeHtml('data-enriched="enrichment"');

    expect($person->fresh()->name)->toBe('Nora R.')
        ->and(CustomAttributeValue::query()->where('entity_id', $person->id)->whereRelation('customAttribute', 'code', 'job_title')->sole()->source)
        ->toBe(WriteSource::Enrichment);
});

it('shows the header icon for an attribute with a source', function (): void {
    foreach ([
        'Headline' => ['autofill' => ['mode' => 'ai', 'prompt' => 'Summarize this record.']],
        'Segment' => [],
        'Tier' => ['autofill' => ['mode' => 'off']],
    ] as $name => $additional) {
        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'name' => $name, 'code' => strtolower($name),
            'type' => 'text', 'settings' => new CustomAttributeSettingsData(additional: $additional),
        ]);
    }

    livewire(ListPeople::class)
        ->assertSeeHtml('<span class="truncate">Headline</span><span data-sourced x-tooltip')
        ->assertSee('Enrichment fills this attribute automatically.')
        ->assertDontSeeHtml('<span class="truncate">Segment</span><span data-sourced')
        ->assertDontSeeHtml('<span class="truncate">Tier</span><span data-sourced');
});

it('shows the header icon on the attributes a lookup writes while the allowance lasts', function (int $allowance): void {
    config([
        'enrichment.allowance' => $allowance,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);
    $sourced = fn (string $label): string => "<span class=\"truncate\">{$label}</span><span data-sourced";

    $people = livewire(ListPeople::class)->assertSeeHtml('<span class="truncate">Job Title</span>');
    $companies = livewire(ListCompanies::class)->assertSeeHtml('<span class="truncate">LinkedIn</span>')
        ->assertSeeHtml('<span class="truncate">Domains</span>')
        ->assertDontSeeHtml($sourced('Domains'));

    if ($allowance > 0) {
        $people->assertSeeHtml($sourced('Job Title'))->assertSeeHtml($sourced('LinkedIn'));
        $companies->assertSeeHtml($sourced('LinkedIn'));
    } else {
        $people->assertDontSeeHtml($sourced('Job Title'))->assertDontSeeHtml($sourced('LinkedIn'));
        $companies->assertDontSeeHtml($sourced('LinkedIn'));
    }
})->with(['an allowance' => 500, 'no allowance' => 0]);

it('adds no query to the people table', function (): void {
    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'name' => 'Headline', 'code' => 'headline',
        'type' => 'text', 'settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'ai', 'prompt' => 'Summarize this record.']]),
    ]);
    foreach (range(1, 5) as $row) {
        $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => "Person {$row}"]);
        $person->saveCustomAttributes(['job_title' => "Title {$row}", 'headline' => "Headline {$row}"]);
    }

    $renderQueryCount = function (): int {
        livewire(ListPeople::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        livewire(ListPeople::class)->assertSee(['Title 1', 'Title 5']);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $unmarked = $renderQueryCount();
    CustomAttributeValue::query()->where('tenant_id', $this->workspace->getKey())->update(['source' => WriteSource::Enrichment->value]);

    livewire(ListPeople::class)
        ->assertSeeHtml('data-enriched="enrichment"')
        ->assertSeeHtml('<span class="truncate">Headline</span><span data-sourced');
    expect($renderQueryCount())->toBe($unmarked);
});
