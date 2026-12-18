<?php

declare(strict_types=1);

use App\Actions\Company\UpdateCompany;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\People\UpdatePeople;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(UpdateCompany::class, UpdatePeople::class, UpdateOpportunity::class, ViewCompany::class, ViewPeople::class, ViewOpportunity::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
});

function editAllAction(): TestAction
{
    return TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist');
}

it('refuses an edit all save when the record changed after the modal opened', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme']);

    $page = livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->mountAction(editAllAction())
        ->fillForm(['name' => 'Acme Mine']);

    Company::query()->whereKey($company)->update(['name' => 'Acme Theirs', 'updated_at' => now()->addMinute()]);

    $page->callMountedAction()
        ->assertNotified(__('filament/record-page.inline_edit.stale'))
        ->assertActionMounted(editAllAction());

    expect($company->fresh()->name)->toBe('Acme Theirs');
});

it('saves an edit all change through the update action when nothing changed meanwhile', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme']);

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->callAction(editAllAction(), data: ['name' => 'Acme Two'])
        ->assertHasNoActionErrors();

    expect($company->fresh()->name)->toBe('Acme Two');
});
