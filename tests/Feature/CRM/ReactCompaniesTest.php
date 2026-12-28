<?php

declare(strict_types=1);

use App\Features\ReactCompanies;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Http\Controllers\CompaniesController;
use App\Http\Controllers\CompanyFavoriteController;
use App\Http\Middleware\ServeReactCompanies;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\User;
use App\Services\Companies\CompanyRecordProps;
use Filament\Facades\Filament;
use Inertia\Testing\AssertableInertia;

mutates(CompaniesController::class, CompanyFavoriteController::class, CompanyRecordProps::class, ServeReactCompanies::class, ReactCompanies::class);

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

it('shows a company of the workspace and hides one of another workspace', function (): void {
    config()->set('relaticle.features.react_companies', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $task = $company->tasks()->create(['title' => 'Book the demo', 'workspace_id' => $this->workspace->getKey()]);
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $this->get("{$this->url}/{$company->id}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Companies/Show')
        ->where('company.name', 'Acme')
        ->where('details.fields.0.name', 'accountOwner.name')
        ->where('nextTask.id', $task->id)
        ->where('can.update', true)
        ->missing('communication')
        ->loadDeferredProps(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('related.1.count', '1')
            ->where('related.1.items.0.title', 'Book the demo')
            ->has('activity', 2)));

    $this->get("{$this->url}/{$foreign->id}")->assertNotFound();
});

it('stars a company, moves it to a folder and takes the star away', function (): void {
    config()->set('relaticle.features.react_companies', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();
    $folder = Favorite::factory()->folder()->for($this->workspace)->for($this->user)->create();
    $star = "{$this->url}/{$company->id}/favorite";
    $starred = fn (): ?Favorite => Favorite::ownedFor($this->user, $company);

    $this->put($star, ['folder' => null])->assertRedirect();
    expect($starred())->not->toBeNull()->parent_id->toBeNull();

    $this->put($star, ['folder' => $folder->id])->assertRedirect();
    expect($starred()->parent_id)->toBe($folder->id);

    $this->delete($star)->assertRedirect();
    expect($starred())->toBeNull();
});

it('refuses a star on a company of another workspace and in a folder of another member', function (): void {
    config()->set('relaticle.features.react_companies', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();
    $stranger = User::factory()->withWorkspace()->create();
    $foreign = Company::factory()->for($stranger->currentWorkspace)->create();
    $folder = Favorite::factory()->folder()->for($this->workspace)->for($stranger)->create();

    $this->put("{$this->url}/{$foreign->id}/favorite", ['folder' => null])->assertNotFound();
    $this->put("{$this->url}/{$company->id}/favorite", ['folder' => $folder->id])->assertNotFound();

    expect(Favorite::query()->withoutGlobalScopes()->whereNotNull('record_id')->count())->toBe(0);
});

it('keeps the Filament pages for a workspace that is not on the list', function (): void {
    config()->set('relaticle.features.react_companies', [User::factory()->withWorkspace()->create()->currentWorkspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();

    $this->get($this->url)->assertOk()->assertSeeLivewire(ListCompanies::class);
    $this->get("{$this->url}/{$company->id}")->assertOk()->assertSeeLivewire(ViewCompany::class)->assertDontSee('data-page=', false);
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
