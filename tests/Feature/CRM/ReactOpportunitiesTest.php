<?php

declare(strict_types=1);

use App\Domain\Records\Actions\ChangeRecords;
use App\Domain\Records\Actions\ChangeRelatedRecords;
use App\Domain\Records\Queries\RecordsQuery;
use App\Domain\Records\Support\RecordColumns;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\OpportunityResource\Pages\ListOpportunities;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Export;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCells;
use App\Web\Records\Presenters\RecordPageDetails;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(RecordPage::class, RecordColumns::class, RecordCells::class, RecordPageDetails::class, RecordsQuery::class, ChangeRecords::class, ChangeRelatedRecords::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->url = OpportunityResource::getUrl(tenant: $this->workspace);
    $this->stage = WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'stage')->load('options');
    $this->foreign = fn (): Workspace => User::factory()->withWorkspace()->create()->currentWorkspace;
    $this->stored = fn (Opportunity $opportunity, string $code): mixed => $opportunity->fresh('customAttributeValues.customAttribute.options')
        ->getCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', $code));
    $this->inStage = fn (string $stage, array $attributes = []): Opportunity => Opportunity::factory()->for($this->workspace)->create([
        'custom_attributes' => ['stage' => (string) $this->stage->options->firstWhere('name', $stage)->getKey(), 'amount' => 56000],
        ...$attributes,
    ]);
});

it('lists only the opportunities of the workspace, each with its stage and amount', function (): void {
    $figma = ($this->inStage)('Qualification', ['name' => 'Figma Enterprise Plan']);
    Opportunity::factory()->for(($this->foreign)())->create();

    $this->get("{$this->url}?view=all")->assertRedirect($this->url);
    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Records/Index')
        ->where('entity', 'opportunity')
        ->where('opensInForm', false)
        ->where('groups', [])
        ->loadDeferredProps(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('rows.total', 1)
            ->where('rows.data.0.id', $figma->id)
            ->where('rows.ticks', null)
            ->where('rows.data.0.cells', fn (Collection $cells): bool => $cells['name']['text'] === 'Figma Enterprise Plan'
                && $cells['custom_attributes.stage']['badges'][0]['label'] === 'Qualification'
                && $cells['custom_attributes.amount']['text'] === '$56,000.00')));
});

it('shows an opportunity with its place among the stages, its company and its contact', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Figma']);
    $contact = People::factory()->for($this->workspace)->create(['name' => 'Hannah Brooks']);
    $opportunity = ($this->inStage)('Qualification', ['company_id' => $company->id, 'contact_id' => $contact->id]);
    $foreign = Opportunity::factory()->for(($this->foreign)())->create();

    $props = $this->get("{$this->url}/{$opportunity->id}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Records/Show')
        ->where('record.shape', 'rounded-full')
        ->where('record.phoneLine', 'Qualification · $56,000')
        ->where('tabs', fn (Collection $tabs): bool => $tabs->pluck('table.entity')->filter()->values()->all() === ['task', 'note']))->inertiaProps();

    $steps = collect($props['highlights'])->first(fn (mixed $highlight): bool => ($highlight['kind'] ?? null) === 'progress')['cell']['steps'];
    expect(array_column($steps, 'label'))->toBe($this->stage->options->pluck('name')->all())
        ->and(collect($steps)->where('current', true)->pluck('label')->all())->toBe(['Qualification'])
        ->and(collect($props['details']['fields'])->take(2)->map(fn (array $field): array => [$field['name'], $field['cell']['records'][0]['id']])->all())
        ->toBe([['company.name', $company->id], ['contact.name', $contact->id]]);

    $this->get("{$this->url}/{$foreign->id}")->assertNotFound();
});

it('leaves the stages out of the page of a workspace that switched the stage off', function (): void {
    CustomAttribute::query()->withoutGlobalScopes()->whereKey($this->stage->getKey())->update(['active' => false]);
    $opportunity = Opportunity::factory()->for($this->workspace)->create();

    expect(collect($this->get("{$this->url}/{$opportunity->id}")->assertOk()->inertiaProps('highlights'))->pluck('kind')->filter())->not->toContain('progress');
});

it('deletes, restores and force deletes only opportunities of the workspace', function (): void {
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $foreign = Opportunity::factory()->for(($this->foreign)())->create();
    $change = fn (string $change): TestResponse => $this->postJson("{$this->url}/records/{$change}", ['ids' => [$opportunity->id, $foreign->id]])->assertOk();
    $find = fn (Opportunity $record): ?Opportunity => Opportunity::query()->withoutGlobalScopes()->find($record->id);

    $change('delete')->assertJsonPath('status', 'success');
    expect($find($opportunity)->trashed())->toBeTrue()
        ->and($find($foreign)->trashed())->toBeFalse();

    $change('restore');
    expect($find($opportunity)->trashed())->toBeFalse();

    $change('delete');
    $change('force-delete');
    expect($find($opportunity))->toBeNull()
        ->and($find($foreign))->not->toBeNull();
});

it('refuses `:dataset` of an opportunity to a viewer', function (string $change, bool $trashed): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['deleted_at' => $trashed ? now() : null]);

    $this->actingAs($viewer)->postJson("{$this->url}/records/{$change}", ['ids' => [$opportunity->id]])->assertForbidden();

    expect(Opportunity::withTrashed()->find($opportunity->id)?->trashed())->toBe($trashed);
})->with([
    'delete' => ['delete', false],
    'restore' => ['restore', true],
    'force-delete' => ['force-delete', true],
]);

it('attaches tasks and notes to an opportunity and takes several off at once', function (string $entity, string $model, string $relation): void {
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $linked = $model::factory()->for($this->workspace)->count(2)->create();
    $change = fn (string $change): TestResponse => $this->postJson("{$this->url}/{$opportunity->id}/related/{$entity}/{$change}", ['ids' => $linked->modelKeys()])->assertOk();

    $table = collect($this->get("{$this->url}/{$opportunity->id}")->inertiaProps('tabs'))->firstWhere('table.entity', $entity)['table'];
    expect($table['can'])->toBe(['create' => true, 'attach' => true, 'detach' => true, 'detachSelected' => true, 'deleteSelected' => true]);

    $change('attach');
    expect($opportunity->{$relation}()->count())->toBe(2);

    $change('detach');
    expect($opportunity->{$relation}()->count())->toBe(0)
        ->and($model::query()->whereKey($linked->modelKeys())->count())->toBe(2);
})->with([
    'task' => ['task', Task::class, 'tasks'],
    'note' => ['note', Note::class, 'notes'],
]);

it('exports opportunities with their company', function (): void {
    Storage::fake('local');
    $opportunity = Opportunity::factory()->for($this->workspace)->for(Company::factory()->for($this->workspace)->create(['name' => 'Figma']))->create(['name' => 'Enterprise Plan']);
    Opportunity::factory()->for($this->workspace)->create();

    $this->postJson("{$this->url}/export", ['columns' => [['name' => 'name', 'label' => 'Deal'], ['name' => 'company.name', 'label' => 'Buyer']], 'ids' => [$opportunity->id]])->assertOk();

    expect(trim(Storage::disk('local')->get(Export::query()->sole()->getFileDirectory().'/0000000000000001.csv')))->toBe('"Enterprise Plan",Figma');
});

it('offers no email to the ticked opportunities and answers none', function (): void {
    Feature::define(EmailIntegration::class, true);
    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id]));
    $opportunity = Opportunity::factory()->for($this->workspace)->create();

    expect(array_column($this->get($this->url)->inertiaProps('bulk'), 'name'))->toBe(['export', 'restore', 'delete', 'force-delete']);
    $this->postJson("{$this->url}/mass-send", ['ids' => [$opportunity->id]])->assertNotFound();
});

it('keeps the Filament pages for a workspace that is not on the list', function (): void {
    config()->set('relaticle.features.react_pages', []);
    $opportunity = Opportunity::factory()->for($this->workspace)->create();

    $this->get("{$this->url}?view=all")->assertOk()->assertSeeLivewire(ListOpportunities::class);
    $this->get("{$this->url}/{$opportunity->id}")->assertOk()->assertSeeLivewire(ViewOpportunity::class);
});

it('moves an opportunity to another stage and keeps its other values', function (): void {
    $opportunity = ($this->inStage)('Qualification');
    $steps = collect($this->get("{$this->url}/{$opportunity->id}")->inertiaProps('highlights'))->firstWhere('kind', 'progress')['cell']['steps'];
    $proposal = (string) $this->stage->options->firstWhere('name', 'Proposal/Price Quote')->getKey();
    expect(collect($steps)->firstWhere('label', 'Proposal/Price Quote')['id'])->toBe($proposal);

    $this->putJson("{$this->url}/{$opportunity->id}/stage", ['stage' => $proposal])->assertOk();

    expect(($this->stored)($opportunity, 'stage'))->toBe($proposal)
        ->and((float) ($this->stored)($opportunity, 'amount'))->toBe(56000.0);
});

it('refuses a stage that is not one of its own, a member who may only read, and a record type without stages', function (): void {
    $opportunity = ($this->inStage)('Qualification');
    $before = ($this->stored)($opportunity, 'stage');
    $foreignStage = (string) WorkspaceCustomAttribute::byCode(($this->foreign)()->id, 'opportunity', 'stage')->options()->withoutGlobalScopes()->first()->getKey();
    $company = Company::factory()->for($this->workspace)->create();
    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $another = (string) $this->stage->options->firstWhere('name', 'Closed Won')->getKey();

    $this->putJson("{$this->url}/{$opportunity->id}/stage", ['stage' => $foreignStage])->assertJsonValidationErrors('stage');
    $this->putJson(CompanyResource::getUrl(tenant: $this->workspace)."/{$company->id}/stage", ['stage' => $another])->assertNotFound();
    $this->actingAs($viewer)->putJson("{$this->url}/{$opportunity->id}/stage", ['stage' => $another])->assertForbidden();

    expect(($this->stored)($opportunity, 'stage'))->toBe($before);
});
