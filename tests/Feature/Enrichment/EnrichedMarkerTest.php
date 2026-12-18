<?php

declare(strict_types=1);

use App\Actions\People\UpdatePeople;
use App\Filament\Concerns\HasCustomAttributeColumns;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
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
use Relaticle\CustomAttributes\Filament\Integration\Factories\FieldInfolistsFactory;
use Relaticle\CustomAttributes\Filament\Integration\Support\SourceMark;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Filament\EnrichedMarks;
use Relaticle\Enrichment\Models\Enrichment;

mutates(
    SourceMark::class,
    FieldInfolistsFactory::class,
    FieldColumnFactory::class,
    EnrichedMarks::class,
    HasCustomAttributeColumns::class,
    ViewPeople::class,
    ViewCompany::class,
);

beforeEach(function (): void {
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

it('marks an enriched value with its source and date', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    CustomAttributes::writing(WriteSource::Enrichment, fn () => $person->saveCustomAttributes(['job_title' => 'Founder']));
    $this->travelTo('2026-12-15 09:00:00');

    livewire(ViewPeople::class, ['record' => $person->id])
        ->assertSeeHtml('data-enriched="enrichment"')
        ->assertSee('Filled from enrichment, Dec 12');

    livewire(ListPeople::class)
        ->assertSeeHtml('data-enriched="enrichment"')
        ->assertSee('Filled from enrichment, Dec 12');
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
    livewire(ViewPeople::class, ['record' => $person->id])
        ->assertSeeHtml('data-enriched="ai_inferred"')
        ->assertSee('Filled by AI, Dec 12');
});

it('drops the mark when a member edits the value', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    CustomAttributes::writing(WriteSource::Enrichment, fn () => $person->saveCustomAttributes(['job_title' => 'Founder']));

    livewire(ViewPeople::class, ['record' => $person->id])
        ->assertSeeHtml('data-enriched="enrichment"')
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: [
            'name' => 'Nora Reyes',
            'custom_attributes' => ['job_title' => 'Advisor'],
        ])
        ->assertHasNoActionErrors()
        ->assertDontSeeHtml('data-enriched=');

    expect(CustomAttributeValue::query()->where('entity_id', $person->id)->whereRelation('customAttribute', 'code', 'job_title')->sole()->source)
        ->toBe(WriteSource::User);
});

it('marks an enriched name on the record page', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Birch Works']);
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    Enrichment::factory()->forPerson($person)->status(EnrichmentStatus::Applied)->create(['written' => [
        ['target' => 'name', 'before' => 'nora@birch.test', 'after' => 'Nora Reyes', 'rule' => 'empty', 'at' => now()->toIso8601ZuluString(), 'candidate' => 'one'],
    ]]);
    Enrichment::factory()->create([
        'workspace_id' => $this->workspace->id, 'record_type' => $company->getMorphClass(), 'record_id' => $company->id,
        'kind' => EnrichmentKind::CompaniesProfile, 'status' => EnrichmentStatus::Applied,
        'written' => [['target' => 'name', 'before' => 'birch', 'after' => 'Birch Works', 'rule' => 'empty', 'at' => now()->toIso8601ZuluString(), 'candidate' => 'one']],
    ]);

    livewire(ViewPeople::class, ['record' => $person->id])
        ->assertSeeHtml('data-enriched="enrichment"')
        ->assertSee('Filled from enrichment, Dec 12');
    livewire(ViewCompany::class, ['record' => $company->id])
        ->assertSeeHtml('data-enriched="enrichment"');

    resolve(UpdatePeople::class)->execute($this->user, $person->fresh(), ['name' => 'Nora R.']);

    livewire(ViewPeople::class, ['record' => $person->id])
        ->assertDontSeeHtml('data-enriched=');
});

it('shows the header icon for an attribute with a source', function (): void {
    foreach (['Headline' => ['autofill' => ['mode' => 'enrichment', 'field' => 'headline']], 'Segment' => []] as $name => $additional) {
        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'name' => $name, 'code' => strtolower($name),
            'type' => 'text', 'settings' => new CustomAttributeSettingsData(additional: $additional),
        ]);
    }

    livewire(ListPeople::class)
        ->assertSeeHtml('<span class="truncate">Headline</span><span data-sourced')
        ->assertDontSeeHtml('<span class="truncate">Segment</span><span data-sourced');
});

it('adds no query to the people table', function (): void {
    $headline = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'name' => 'Headline', 'code' => 'headline',
        'type' => 'text', 'settings' => new CustomAttributeSettingsData,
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
    $headline->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'enrichment', 'field' => 'headline']])]);

    livewire(ListPeople::class)
        ->assertSeeHtml('data-enriched="enrichment"')
        ->assertSeeHtml('<span class="truncate">Headline</span><span data-sourced');
    expect($renderQueryCount())->toBe($unmarked);
});
