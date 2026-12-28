<?php

declare(strict_types=1);

use App\Features\ReactCompanies;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Http\Controllers\CompaniesController;
use App\Http\Middleware\ServeReactCompanies;
use App\Models\Company;
use App\Models\User;
use Filament\Facades\Filament;
use Inertia\Testing\AssertableInertia;

mutates(CompaniesController::class, ServeReactCompanies::class, ReactCompanies::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->url = CompanyResource::getUrl(tenant: $this->workspace);
});

it('shows a workspace on the list the React page with only its own companies', function (): void {
    config()->set('relaticle.features.react_companies', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();
    Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Companies/Index')
        ->missing('rows')
        ->loadDeferredProps(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('rows.total', 1)
            ->where('rows.data.0.id', $company->id)
            ->where('rows.data.0.cells.name.text', $company->name)));
});

it('saves a change of the table and shows it on the next visit', function (): void {
    config()->set('relaticle.features.react_companies', [$this->workspace->getKey()]);
    [$globex, $acme] = [
        Company::factory()->for($this->workspace)->create(['name' => 'Globex']),
        Company::factory()->for($this->workspace)->create(['name' => 'Acme']),
    ];
    Company::factory()->for($this->workspace)->create(['name' => 'Contoso']);

    $this->put("{$this->url}/table", ['view' => null, 'state' => [
        'columns' => [['name' => 'accountOwner.name', 'isToggled' => false], ['name' => 'name', 'isToggled' => false], ['name' => 'nope', 'isToggled' => true]],
        'sort' => 'name:desc,nope:asc',
        'rules' => [['field' => 'name', 'condition' => 'contains', 'value' => 'e'], ['field' => 'nope', 'condition' => 'contains', 'value' => 'x']],
        'deleted' => null,
        'perPage' => 50,
        'widths' => ['name' => 5000],
        'labels' => ['name' => ' Account '],
        'pinned' => ['created_at'],
    ]])->assertRedirect();

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('table.columns.0.name', 'created_at')
        ->where('table.columns.1.name', 'accountOwner.name')
        ->where('table.columns.1.shown', false)
        ->where('table.columns.2.label', 'Account')
        ->where('table.columns.2.shown', true)
        ->where('table.sort', 'name:desc')
        ->has('table.rules', 1)
        ->where('table.perPage', 50)
        ->where('table.widths.name', 1000)
        ->loadDeferredProps(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('rows.data.0.id', $globex->id)
            ->where('rows.data.1.id', $acme->id)
            ->where('rows.total', 2)));
});

it('keeps the Filament page for a workspace that is not on the list', function (): void {
    config()->set('relaticle.features.react_companies', [User::factory()->withWorkspace()->create()->currentWorkspace->getKey()]);

    $this->get($this->url)->assertOk()->assertSeeLivewire(ListCompanies::class);
});

it('hides the React page from a user outside the workspace', function (): void {
    config()->set('relaticle.features.react_companies', [$this->workspace->getKey()]);

    $this->actingAs(User::factory()->withWorkspace()->create())->get($this->url)->assertNotFound();
});

it('sends a signed-out visitor to sign in', function (): void {
    config()->set('relaticle.features.react_companies', [$this->workspace->getKey()]);
    auth()->logout();

    $this->get($this->url)->assertRedirect(Filament::getLoginUrl());
});
