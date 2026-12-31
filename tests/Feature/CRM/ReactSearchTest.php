<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Filament\Pages\Records;
use App\Filament\Pages\Search;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\RecentRecords;
use App\Web\Records\Controllers\RecordTypesController;
use App\Web\Records\Presenters\CreateMenu;
use App\Web\Records\ViewModels\RecordTypesViewModel;
use App\Web\Search\Controllers\SearchPageController;
use App\Web\Search\Presenters\RecordRows;
use App\Web\Search\ViewModels\SearchPageViewModel;
use Filament\Facades\Filament;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Models\EmailTemplate;

mutates(SearchPageController::class, SearchPageViewModel::class, RecordRows::class, RecordTypesController::class, RecordTypesViewModel::class, CreateMenu::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->elsewhere = User::factory()->withWorkspace()->create()->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->url = "/app/{$this->workspace->slug}";
    $this->own = fn ($factory) => $factory->recycle([$this->user, $this->workspace]);
    $this->props = function (string $path): array {
        $props = [];
        $this->get("{$this->url}{$path}")->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

        return $props;
    };
});

it('counts the records of the open workspace, type by type', function (): void {
    Feature::define(EmailIntegration::class, true);
    ($this->own)(Company::factory()->count(1001))->createQuietly();
    ($this->own)(Note::factory()->count(2))->create();
    ($this->own)(Task::factory())->create();
    Company::factory()->for($this->elsewhere)->create();

    $page = ($this->props)('/records');

    expect(array_column($page['types'], 'count', 'label'))->toBe(['Companies' => '1,001', 'People' => '0', 'Opportunities' => '0', 'Notes' => '2', 'Emails' => null])
        ->and(array_map(fn (string $url): string => basename((string) parse_url($url, PHP_URL_PATH)), array_column($page['types'], 'url')))->toBe(['companies', 'people', 'opportunities', 'notes', 'email']);
});

it('leaves emails out of the records while they are switched off', function (): void {
    Feature::define(EmailIntegration::class, false);

    expect(array_column(($this->props)('/records')['types'], 'label'))->toBe(['Companies', 'People', 'Opportunities', 'Notes']);
});

it('offers the "+" only to a member who may add records', function (WorkspaceRole $role, array $offered): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member->refresh());

    expect(array_column(($this->props)('/records')['creatable'], 'label'))->toBe($offered);
})->with([
    'member' => [WorkspaceRole::Member, ['Person', 'Company', 'Opportunity', 'Task', 'Note']],
    'viewer' => [WorkspaceRole::Viewer, []],
]);

it('lists what the member opened last on both pages, newest first and once each', function (): void {
    [$solar, $gone] = ($this->own)(Company::factory()->count(2)->sequence(['name' => 'Halden Solar'], ['name' => 'Gone Ltd']))->create();
    $maya = ($this->own)(People::factory()->for($solar))->create(['name' => 'Maya Patel']);
    $foreign = Company::factory()->for($this->elsewhere)->create();

    foreach (["companies/{$solar->id}", "companies/{$gone->id}", "people/{$maya->id}", "companies/{$solar->id}"] as $opened) {
        $this->get("{$this->url}/{$opened}")->assertOk();
    }

    resolve(RecentRecords::class)->remember($this->workspace->getKey(), 'company', $foreign->id);
    $gone->delete();

    foreach (['/records', '/search'] as $path) {
        $rows = ($this->props)($path)['lastOpened'];

        expect(array_column($rows, 'end', 'name'))->toBe(['Halden Solar' => 'Company', 'Maya Patel' => 'Halden Solar'])
            ->and(array_column($rows, 'isRound'))->toBe([false, true])
            ->and(array_column($rows, 'url'))->toBe([url("{$this->url}/companies/{$solar->id}"), url("{$this->url}/people/{$maya->id}")]);
    }
});

it('finds records of the workspace by name, and tells two with one name apart by their company', function (): void {
    foreach (['Halden Solar', 'Kovra Systems'] as $name) {
        ($this->own)(People::factory()->for(($this->own)(Company::factory())->create(['name' => $name])))->create(['name' => 'Maya Patel']);
    }

    ($this->own)(Company::factory())->create(['name' => 'Maya Foods']);
    ($this->own)(Opportunity::factory()->for(Company::query()->withoutGlobalScopes()->where('name', 'Kovra Systems')->sole()))->create(['name' => 'Maya pilot']);
    $task = ($this->own)(Task::factory())->create(['title' => 'Call Maya']);
    Company::factory()->for($this->elsewhere)->create(['name' => 'Maya Foreign']);

    $page = ($this->props)('/search?q=%20Maya%20');
    $found = collect($page['groups'])->mapWithKeys(fn (array $group): array => [$group['label'] => collect($group['rows'])->map(fn (array $row): string => "{$row['name']}: {$row['end']}")->sort()->values()->all()]);

    expect($page['query'])->toBe('Maya')
        ->and($found->sortKeys()->all())->toBe([
            'Companies' => ['Maya Foods: '],
            'Opportunities' => ['Maya pilot: Kovra Systems'],
            'People' => ['Maya Patel: Halden Solar', 'Maya Patel: Kovra Systems'],
            'Tasks' => ['Call Maya: '],
        ])
        ->and(collect($page['groups'])->firstWhere('label', 'Tasks')['rows'][0]['url'])->toBe(url("{$this->url}/tasks")."?task={$task->id}");
});

it('searches for a word that an email template has in its name', function (): void {
    Feature::define(EmailIntegration::class, true);
    EmailTemplate::factory()->create(['workspace_id' => $this->workspace->getKey(), 'created_by' => $this->user->getKey(), 'name' => 'Renewal reminder']);
    ($this->own)(Company::factory())->create(['name' => 'Renewal Partners']);

    expect(array_column(($this->props)('/search?q=Renewal')['groups'], 'label'))->toBe(['Companies']);
    $this->getJson("{$this->url}/frame/search?q=Renewal")->assertOk()->assertJsonPath('groups.*.label', ['companies']);
});

it('searches for nothing until something is typed, and cuts a query nobody types', function (): void {
    ($this->own)(Company::factory())->create();
    $long = str_repeat('a', 1001);

    expect(($this->props)('/search'))->toMatchArray(['query' => '', 'groups' => [], 'lastOpened' => []])
        ->and(($this->props)('/search?q=%20'))->toMatchArray(['query' => '', 'groups' => []])
        ->and(($this->props)("/search?q={$long}")['query'])->toBe(substr($long, 1));
});

it('keeps the old pages for a workspace that is not on React', function (string $path, string $page): void {
    config()->set('relaticle.features.react_pages', []);

    $this->get("{$this->url}{$path}")->assertOk()->assertSeeLivewire($page);
})->with([
    ['/records', Records::class],
    ['/search', Search::class],
]);
