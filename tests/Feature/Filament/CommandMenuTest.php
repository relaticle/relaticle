<?php

declare(strict_types=1);

use App\Enums\CustomAttributeType;
use App\Livewire\App\CommandMenu;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Favorite;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\RecentRecords;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(CommandMenu::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->user = User::factory()->withPersonalWorkspace()->create(['name' => 'Priya Raman', 'timezone' => 'America/New_York']);
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->menu = fn (): CommandMenu => livewire(CommandMenu::class)->instance();
});

it('lists recently opened records first, then recently changed ones', function (): void {
    $kovra = Company::factory()->for($this->workspace)->create(['name' => 'Kovra Systems', 'updated_at' => now()->subYear()]);
    Company::factory()->for($this->workspace)->create(['name' => 'Halden Solar', 'updated_at' => now()]);
    resolve(RecentRecords::class)->remember($this->workspace->getKey(), 'company', (string) $kovra->getKey());

    expect(array_column(($this->menu)()->records(''), 'name'))->toBe(['Kovra Systems', 'Halden Solar']);
});

it('describes a row', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Halden Solar']);
    $company->update(['custom_attributes' => ['domains' => ['halden.test']]]);
    Favorite::factory()->for($this->workspace)->for($this->user)->create(['record_type' => 'company', 'record_id' => $company->getKey()]);

    expect(($this->menu)()->records('Halden'))->toHaveCount(1)
        ->and(($this->menu)()->records('Halden')[0])->toMatchArray([
            'key' => "company:{$company->getKey()}",
            'kind' => 'record',
            'type' => 'company',
            'id' => $company->getKey(),
            'name' => 'Halden Solar',
            'hint' => 'halden.test',
            'label' => 'Company',
            'favorite' => true,
            'url' => url("/app/{$this->workspace->slug}/companies/{$company->getKey()}"),
            'linkable' => true,
            'copy' => 'halden.test',
        ]);
});

it('shows a person by email, or by company without one', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Halden Solar']);
    People::factory()->for($this->workspace)->for($company)->create(['name' => 'Maya Patel'])
        ->update(['custom_attributes' => ['emails' => ['maya@halden.test']]]);
    People::factory()->for($this->workspace)->for($company)->create(['name' => 'Maya Stone']);

    $rows = array_column(($this->menu)()->records('Maya'), null, 'name');

    expect($rows['Maya Patel'])->toMatchArray(['hint' => 'maya@halden.test', 'copy' => 'maya@halden.test'])
        ->and($rows['Maya Stone'])->toMatchArray(['hint' => 'Halden Solar', 'copy' => null]);
});

it('offers only companies, people and opportunities to link', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Halden Solar']);
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Call Halden']);
    Note::factory()->for($this->workspace)->create(['title' => 'Halden visit']);
    resolve(RecentRecords::class)->remember($this->workspace->getKey(), 'task', (string) $task->getKey());

    expect(array_column(($this->menu)()->records('', true), 'type'))->toBe(['company'])
        ->and(array_column(($this->menu)()->records('Halden', true), 'type'))->toBe(['company'])
        ->and(array_column(($this->menu)()->records('Halden'), 'type'))->toContain('task', 'note');
});

it('loads twenty rows without a query per row', function (): void {
    $queriesFor = function (int $people): int {
        foreach (range(1, $people) as $number) {
            People::factory()->for($this->workspace)->for(Company::factory()->for($this->workspace))->create(['name' => "Maya {$number}"])
                ->update(['custom_attributes' => ['emails' => ["maya{$number}@halden.test"]]]);
        }
        $menu = ($this->menu)();
        $menu->records('Maya');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $menu->records('Maya');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $few = $queriesFor(2);

    expect($queriesFor(18))->toBe($few);
});

it('shows the filled attributes and the owner of a record', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Halden Solar', 'account_owner_id' => $this->user->getKey()]);
    $company->update(['custom_attributes' => ['domains' => ['halden.test']]]);

    expect(($this->menu)()->preview('company', $company->getKey()))
        ->toContain('Halden Solar', 'Priya Raman', 'halden.test', 'href="https://halden.test"')
        ->not->toContain('LinkedIn');
});

it('names the records an attribute links to', function (): void {
    $field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendor');
    $vendor = Company::factory()->for($this->workspace)->create(['name' => 'Kovra Systems']);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Maya Patel']);
    $person->update(['custom_attributes' => [$field->code => [$vendor->getKey()]]]);

    expect(($this->menu)()->preview('people', $person->getKey()))->toContain('Kovra Systems')->not->toContain($vendor->getKey());
});

it('leaves encrypted attributes out of the side panel', function (): void {
    $attribute = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'company', 'code' => 'bank_account', 'name' => 'Bank account',
        'type' => CustomAttributeType::TEXT->value, 'sort_order' => 1, 'active' => true, 'settings' => ['encrypted' => true],
    ]);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Halden Solar']);
    $company->saveCustomAttributeValue($attribute, 'DE89370400440532013000');

    expect(($this->menu)()->preview('company', $company->getKey()))->toContain('Halden Solar')->not->toContain('Bank account');
});

it('shows markup in names and values as text', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => '<b>Halden</b>']);
    $note = Note::factory()->for($this->workspace)->create(['title' => 'Visit']);
    $note->update(['custom_attributes' => ['body' => '<p>They want &lt;script&gt;alert(1)&lt;/script&gt;</p>']]);

    expect(($this->menu)()->records('Halden')[0]['html'])->toContain('&lt;b&gt;Halden')
        ->and(($this->menu)()->preview('company', $company->getKey()))->toContain('&lt;b&gt;Halden')->not->toContain('<b>Halden')
        ->and(($this->menu)()->preview('note', $note->getKey()))->toContain('They want')->not->toContain('<script>');
});

it('links a web address and never a script', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Halden Solar']);
    $company->update(['custom_attributes' => ['linkedin' => ['javascript:alert(1)']]]);

    expect(($this->menu)()->preview('company', $company->getKey()))->toContain('javascript:alert(1)')->not->toContain('href="javascript');
});

it('has no side panel for a deleted or foreign record', function (): void {
    $deleted = Company::factory()->for($this->workspace)->create();
    $deleted->delete();
    $foreign = Company::factory()->for(Workspace::factory()->create())->create();

    expect(($this->menu)()->preview('company', $deleted->getKey()))->toBeNull()
        ->and(($this->menu)()->preview('company', $foreign->getKey()))->toBeNull()
        ->and(($this->menu)()->preview('workspace', $this->workspace->getKey()))->toBeNull();
});
