<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\CompanyField;
use App\Enums\MediaCollection;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Web\Records\Presenters\RecordCells;
use App\Web\Records\Presenters\RecordChips;
use App\Web\Records\Presenters\RecordOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Helpers\RecordFieldFixture;

mutates(RecordChips::class, RecordCells::class, RecordOptions::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

function chipMediaQueries(Closure $read): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $read();
    DB::disableQueryLog();

    return collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], '"media"'))->count();
}

/** @return array<string, mixed> */
function companyChipOnPeopleList(People $person): array
{
    $row = collect(test()->get(route('app.people.index', test()->workspace))->assertOk()->inertiaProps('rows.data'))->firstWhere('id', $person->id);

    return $row['cells']['company.name']['records'][0];
}

function expectFlatMediaQueries(Closure $read, Closure $addMore): void
{
    $addMore();
    $before = chipMediaQueries($read);
    $addMore();

    expect(chipMediaQueries($read))->toBe($before);
}

function personWithPhoto(array $attributes = []): People
{
    return People::factory()->recycle([test()->user, test()->workspace])->withAvatar()->create(['name' => 'Adam Clark', ...$attributes]);
}

it('draws a company without a logo with the shared company icon, square', function (): void {
    $acme = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    $zeta = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Zeta Industries']);
    $chips = [
        companyChipOnPeopleList(People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => $acme->getKey()])),
        companyChipOnPeopleList(People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => $zeta->getKey()])),
    ];

    expect(array_map(fn (array $chip): array => [$chip['name'], $chip['avatarUrl'], $chip['icon'], $chip['avatarShape']], $chips))->toBe([
        ['Acme Corp', null, CrmEntity::Company->iconPath(), 'rounded-md'],
        ['Zeta Industries', null, CrmEntity::Company->iconPath(), 'rounded-md'],
    ]);
});

it('draws a company with a domain with its logo', function (): void {
    config()->set('services.brandfetch.client_id', 'test-client');
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Acme Corp',
        'custom_attributes' => [CompanyField::DOMAINS->value => ['acme.com']],
    ]);

    $chip = companyChipOnPeopleList(People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => $company->getKey()]));

    expect($chip['avatarUrl'])->toStartWith('https://cdn.brandfetch.io/domain/acme.com/')
        ->and($chip['icon'])->toBeNull();
});

it('draws a person with no photo with the shared person icon, round', function (): void {
    $note = Note::factory()->recycle([$this->user, $this->workspace])->create();
    $note->people()->attach(People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Adam Clark']));

    $chip = $this->get(route('app.notes.list', $this->workspace))->assertOk()->inertiaProps('rows.data.0.cells.relations.records.0');

    expect([$chip['name'], $chip['avatarUrl'], $chip['icon'], $chip['avatarShape']])->toBe(['Adam Clark', null, CrmEntity::People->iconPath(), 'rounded-full']);
});

it('draws a person with a photo as the photo, and with the icon while the photo never converted', function (): void {
    Storage::fake('local');
    $person = People::factory()->recycle([$this->user, $this->workspace])->withAvatar()->create(['name' => 'Adam Clark']);
    $url = route('people.avatar', ['people' => $person->getKey(), 'media' => $person->getFirstMedia(MediaCollection::Avatar->value)->uuid]);
    $nameCell = fn (): array => $this->get(route('app.people.index', $this->workspace))->assertOk()->inertiaProps('rows.data.0.cells.name');

    expect($nameCell()['image'])->toBe($url);

    $person->getFirstMedia(MediaCollection::Avatar->value)->forceFill(['generated_conversions' => []])->save();

    expect($nameCell()['image'] ?? null)->toBeNull();
});

it('sends no chip when the related record is missing', function (): void {
    People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => null]);

    expect($this->get(route('app.people.index', $this->workspace))->assertOk()->inertiaProps('rows.data.0.cells')['company.name']['records'] ?? [])->toBe([]);
});

it('draws pictures and icons in the search results and the record picker', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);

    $result = $this->getJson(route('app.frame.search', $this->workspace).'?q=Acme')->assertOk()->json('groups.0.results.0');
    $option = $this->getJson(route('app.records.forms.options', ['workspace' => $this->workspace, 'records' => 'people']).'?types[]=company')->assertOk()->json('0');

    expect([$result['name'], $result['icon'], $result['isRound']])->toBe(['Acme Corp', CrmEntity::Company->iconPath(), false])
        ->and([$option['id'], $option['label'], $option['icon'], $option['circular']])->toBe([$company->id, 'Acme Corp', CrmEntity::Company->iconPath(), false]);
});

dataset('lists and pickers of company logos', [
    'companies list' => [fn (): string => route('app.companies.index', test()->workspace), 'rows.data'],
    'people list' => [fn (): string => route('app.people.index', test()->workspace), 'rows.data'],
    'record picker' => [fn (): string => route('app.records.forms.options', ['workspace' => test()->workspace, 'records' => 'people']).'?types[]=company', null],
]);

it('reads company logos without a query per company on the :dataset', function (Closure $url, ?string $prop): void {
    Storage::fake('local');
    $addCompany = function (): void {
        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        $company->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);
        People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => $company->getKey()]);
    };
    $addCompany();
    $read = fn () => $prop === null ? $this->getJson($url())->assertOk() : $this->get($url())->assertOk()->inertiaProps($prop);

    expectFlatMediaQueries($read, function () use ($addCompany): void {
        $addCompany();
        $addCompany();
    });
})->with('lists and pickers of company logos');

dataset('places that draw person photos', [
    'people list' => [fn (): string => route('app.people.index', test()->workspace), 'rows.data'],
    'search' => [fn (): string => route('app.frame.search', test()->workspace).'?q=Adam', null],
    'favorites' => [fn (): string => route('app.companies.index', test()->workspace), 'favorites'],
    'record picker' => [fn (): string => route('app.records.forms.options', ['workspace' => test()->workspace, 'records' => 'notes']).'?types[]=people', null],
]);

it('reads person photos without a query per person in the :dataset', function (Closure $url, ?string $prop): void {
    Storage::fake('local');
    $addPerson = function (): void {
        $person = personWithPhoto();
        favoriteFor($this->user, $this->workspace, $person, Favorite::query()->count() + 1);
    };
    $addPerson();
    $photo = People::query()->sole()->getFilamentAvatarUrl();
    $read = function () use ($url, $prop, $photo): void {
        $answer = $prop === null ? $this->getJson($url())->assertOk()->json() : $this->get($url())->assertOk()->inertiaProps($prop);
        expect(json_encode($answer, JSON_UNESCAPED_SLASHES))->toContain($photo);
    };

    expectFlatMediaQueries($read, function () use ($addPerson): void {
        $addPerson();
        $addPerson();
    });
})->with('places that draw person photos');

it('reads person photos without a query per person on a company people tab', function (): void {
    Storage::fake('local');
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    personWithPhoto(['company_id' => $company->getKey()]);
    $related = route('app.records.related.index', ['workspace' => $this->workspace, 'records' => 'companies', 'record' => $company, 'entity' => 'people']);

    expectFlatMediaQueries(fn () => $this->getJson($related)->assertOk(), function () use ($company): void {
        personWithPhoto(['company_id' => $company->getKey()]);
        personWithPhoto(['company_id' => $company->getKey()]);
    });
});

it('reads linked person photos without a query per person on the :dataset list', function (string $model, string $list): void {
    Storage::fake('local');
    $addLinked = fn () => $model::factory()->recycle([$this->user, $this->workspace])->create()->people()->attach(personWithPhoto());
    $addLinked();

    expectFlatMediaQueries(fn () => $this->get(route($list, $this->workspace))->assertOk()->inertiaProps('rows.data'), function () use ($addLinked): void {
        $addLinked();
        $addLinked();
    });
})->with([
    'notes' => [Note::class, 'app.notes.list'],
    'tasks' => [Task::class, 'app.tasks.index'],
]);

it('reads person photos without a query per person in a record custom attribute column', function (): void {
    Storage::fake('local');
    RecordFieldFixture::record($this->workspace, 'company', 'people', 'advisors');
    $addAdvisor = fn () => Company::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['advisors' => [personWithPhoto()->getKey()]]]);
    $addAdvisor();

    expectFlatMediaQueries(fn () => $this->get(route('app.companies.index', $this->workspace))->assertOk()->inertiaProps('rows.data'), function () use ($addAdvisor): void {
        $addAdvisor();
        $addAdvisor();
    });
});
