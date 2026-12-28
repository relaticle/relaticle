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
        ->has('companies.data', 1)
        ->where('companies.data.0.id', $company->id));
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
