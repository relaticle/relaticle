<?php

declare(strict_types=1);

use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Queries\RelatedRecordsQuery;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Features\ReactPages;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Export;
use App\Models\Favorite;
use App\Models\Note;
use App\Models\People;
use App\Models\SavedView;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\RecentRecords;
use App\Web\Frame\Middleware\ServeReactPages;
use App\Web\Records\Controllers\RecordActivityController;
use App\Web\Records\Controllers\RecordAttributeController;
use App\Web\Records\Controllers\RecordAutofillController;
use App\Web\Records\Controllers\RecordAutofillSettingController;
use App\Web\Records\Controllers\RecordChangeController;
use App\Web\Records\Controllers\RecordExportController;
use App\Web\Records\Controllers\RecordFavoriteController;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Controllers\RecordPreviewController;
use App\Web\Records\Controllers\RecordTableAutofillController;
use App\Web\Records\Controllers\RecordTaskTickController;
use App\Web\Records\Controllers\RecordValueController;
use App\Web\Records\Controllers\RelatedRecordController;
use App\Web\Records\Presenters\RecordActivity;
use App\Web\Records\Presenters\RecordPageProps;
use App\Web\Records\Presenters\RelatedTables;
use Filament\Actions\ExportAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Controllers\RecordMassSendController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\AutofillRuns;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\AutofillType;
use Tests\Helpers\RecordFieldFixture;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(AutofillRuns::class, RecordPageController::class, RecordActivityController::class, RecordAttributeController::class, RecordTableAutofillController::class, RecordAutofillSettingController::class, RecordExportController::class, RecordFavoriteController::class, RecordMassSendController::class, RecordPreviewController::class, RecordAutofillController::class, RecordChangeController::class, RelatedRecordController::class, RecordTaskTickController::class, RecordTableQuery::class, RecordPageProps::class, RecordActivity::class, RecordValueController::class, RelatedRecordsQuery::class, RelatedTables::class, ServeReactPages::class, ReactPages::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->url = CompanyResource::getUrl(tenant: $this->workspace);
});

it('shows a workspace on the list the React page with only its own companies', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();
    Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Records/Index')
        ->where('rows.total', 1)
        ->where('rows.data.0.id', $company->id)
        ->where('rows.data.0.cells.name.text', $company->name));
});

it('serves the workspace of the address to a member who last used another one', function (): void {
    $address = Workspace::factory()->create();
    $address->users()->attach($this->user, ['role' => WorkspaceRole::Member->value]);
    config()->set('relaticle.features.react_pages', [$address->getKey()]);
    $company = Company::factory()->for($address)->create();
    Company::factory()->for($this->workspace)->create();
    $url = CompanyResource::getUrl(tenant: $address);

    $this->get($url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('rows.total', 1)
        ->where('rows.data.0.id', $company->id));

    $this->put("{$url}/table", ['view' => null, 'state' => ['columns' => [], 'sort' => null, 'rules' => [], 'deleted' => null, 'perPage' => 25, 'widths' => [], 'labels' => [], 'pinned' => []]])
        ->assertRedirect($url);
});

it('saves a change of the table and shows it on the next visit', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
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
        ->where('rows.data.0.id', $globex->id)
        ->where('rows.data.1.id', $acme->id)
        ->where('rows.total', 2));
});

it('shows a company of the workspace and hides one of another workspace', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $task = $company->tasks()->create(['title' => 'Book the demo', 'workspace_id' => $this->workspace->getKey()]);
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $this->get("{$this->url}/{$company->id}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Records/Show')
        ->where('record.name', 'Acme')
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

it('previews a company with its neighbours in the filtered and sorted list', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    [$globex, $acme, $hidden, $dunder] = array_map(
        fn (string $name): Company => Company::factory()->for($this->workspace)->create(['name' => $name]),
        ['Globex Inc', 'Acme Inc', 'Contoso Ltd', 'Dunder Inc'],
    );
    $list = http_build_query([
        'sort' => 'name:asc',
        'filters' => ['conditions' => ['match' => 'all', 'rules' => [['field' => 'name', 'condition' => 'contains', 'value' => 'Inc']]]],
    ]);
    $place = fn (Company $company, int $position): ?array => $this->getJson("{$this->url}/table/{$company->id}/preview?{$list}&position={$position}")
        ->assertOk()
        ->assertJsonPath('page.record.id', $company->id)
        ->json('place');

    expect($place($acme, 0))->toMatchArray(['position' => 0, 'previous' => null, 'next' => $dunder->id])
        ->and($place($dunder, 1))->toMatchArray(['position' => 1, 'previous' => $acme->id, 'next' => $globex->id])
        ->and($place($dunder, 1)['label'])->toContain('2', '3')
        ->and($place($globex, 0))->toMatchArray(['position' => 2, 'previous' => $dunder->id, 'next' => null])
        ->and($place($hidden, 0))->toBeNull();
});

it('finds the neighbours of a preview across two pages of the list', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $companies = array_map(
        fn (int $number): Company => Company::factory()->for($this->workspace)->create(['name' => sprintf('Company %02d', $number)]),
        range(1, 27),
    );
    $place = fn (int $index, string $query): ?array => $this->getJson("{$this->url}/table/{$companies[$index]->id}/preview?sort=name:asc&{$query}")->json('place');

    expect($place(24, 'page=1&position=24'))->toMatchArray(['position' => 24, 'previous' => $companies[23]->id, 'next' => $companies[25]->id])
        ->and($place(26, 'page=2&position=3'))->toMatchArray(['position' => 26, 'previous' => $companies[25]->id, 'next' => null])
        ->and($place(26, 'page=1&position=3'))->toBeNull();
});

it('previews a deleted company, hides one of another workspace and leaves the recent records alone', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $deleted = Company::factory()->for($this->workspace)->create(['deleted_at' => now()]);
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $this->getJson("{$this->url}/table/{$deleted->id}/preview?position=0")
        ->assertOk()
        ->assertJsonPath('page.can.restore', true)
        ->assertJsonPath('place', null)
        ->assertJsonPath('strings.form.search', __('custom-attributes::custom-attributes.option.search_placeholder'));
    $this->getJson("{$this->url}/table/{$foreign->id}/preview?position=0")->assertNotFound();
    $this->getJson("{$this->url}/table/{$deleted->id}/preview")->assertOk()->assertJsonPath('place', null);
    $this->getJson("{$this->url}/table/{$deleted->id}/preview?position=-1")->assertJsonValidationErrorFor('position');

    expect(resolve(RecentRecords::class)->references($this->workspace->getKey()))->toBe([]);
});

it('writes the name of the records inside a sentence the way the language does', function (string $locale, string $select): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->user->forceFill(['locale' => $locale])->save();

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('strings.ui.select', $select));
})->with([['en', 'Select companies'], ['de', 'Unternehmen auswählen']]);

it('stars a company, moves it to a folder and takes the star away', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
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

it('refuses a star on a deleted company, on one of another workspace and in a folder of another member', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();
    $stranger = User::factory()->withWorkspace()->create();
    $foreign = Company::factory()->for($stranger->currentWorkspace)->create();
    $folder = Favorite::factory()->folder()->for($this->workspace)->for($stranger)->create();

    $this->put("{$this->url}/{$foreign->id}/favorite", ['folder' => null])->assertNotFound();
    $this->put("{$this->url}/{$company->id}/favorite", ['folder' => $folder->id])->assertNotFound();
    $company->delete();
    $this->put("{$this->url}/{$company->id}/favorite", ['folder' => null])->assertNotFound();

    expect(Favorite::query()->withoutGlobalScopes()->whereNotNull('record_id')->count())->toBe(0);
});

it('reads a list and a company ahead of the click, and counts the company as opened only after it', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();
    $opened = fn (): array => array_column(resolve(RecentRecords::class)->references($this->workspace->getKey()), 'id');

    $this->get($this->url, ['Purpose' => 'prefetch'])->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('rows.data.0.id', $company->id));
    $ahead = $this->get("{$this->url}/{$company->id}", ['Purpose' => 'prefetch'])
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('activity')->has('related')->missing('lateBadges'));
    expect($opened())->toBe([]);

    $ahead->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->loadDeferredProps(fn (AssertableInertia $page): AssertableInertia => $page->has('lateBadges')));
    expect($opened())->toBe([$company->id]);
});

it('does not read a list ahead when opening it would change the table the member left', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $state = ['columns' => [], 'sort' => 'name:desc', 'rules' => [], 'deleted' => null, 'perPage' => 50, 'widths' => [], 'labels' => [], 'pinned' => []];
    $active = fn (): string => $this->get("{$this->url}?page=1")->inertiaProps('views.active');
    $this->post("{$this->url}/views", ['view' => null, 'state' => $state, 'name' => 'Big accounts'])->assertRedirect();
    $view = SavedView::query()->withoutGlobalScopes()->sole();
    $this->put("{$this->url}/views/order", ['order' => [$view->id, 'list']])->assertRedirect();
    $this->followingRedirects()->get("{$this->url}?view=all")->assertOk();

    $this->get($this->url, ['Purpose' => 'prefetch'])->assertStatus(425)->assertContent('');
    expect($active())->toBe('list');

    $this->get($this->url)->assertOk();
    expect($active())->toBe($view->id);
    $this->get($this->url, ['Purpose' => 'prefetch'])->assertOk();
});

it('creates, renames, copies, orders, opens and deletes a view', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $state = ['columns' => [], 'sort' => 'name:desc', 'rules' => [], 'deleted' => null, 'perPage' => 50, 'widths' => [], 'labels' => [], 'pinned' => []];
    $entries = fn (): array => $this->get("{$this->url}?page=1")->inertiaProps('views');
    $named = fn (string $name): SavedView => SavedView::query()->withoutGlobalScopes()->where('name', $name)->sole();

    $this->post("{$this->url}/views", ['view' => null, 'state' => $state, 'name' => ''])->assertSessionHasErrors('name');
    $this->post("{$this->url}/views", ['view' => null, 'state' => $state, 'name' => 'Big accounts'])->assertRedirect();
    $view = $named('Big accounts');
    expect($entries()['active'])->toBe($view->id)
        ->and($view->tableState()->sort)->toBe('name:desc');

    $this->put("{$this->url}/views/{$view->id}", ['name' => 'Key accounts'])->assertRedirect();
    $this->post("{$this->url}/views/{$view->id}/copy")->assertRedirect();
    $copy = SavedView::query()->withoutGlobalScopes()->whereKeyNot($view->id)->sole();
    expect($view->refresh()->name)->toBe('Key accounts')
        ->and($copy->tableState()->sort)->toBe('name:desc');

    $this->put("{$this->url}/views/order", ['order' => [$copy->id, 'nope', 'list', $view->id]])->assertRedirect();
    expect(array_column($entries()['entries'], 'key'))->toBe([$copy->id, 'list', $view->id]);

    $this->get("{$this->url}?view=all")->assertRedirect();
    expect($entries()['active'])->toBe('list');
    $this->get("{$this->url}?view={$copy->id}")->assertRedirect();
    expect($entries()['active'])->toBe($copy->id);

    $this->delete("{$this->url}/views/{$copy->id}", ['view' => $copy->id, 'state' => $state])->assertRedirect();
    expect($entries())->active->toBe('list')
        ->and(SavedView::query()->withoutGlobalScopes()->pluck('id')->all())->toBe([$view->id]);
});

it('leaves the view of another member alone', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $state = ['columns' => [], 'sort' => null, 'rules' => [], 'deleted' => null, 'perPage' => 25, 'widths' => [], 'labels' => [], 'pinned' => []];
    $view = SavedView::factory()->for(User::factory())->for($this->workspace)->create(['name' => 'Private']);

    $this->put("{$this->url}/views/{$view->id}", ['name' => 'Taken'])->assertRedirect();
    $this->post("{$this->url}/views/{$view->id}/copy")->assertRedirect();
    $this->delete("{$this->url}/views/{$view->id}", ['view' => null, 'state' => $state])->assertRedirect();
    $this->get("{$this->url}?view={$view->id}")->assertRedirect();

    expect(SavedView::query()->withoutGlobalScopes()->pluck('name')->all())->toBe(['Private'])
        ->and($this->get("{$this->url}?page=1")->inertiaProps('views.active'))->toBe('list');
});

it('offers only members of the workspace when a filter searches for an owner', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $member = User::factory()->create(['name' => 'Nora Quill']);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    User::factory()->withWorkspace()->create(['name' => 'Nora Stranger']);
    $search = fn (string $field): TestResponse => $this->getJson("{$this->url}/table/options?".http_build_query(['field' => $field, 'search' => 'Nora']));

    $field = collect($this->get($this->url)->inertiaProps('fields'))->firstWhere('kind', 'member');

    $search($field['key'])->assertOk()->assertJsonCount(1)->assertJsonPath('0.label', 'Nora Quill');
    $search('nope')->assertOk()->assertExactJson([]);
});

it('lists every record a company links to and hides those of another workspace', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $partners = RecordFieldFixture::record($this->workspace, 'company', 'people', 'partners', RelationshipCardinality::ManyToMany);
    $people = People::factory()->for($this->workspace)->count(2)->create();
    $company = Company::factory()->for($this->workspace)->create();
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $company->update(['custom_attributes' => ['partners' => $people->modelKeys()]]));

    $names = $this->getJson("{$this->url}/table/{$company->id}/links/{$partners->id}")->assertOk()->json('*.name');

    expect($names)->toEqualCanonicalizing($people->pluck('name')->all());
    $this->getJson("{$this->url}/table/{$foreign->id}/links/{$partners->id}")->assertNotFound();
});

it('deletes, restores and force deletes only companies of the workspace', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();
    $change = fn (string $change): TestResponse => $this->postJson("{$this->url}/records/{$change}", ['ids' => [$company->id, $foreign->id]])->assertOk();
    $find = fn (Company $record): ?Company => Company::query()->withoutGlobalScopes()->find($record->id);

    $change('delete')->assertJsonPath('status', 'success');
    expect($find($company)->trashed())->toBeTrue()
        ->and($find($foreign)->trashed())->toBeFalse();

    $change('restore');
    expect($find($company)->trashed())->toBeFalse();

    $change('force-delete');
    expect($find($company))->toBeNull()
        ->and($find($foreign))->not->toBeNull();
});

it('refuses `:dataset` to a member who may not do it', function (string $change, bool $trashed): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $company = Company::factory()->for($this->workspace)->create(['deleted_at' => $trashed ? now() : null]);

    $this->actingAs($viewer)->postJson("{$this->url}/records/{$change}", ['ids' => [$company->id]])->assertForbidden();

    expect(Company::withTrashed()->find($company->id)?->trashed())->toBe($trashed);
})->with([
    'delete' => ['delete', false],
    'restore' => ['restore', true],
    'force-delete' => ['force-delete', true],
]);

it('restores the free companies and names the one whose domain was taken', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $domains = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'company', 'domains');
    $holding = function (string $name, string $domain, bool $deleted) use ($domains): Company {
        $company = Company::factory()->for($this->workspace)->create(['name' => $name]);
        $company->saveCustomAttributeValue($domains, [$domain], $this->workspace);

        return $deleted ? tap($company)->delete() : $company;
    };
    $free = $holding('Globex', 'globex.test', true);
    $blocked = $holding('Acme', 'acme.test', true);
    $holding('Acme Returns', 'acme.test', false);

    $this->postJson("{$this->url}/records/restore", ['ids' => [$free->id, $blocked->id]])->assertOk()
        ->assertJsonPath('status', 'warning')
        ->assertJsonPath('title', "1 record wasn't restored")
        ->assertJsonPath('body', 'Acme: acme.test in Domains now belongs to Acme Returns.');

    expect($free->fresh()->trashed())->toBeFalse()
        ->and($blocked->fresh()->trashed())->toBeTrue();
});

it('exports the companies the list shows, with the columns and labels the reader picked', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    Storage::fake('local');
    [$globex, $acme] = [
        Company::factory()->for($this->workspace)->create(['name' => 'Globex']),
        Company::factory()->for($this->workspace)->create(['name' => 'Acme']),
    ];
    Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create(['name' => 'Globex']);
    $rows = function (): array {
        $export = Export::query()->latest('id')->firstOrFail();
        $csv = collect(Storage::disk('local')->files($export->getFileDirectory()))->filter(fn (string $file): bool => str_ends_with($file, '.csv'))->sort();

        return $csv->sortByDesc(fn (string $file): bool => str_ends_with($file, 'headers.csv'))->flatMap(fn (string $file): array => explode("\n", trim(Storage::disk('local')->get($file), "\u{FEFF}\n")))->values()->all();
    };
    $columns = [['name' => 'name', 'label' => 'Account'], ['name' => 'id', 'label' => 'ID']];

    expect(array_column($this->getJson("{$this->url}/export")->assertOk()->json(), 'label'))->toContain('Company Name', 'Domains');

    $filter = http_build_query(['filters' => ['conditions' => ['rules' => [['field' => 'name', 'condition' => 'contains', 'value' => 'glo']]]]]);
    $this->postJson("{$this->url}/export?{$filter}", ['columns' => $columns])->assertOk();
    expect($rows())->toBe(['ID,Account', "{$globex->id},Globex"]);

    $this->postJson("{$this->url}/export", ['columns' => $columns, 'ids' => [$acme->id]])->assertOk();
    expect($rows())->toBe(['ID,Account', "{$acme->id},Acme"]);

    $this->postJson("{$this->url}/export", ['columns' => [['name' => 'secret', 'label' => 'Secret']]])->assertJsonValidationErrors('columns.0.name');
    $this->postJson("{$this->url}/export", ['columns' => []])->assertJsonValidationErrors('columns');
});

it('exports every column, the records a company links to included', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    Storage::fake('local');
    RecordFieldFixture::record($this->workspace, 'company', 'people', 'partners', RelationshipCardinality::ManyToMany);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Priya Nair']);
    [$company] = Company::factory()->for($this->workspace)->count(2)->create()->all();
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $company->update(['custom_attributes' => ['partners' => [$person->id]]]));

    $this->postJson("{$this->url}/export", ['columns' => $this->getJson("{$this->url}/export")->json()])->assertOk()
        ->assertJsonPath('links.*.label', ['Download .csv', 'Download .xlsx']);

    $export = Export::query()->sole();
    expect($export->successful_rows)->toBe(2)
        ->and(Storage::disk('local')->get("{$export->getFileDirectory()}/0000000000000001.csv"))->toContain('Priya Nair');
});

it('says an export has started when a worker runs it', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    config()->set('queue.default', 'redis');
    ExportAction::fake();
    Company::factory()->for($this->workspace)->count(2)->create();

    $this->postJson("{$this->url}/export", ['columns' => [['name' => 'name', 'label' => 'Name']]])->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('title', 'Export started');

    expect(Export::query()->sole())->total_rows->toBe(2)->workspace_id->toBe($this->workspace->getKey());
});

it('keeps the export from a member who may not take data out', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);

    $this->actingAs($viewer)->getJson("{$this->url}/export")->assertForbidden();
    $this->postJson("{$this->url}/export", ['columns' => [['name' => 'name', 'label' => 'Name']]])->assertForbidden();

    expect(Export::query()->count())->toBe(0);
});

it('creates an attribute for companies and shows its column', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $create = fn (array $data): TestResponse => $this->postJson("{$this->url}/attributes", $data);

    $create(['name' => 'Tier', 'type' => 'select', 'options' => [['name' => 'Gold'], ['name' => 'Silver']], 'entity_type' => 'people'])->assertOk()
        ->assertJson(['title' => 'Tier added to this view', 'code' => 'tier', 'fitsOnCards' => true]);
    $create(['name' => 'R&D notes', 'type' => 'textarea'])->assertOk()->assertJson(['title' => 'R&D notes added to this view', 'fitsOnCards' => false]);

    $tier = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'company', 'tier');
    $column = collect($this->get($this->url)->inertiaProps('table.columns'))->firstWhere('attribute', $tier->getKey());
    expect($tier->options()->withoutGlobalScopes()->orderBy('sort_order')->pluck('name')->all())->toBe(['Gold', 'Silver'])
        ->and($column)->label->toBe('Tier')->shown->toBeTrue();

    $create(['name' => 'tier', 'type' => 'text'])->assertJsonValidationErrors(['name' => 'An attribute named tier already exists.']);
    $create(['name' => 'Size', 'type' => 'select', 'options' => [['name' => 'Big'], ['name' => 'big']]])->assertJsonValidationErrors(['options.1.name' => 'This option is already listed.']);
});

it('keeps a member who may not manage fields from creating an attribute', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);

    $this->actingAs($member)->postJson("{$this->url}/attributes", ['name' => 'Tier', 'type' => 'text'])->assertForbidden();

    expect($this->get($this->url)->inertiaProps('attributeTypes'))->toBe([]);
});

/** @return list<TestResponse> */
function callCompanyRoutes(string $url, Company $company): array
{
    return array_map(fn (array $route): TestResponse => test()->call($route[0], "{$url}/{$route[1]}"), [
        ['PUT', 'table'], ['GET', 'table/options'], ['GET', "table/{$company->id}/links/x"], ['GET', "table/{$company->id}/preview?position=0"],
        ['POST', 'records/delete'], ['GET', 'export'], ['POST', 'export'], ['POST', 'attributes'], ['PUT', 'views/order'], ['POST', 'views'], ['PUT', 'views/x'], ['DELETE', 'views/x'], ['POST', 'views/x/copy'],
        ['PUT', "{$company->id}/favorite"], ['DELETE', "{$company->id}/favorite"],
        ['GET', "{$company->id}/activity"], ['GET', "{$company->id}/related/task"], ['POST', "{$company->id}/related/task/delete"], ['POST', "{$company->id}/tasks/x/tick"],
        ['GET', "values/company:{$company->id}/x"], ['PUT', "values/company:{$company->id}/x"], ['DELETE', "values/company:{$company->id}/x"],
    ]);
}

it('hides the routes of the React page from a workspace that is not on the list', function (): void {
    foreach (callCompanyRoutes($this->url, Company::factory()->for($this->workspace)->create()) as $response) {
        $response->assertGone();
    }
});

it('sends a member with an unverified email to the verification page from every route', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->user->forceFill(['email_verified_at' => null])->save();

    foreach (callCompanyRoutes($this->url, Company::factory()->for($this->workspace)->create()) as $response) {
        $response->assertRedirect(Filament::getPanel('app')->getEmailVerificationPromptUrl());
    }
});

it('reads workspace IDs with spaces around them', function (): void {
    putenv('RELATICLE_FEATURE_REACT_PAGES= first, second ,');

    expect((require config_path('relaticle.php'))['features']['react_pages'])->toBe(['first', 'second']);
})->after(fn (): bool => putenv('RELATICLE_FEATURE_REACT_PAGES'));

it('serves every workspace and the pages outside one with a star', function (): void {
    config()->set('relaticle.features.react_pages', ['*']);

    auth()->logout();

    $this->get(Filament::getPanel('app')->getLoginUrl())->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Auth/SignIn'));
    $this->actingAs($this->user)->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Records/Index'));
});

it('keeps the Filament pages for a workspace that is not on the list', function (): void {
    config()->set('relaticle.features.react_pages', [User::factory()->withWorkspace()->create()->currentWorkspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();

    $this->get($this->url)->assertOk()->assertSeeLivewire(ListCompanies::class);
    $this->get("{$this->url}/{$company->id}")->assertOk()->assertSeeLivewire(ViewCompany::class)->assertDontSee('data-page=', false);
});

it('hides the React page from a user outside the workspace', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);

    $this->actingAs(User::factory()->withWorkspace()->create())->get($this->url)->assertNotFound();
});

it('sends a signed-out visitor to sign in', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    auth()->logout();

    $this->get($this->url)->assertRedirect(Filament::getLoginUrl());
});

/**
 * @param  array<string, mixed>  $setting
 */
function autofilledCompanyAttribute(Workspace $workspace, string $name, string $type, array $setting): CustomAttribute
{
    $attribute = mappingAttribute($workspace, 'company', $name, $type);
    $attribute->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['enabled' => true, 'confidence' => true, 'new_options' => false, ...$setting]])]);

    return $attribute;
}

it('says what a run of AI autofill changes and costs, then fills only companies of the workspace', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    AutofillAgent::fake(array_fill(0, 3, ['value' => 'Makes robots.', 'confidence' => 0.9, 'reasoning' => 'The name says so.', 'sources' => []]));
    $pitch = autofilledCompanyAttribute($this->workspace, 'Pitch', 'text', ['type' => 'summarize', 'prompt' => 'Write a pitch.']);
    [$acme, $globex] = Company::factory()->for($this->workspace)->count(2)->create()->all();
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();
    $pitchOf = fn (Company $company): mixed => Company::query()->withoutGlobalScopes()->with('customAttributeValues.customAttribute')->find($company->id)->customAttributeValues->firstWhere('custom_attribute_id', $pitch->id)?->getValue();

    $this->getJson("{$this->url}/autofill")->assertOk()
        ->assertJsonPath('refusal', null)
        ->assertJsonPath('attributes', [['id' => $pitch->id, 'name' => 'Pitch', 'isRunnable' => true]]);
    $this->postJson("{$this->url}/autofill/quote", ['attribute' => $pitch->id])->assertOk()->assertJsonPath('body', trans_choice('enrichment::enrichment.autofill.records', 2, ['count' => 2]));

    $picked = ['attribute' => $pitch->id, 'ids' => [$acme->id, $foreign->id]];
    $this->postJson("{$this->url}/autofill/quote", $picked)->assertOk()->assertJsonPath('body', trans_choice('enrichment::enrichment.autofill.records', 1, ['count' => 1]));
    $this->postJson("{$this->url}/autofill", $picked)->assertOk()->assertJsonPath('0.body', trans_choice('enrichment::enrichment.autofill.recalculating', 1, ['count' => 1]));

    expect($pitchOf($acme))->toBe('Makes robots.')
        ->and($pitchOf($globex))->toBeNull()
        ->and($pitchOf($foreign))->toBeNull();

    $this->getJson("{$this->url}/{$acme->id}/autofill")->assertOk()->assertJsonPath('items.0.filled', true);
    $this->getJson("{$this->url}/{$globex->id}/autofill")->assertOk()->assertJsonPath('items.0.filled', false);
    $this->postJson("{$this->url}/{$globex->id}/autofill")->assertOk()->assertJsonPath('0.status', 'success');
    $this->postJson("{$this->url}/{$foreign->id}/autofill")->assertNotFound();

    expect($pitchOf($globex))->toBe('Makes robots.');

    $globex->delete();
    $this->postJson("{$this->url}/{$globex->id}/autofill")->assertNotFound();
});

it('changes the AI settings of a column and names the field it refuses', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $pitch = autofilledCompanyAttribute($this->workspace, 'Pitch', 'text', ['type' => 'summarize', 'prompt' => 'Write a pitch.']);
    $url = "{$this->url}/autofill/{$pitch->id}/settings";

    $opened = $this->getJson($url)->assertOk()->assertJsonPath('setting.prompt', 'Write a pitch.');
    expect($opened->json('variables.*.path'))->toContain('name');

    $this->putJson($url, ['type' => 'prompt_completion', 'prompt' => 'Sum up {{name|the company}}.'])->assertOk()->assertJsonPath('status', 'success');
    expect(AutofillSetting::of($pitch->fresh())->stored())->toMatchArray(['type' => AutofillType::PromptCompletion->value, 'prompt' => 'Sum up {{name|the company}}.']);

    $this->putJson($url, ['type' => 'prompt_completion', 'prompt' => 'Sum up {{nope}}.'])->assertJsonValidationErrors('prompt');
    $this->putJson($url, ['type' => 'prompt_completion', 'prompt' => str_repeat('a', AutofillSetting::MAX_PROMPT + 1)])->assertJsonValidationErrors(['prompt' => 'prompt']);
    $this->putJson($url, ['type' => 'classify', 'prompt' => 'Pick one.'])->assertJsonValidationErrors('type');
    expect(AutofillSetting::of($pitch->fresh())->prompt)->toBe('Sum up {{name|the company}}.');
});

it('keeps AI autofill from a viewer and its settings from a member who may not manage fields', function (WorkspaceRole $role, bool $canRun): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    AutofillAgent::fake([['value' => 'Makes robots.', 'confidence' => 0.9, 'reasoning' => 'The name says so.', 'sources' => []]]);
    $pitch = autofilledCompanyAttribute($this->workspace, 'Pitch', 'text', ['type' => 'summarize', 'prompt' => 'Write a pitch.']);
    $company = Company::factory()->for($this->workspace)->create();
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);

    $answers = [
        $this->getJson("{$this->url}/autofill"),
        $this->postJson("{$this->url}/autofill/quote", ['attribute' => $pitch->id]),
        $this->getJson("{$this->url}/{$company->id}/autofill"),
        $this->postJson("{$this->url}/autofill", ['attribute' => $pitch->id]),
    ];

    expect(array_map(static fn (TestResponse $answer): int => $answer->status(), $answers))->toBe(array_fill(0, 4, $canRun ? 200 : 403));
    $this->getJson("{$this->url}/autofill/{$pitch->id}/settings")->assertForbidden();
    $this->putJson("{$this->url}/autofill/{$pitch->id}/settings", ['type' => 'summarize'])->assertForbidden();
})->with([
    'viewer' => [WorkspaceRole::Viewer, false],
    'member' => [WorkspaceRole::Member, true],
]);

it('writes and clears one value and shows both in its history', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $seats = mappingAttribute($this->workspace, 'company', 'Seats', 'number');
    $company = Company::factory()->for($this->workspace)->create();
    $url = "{$this->url}/values/company:{$company->id}/{$seats->id}";

    $this->putJson($url, ['value' => '120'])->assertOk();
    $this->putJson($url, ['value' => 'many'])->assertJsonValidationErrors(['value' => 'Seats']);
    expect(mappedValue($company, $seats))->toEqual(120);

    $this->deleteJson($url)->assertOk();
    expect(mappedValue($company, $seats))->toBeNull();

    expect($this->getJson($url)->assertOk()->json('*.value'))->toBe([null, '120'])
        ->and($this->getJson($url)->json('0.actor'))->toBe($this->user->name);
});

it('refuses a value to a viewer and on a company of another workspace', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $seats = mappingAttribute($this->workspace, 'company', 'Seats', 'number');
    $company = Company::factory()->for($this->workspace)->create();
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();
    $refused = ['value' => __('custom-attributes::custom-attributes.value_menu.forbidden')];

    $this->putJson("{$this->url}/values/company:{$foreign->id}/{$seats->id}", ['value' => '5'])->assertJsonValidationErrors($refused);
    $this->getJson("{$this->url}/values/company:{$foreign->id}/{$seats->id}")->assertOk()->assertExactJson([]);

    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    $this->putJson("{$this->url}/values/company:{$company->id}/{$seats->id}", ['value' => '5'])->assertJsonValidationErrors($refused);
    $this->deleteJson("{$this->url}/values/company:{$company->id}/{$seats->id}")->assertJsonValidationErrors($refused);
    expect(mappedValue($company, $seats))->toBeNull();
});

it('drafts one email to the people of the ticked companies', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    Feature::define(EmailIntegration::class, true);
    [$acme, $globex] = Company::factory()->for($this->workspace)->count(2)->create()->all();
    $priya = People::factory()->for($this->workspace)->create(['name' => 'Priya Nair', 'company_id' => $acme->id]);
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $priya->update(['custom_attributes' => ['emails' => ['priya@example.com']]]));

    $this->postJson("{$this->url}/mass-send", ['ids' => [$acme->id]])->assertForbidden();

    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id]));

    $this->postJson("{$this->url}/mass-send", ['ids' => [$acme->id]])->assertOk()
        ->assertJsonPath('notice', null)
        ->assertJsonPath('draft.recipients.0.email', 'priya@example.com')
        ->assertJsonPath('draft.linkRecordId', $acme->id);
    $this->postJson("{$this->url}/mass-send", ['ids' => [$globex->id]])->assertOk()
        ->assertJsonPath('draft', null)
        ->assertJsonPath('notice.status', 'warning');
});

it('lists, searches, sorts and pages only the records of the company', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    [$company, $other] = Company::factory()->for($this->workspace)->count(2)->create()->all();
    $task = fn (string $title, Company $linked, string $due): Task => tap(Task::factory()->for($this->workspace)->create(['title' => $title, 'custom_attributes' => ['due_date' => $due]]), $linked->tasks()->attach(...));
    $call = $task('Call back', $company, '2026-03-02 09:00:00');
    $send = $task('Send the 100% offer', $company, '2026-03-01 09:00:00');
    $task('Call the other one', $other, '2026-03-01 09:00:00');
    $mina = User::factory()->create(['name' => 'Mina Member']);
    $this->workspace->users()->attach($mina, ['role' => WorkspaceRole::Member->value]);
    $call->assignees()->attach($mina);
    $titles = fn (string $query = ''): array => $this->getJson("{$this->url}/{$company->id}/related/task{$query}")->assertOk()->json('data.*.title');
    $due = 'custom_attributes.due_date';

    expect($titles())->toEqualCanonicalizing(['Call back', 'Send the 100% offer'])
        ->and($titles('?search=0%25'))->toBe(['Send the 100% offer'])
        ->and($titles('?search=mina'))->toBe(['Call back'])
        ->and($titles('?search=call+offer'))->toBe([])
        ->and($titles("?sort={$due}:asc"))->toBe(['Send the 100% offer', 'Call back'])
        ->and($titles("?sort={$due}:desc"))->toBe(['Call back', 'Send the 100% offer'])
        ->and($titles('?page=2'))->toBe([])
        ->and($this->getJson("{$this->url}/{$company->id}/related/task?ids=1&search=offer")->json())->toBe([$send->id]);
});

it('finds a person of the company by a value the table shows', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();
    [$priya] = People::factory()->for($this->workspace)->for($company)->count(2)->create()->all();
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $priya->update(['custom_attributes' => ['emails' => ['priya@example.com']]]));

    $this->getJson("{$this->url}/{$company->id}/related/people?search=priya@example")->assertOk()
        ->assertJsonPath('data.*.id', [$priya->id])
        ->assertJsonPath('ticks', null);
});

it('attaches, detaches and deletes tasks and notes of the company', function (string $entity, string $model, string $relation): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    [$company, $other] = Company::factory()->for($this->workspace)->count(2)->create()->all();
    [$record, $elsewhere] = $model::factory()->for($this->workspace)->count(2)->create()->all();
    $other->{$relation}()->attach([$record->id, $elsewhere->id]);
    $foreign = $model::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();
    $change = fn (string $change, string $id): TestResponse => $this->postJson("{$this->url}/{$company->id}/related/{$entity}/{$change}", ['ids' => [$id]]);
    $linked = fn (Company $company): array => $company->{$relation}()->pluck("{$relation}.id")->all();

    $change('attach', $record->id)->assertOk()->assertJsonPath('title', 'Attached');
    $change('attach', $foreign->id)->assertNotFound();
    expect($linked($company))->toBe([$record->id])
        ->and($linked($other))->toEqualCanonicalizing([$record->id, $elsewhere->id]);

    $change('detach', $record->id)->assertOk()->assertJsonPath('title', 'Detached');
    expect($linked($company))->toBe([])
        ->and($linked($other))->toContain($record->id);

    $change('attach', $record->id);
    $change('delete', $elsewhere->id);
    $change('delete', $record->id)->assertOk()->assertJsonPath('title', 'Deleted');
    expect($linked($other))->toBe([$elsewhere->id]);
})->with([
    'task' => ['task', Task::class, 'tasks'],
    'note' => ['note', Note::class, 'notes'],
]);

it('shows a viewer the tasks of a company and refuses every change', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $company = Company::factory()->for($this->workspace)->create();
    [$linked, $loose] = Task::factory()->for($this->workspace)->count(2)->create()->all();
    $company->tasks()->attach($linked);
    $this->actingAs($viewer);

    $this->getJson("{$this->url}/{$company->id}/related/task")->assertOk()
        ->assertJsonPath('data.0.id', $linked->id)
        ->assertJsonPath('data.0.can', ['update' => false, 'delete' => false]);
    $this->postJson("{$this->url}/{$company->id}/related/task/attach", ['ids' => [$loose->id]])->assertForbidden();
    $this->postJson("{$this->url}/{$company->id}/related/task/detach", ['ids' => [$linked->id]])->assertForbidden();
    $this->postJson("{$this->url}/{$company->id}/related/task/delete", ['ids' => [$linked->id]])->assertForbidden();
    $this->postJson("{$this->url}/{$company->id}/tasks/{$linked->id}/tick")->assertForbidden();

    expect($company->tasks()->pluck('tasks.id')->all())->toBe([$linked->id]);
});

it('ticks a task of the company off and gives it the old status back', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $company = Company::factory()->for($this->workspace)->create();
    $status = WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'status')->load('options');
    $doing = (string) $status->options->firstWhere('name', 'In progress')->getKey();
    $task = Task::factory()->for($this->workspace)->create(['custom_attributes' => ['status' => $doing, 'due_date' => now()->subDay()->toDateTimeString()]]);
    $company->tasks()->attach($task);
    $loose = Task::factory()->for($this->workspace)->create();
    $ticks = fn (): array => $this->getJson("{$this->url}/{$company->id}/related/task")->json('ticks');
    $current = fn (): string => (string) $task->fresh(['customAttributeValues.customAttribute'])->getCustomAttributeValue($status);

    expect($ticks())->toBe(['done' => [], 'late' => [$task->id]]);

    $this->postJson("{$this->url}/{$company->id}/tasks/{$task->id}/tick")->assertOk()->assertJsonPath('previous', $doing);
    expect($ticks())->toBe(['done' => [$task->id], 'late' => []]);

    $this->deleteJson("{$this->url}/{$company->id}/tasks/{$task->id}/tick", ['status' => $doing])->assertOk();
    expect($current())->toBe($doing);

    $this->postJson("{$this->url}/{$company->id}/tasks/{$loose->id}/tick")->assertNotFound();
});

it('lists what happened to a company by week, twenty entries at a time', function (): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->travelTo('2026-11-02 10:00:00');
    $company = Company::withoutEvents(fn (): Company => Company::factory()->for($this->workspace)->create(['name' => 'Old name']));
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();
    $company->notes()->attach(Note::factory()->for($this->workspace)->count(20)->create());
    $this->travelTo('2026-11-11 10:00:00');
    $company->update(['name' => 'New name']);
    $read = fn (int $count): TestResponse => $this->getJson("{$this->url}/{$company->id}/activity?count={$count}")->assertOk();

    $first = $read(0)->assertJsonPath('groups.*.label', ['This week', 'Last week'])->assertJsonPath('hasMore', true);
    expect($first->json('groups.*.entries.*.id'))->toHaveCount(20)
        ->and($first->json('groups.0.entries'))->toHaveCount(1)
        ->and($first->json('groups.0.entries.0.title'))->toBe($this->user->name)
        ->and($first->json('groups.0.entries.0.changes.0'))->toMatchArray(['label' => 'Name', 'old' => 'Old name', 'new' => 'New name']);

    expect($read(40)->assertJsonPath('hasMore', false)->json('groups.*.entries.*.id'))->toHaveCount(21);
    $this->getJson("{$this->url}/{$foreign->id}/activity")->assertNotFound();
});

it('keeps the subject of a private email of a colleague out of the activity', function (EmailPrivacyTier $tier, bool $isSeen): void {
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $colleague->id]));
    $company = Company::factory()->for($this->workspace)->create();
    $email = Email::factory()->inbound()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $colleague->id, 'connected_account_id' => $account->getKey(),
        'subject' => 'Our secret price', 'privacy_tier' => $tier, 'sent_at' => now()->subMinute(),
    ]);
    $company->emails()->attach($email->getKey());

    $answer = $this->getJson("{$this->url}/{$company->id}/activity")->assertOk();

    expect(str_contains((string) $answer->getContent(), 'Our secret price'))->toBe($isSeen);
})->with([
    'metadata only' => [EmailPrivacyTier::METADATA_ONLY, false],
    'full' => [EmailPrivacyTier::FULL, true],
]);
