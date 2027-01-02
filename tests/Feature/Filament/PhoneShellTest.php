<?php

declare(strict_types=1);

use App\Enums\PhoneTab;
use App\Enums\WorkspaceRole;
use App\Filament\Pages\AllSettings;
use App\Filament\Pages\Records;
use App\Filament\Pages\Search;
use App\Filament\Resources\CompanyResource;
use App\Models\Company;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Queries\Crm\RecentRecordsQuery;
use App\Support\RecentRecords;
use Filament\Facades\Filament;
use Symfony\Component\DomCrawler\Crawler;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(PhoneTab::class, Records::class, Search::class, AllSettings::class, RecentRecordsQuery::class, RecentRecords::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
});

function phoneTabBar(string $path): Crawler
{
    $workspace = test()->workspace;

    return new Crawler(test()->get("/app/{$workspace->slug}{$path}")->assertOk()->getContent())->filter('.fi-bottom-nav a');
}

/** @return list<string> */
function phoneRowLabels(string $html): array
{
    return new Crawler($html)->filter('.fi-phone-page .fi-phone-row-body')->each(fn (Crawler $row): string => trim($row->text()));
}

it('marks the tab a page belongs to as current', function (string $path, string $tab): void {
    $tabs = phoneTabBar($path);

    expect($tabs->each(fn (Crawler $link): string => trim($link->filter('span')->last()->text())))
        ->toBe(['Home', 'Records', 'Search', 'Tasks', 'Rela'])
        ->and($tabs->filter('.fi-active')->each(fn (Crawler $link): string => trim($link->filter('span')->last()->text())))
        ->toBe([$tab]);
})->with([
    'the dashboard' => ['', 'Home'],
    'the records page' => ['/records', 'Records'],
    'a record list' => ['/companies', 'Records'],
    'a page beneath a record list' => ['/companies/import', 'Records'],
    'search' => ['/search', 'Search'],
    'tasks' => ['/tasks', 'Tasks'],
    'settings' => ['/settings/profile', 'Home'],
]);

it('counts only the records of the open workspace', function (): void {
    Company::factory()->count(2)->recycle([$this->user, $this->workspace])->create();
    Company::factory()->count(3)->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $html = $this->get(Records::getUrl())->assertOk()->getContent();
    $companies = new Crawler($html)->filter('.fi-phone-page a[href="'.CompanyResource::getUrl().'"] .fi-phone-row-end');

    expect(trim($companies->text()))->toBe('2');
});

it('lists the records opened last, newest first and once each', function (): void {
    [$first, $second] = Company::factory()->count(2)->recycle([$this->user, $this->workspace])
        ->sequence(['name' => 'Halden Solar'], ['name' => 'Brandt Advisory'])->create();

    foreach ([$first, $second, $first] as $company) {
        $this->get(CompanyResource::getUrl('view', [$company]))->assertOk();
    }

    expect(phoneRowLabels($this->get(Search::getUrl())->getContent()))->toBe(['Halden Solar', 'Brandt Advisory']);
});

it('drops a deleted record and a record of another workspace from the recent ones', function (): void {
    $deleted = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Gone Ltd']);
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create(['name' => 'Foreign Ltd']);

    $this->get(CompanyResource::getUrl('view', [$deleted]))->assertOk();
    resolve(RecentRecords::class)->remember($this->workspace->getKey(), 'company', (string) $foreign->getKey());
    $deleted->delete();

    expect(phoneRowLabels($this->get(Search::getUrl())->getContent()))->toBe([]);
});

it('finds records of the open workspace and offers the search to the assistant', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Halden Solar']);
    Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create(['name' => 'Halden Foreign']);

    livewire(Search::class)
        ->set('search', 'Halden')
        ->assertSee('Halden Solar')
        ->assertDontSee('Halden Foreign')
        ->assertSee(__('filament/panel.phone.ask', ['name' => config('chat.assistant_name'), 'query' => 'Halden']));
});

it('tells two people with one name apart by their company, and names a found task', function (): void {
    foreach (['Halden Solar', 'Kovra Systems'] as $company) {
        People::factory()->recycle([$this->user, $this->workspace])
            ->for(Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => $company]))
            ->create(['name' => 'Maya Patel']);
    }
    Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Call Maya Patel']);

    livewire(Search::class)
        ->set('search', 'Maya')
        ->assertSee(['Halden Solar', 'Kovra Systems', 'Call Maya Patel']);
});

it('finds a person by email on the search page', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Maya Patel']);
    $person->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode((string) $this->workspace->getKey(), 'people', 'emails'), ['maya@halden.test']);

    expect(phoneRowLabels(livewire(Search::class)->set('search', 'maya@halden')->html()))->toHaveCount(2)->toContain('Maya Patel');
});

it('keeps a section for notes when many companies match', function (): void {
    Company::factory()->count(12)->recycle([$this->user, $this->workspace])->create(['name' => 'Halden Solar']);
    Note::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Visit to Halden']);

    $labels = array_count_values(phoneRowLabels(livewire(Search::class)->set('search', 'Halden')->html()));

    expect($labels['Halden Solar'])->toBe(10)->and($labels['Visit to Halden'])->toBe(1);
});

it('lists the settings a role can open', function (WorkspaceRole $role, bool $managesWorkspace): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member->refresh());

    $labels = phoneRowLabels($this->get(AllSettings::getUrl())->assertOk()->getContent());

    expect($labels)->toContain('Profile')
        ->and(in_array('Members', $labels, true))->toBe($managesWorkspace);
})->with([
    'admin' => [WorkspaceRole::Admin, true],
    'viewer' => [WorkspaceRole::Viewer, false],
]);
