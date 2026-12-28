<?php

declare(strict_types=1);

use App\Data\QuickActionData;
use App\Enums\CustomAttributeType;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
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
use Laravel\Pennant\Feature;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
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

it('shows the photo of the owner and a copy button on an address', function (): void {
    $this->user->forceFill(['profile_photo_path' => 'profile-photos/priya.jpg'])->save();
    $company = Company::factory()->for($this->workspace)->create(['account_owner_id' => $this->user->getKey()]);
    $company->update(['custom_attributes' => ['domains' => ['halden.test']]]);

    expect(($this->menu)()->preview('company', $company->getKey()))
        ->toContain('src="'.e($this->user->refresh()->getFilamentAvatarUrl()).'"', 'aria-label="Copy halden.test to clipboard"');
});

it('names the records an attribute links to', function (): void {
    $field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendor');
    $vendor = Company::factory()->for($this->workspace)->create(['name' => 'Kovra Systems']);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Maya Patel']);
    $person->update(['custom_attributes' => [$field->code => [$vendor->getKey()]]]);

    expect(strip_tags((string) ($this->menu)()->preview('people', $person->getKey())))->toContain('Kovra Systems')->not->toContain($vendor->getKey());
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

it('gives the text of a note the full width, without a label', function (): void {
    $note = Note::factory()->for($this->workspace)->create(['title' => 'Visit']);
    $note->update(['custom_attributes' => ['body' => '<p>They want a pilot</p>']]);

    expect(($this->menu)()->preview('note', $note->getKey()))
        ->toContain('They want a pilot')
        ->not->toContain('fi-in-entry-has-inline-label')
        ->not->toContain('fi-sc-icon');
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

/** @return list<QuickActionData> */
function commandsOn(string $path): array
{
    return livewireOn($path)->instance()->commands();
}

function livewireOn(string $path): Testable
{
    return Livewire::test(CommandMenu::class, ['pageUrl' => url('/app/'.test()->workspace->slug.$path)]);
}

it('lists every command to an owner', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id]));

    $commands = commandsOn('');

    expect(array_column($commands, 'id'))->toBe([
        'meetings',
        'favorite-view', 'send-email', 'ask-view', 'create-view', 'add-column',
        'create-task', 'create-note', 'create-company', 'create-people', 'create-opportunity',
        'go-home', 'go-companies', 'go-people', 'go-opportunities', 'go-tasks', 'go-notes', 'go-emails', 'settings',
        'search', 'ask', 'compose', 'invite',
        'help-center',
    ])->and(collect($commands)->every(fn (QuickActionData $command): bool => $command->label !== '' && $command->icon !== '' && ! str_contains($command->label.$command->group, 'command-menu')))->toBeTrue();
});

it('hides commands a viewer may not use', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer->refresh());
    $company = Company::factory()->for($this->workspace)->create();

    $ids = collect(commandsOn("/companies/{$company->getKey()}"))->reject(fn (QuickActionData $command): bool => $command->scope !== null)->pluck('id')->all();

    expect(collect($ids)->filter(fn (string $id): bool => str_starts_with($id, 'create-') || $id === 'invite')->all())->toBe([])
        ->and($ids)->toContain('copy-link', 'favorite', 'go-companies', 'search');
});

it('hides email commands while the email feature is off', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id]));
    Feature::define(EmailIntegration::class, false);

    expect(array_column(commandsOn(''), 'id'))->not->toContain('compose')->not->toContain('meetings')->not->toContain('go-emails');
});

it('sends a member without a mailbox to connect one', function (): void {
    $commands = collect(commandsOn(''))->keyBy('id');

    expect($commands['compose']->run)->toBe(['do' => 'visit', 'url' => EmailAccountsPage::getUrl(), 'newTab' => false])
        ->and($commands->has('meetings'))->toBeFalse();
});

it('puts the open record first on its page', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Halden Solar']);

    $commands = commandsOn("/companies/{$company->getKey()}");
    $ofRecord = array_values(array_filter($commands, fn (QuickActionData $command): bool => $command->group === 'Halden Solar'));

    expect(array_column($ofRecord, 'id'))->toBe(['create-task', 'create-note', 'compose', 'copy-link', 'favorite'])
        ->and($commands[0]->id)->toBe('create-task')
        ->and(array_column($commands, 'id'))->toBe(array_values(array_unique(array_column($commands, 'id'))))
        ->and($ofRecord[3]->run)->toBe(['do' => 'copyLink', 'url' => url("/app/{$this->workspace->slug}/companies/{$company->getKey()}")]);
});

it('has no record group on a list page', function (): void {
    Company::factory()->for($this->workspace)->create();

    expect(array_column(commandsOn('/companies'), 'id'))->not->toContain('favorite')
        ->and(array_column(commandsOn('/companies/import'), 'id'))->not->toContain('favorite');
});

it('lists the support entries the user menu shows', function (): void {
    config(['relaticle.features.support_menu' => true, 'support.forms.bug' => 'https://form.maxforms.com/relbug']);

    $commands = collect(commandsOn(''))->keyBy('id');

    expect($commands['support-bug']->label)->toBe('Report a bug')
        ->and($commands['support-bug']->run)->toMatchArray(['do' => 'visit', 'newTab' => true])
        ->and($commands['support-bug']->run['url'])->toStartWith('https://form.maxforms.com/relbug')
        ->and($commands->has('support-contact'))->toBeFalse();
});

it('adds and removes a favorite, whatever the page last knew', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $menu = livewireOn("/companies/{$company->getKey()}");
    $saved = fn (): int => Favorite::query()->withoutGlobalScopes()->where('record_id', $company->getKey())->count();

    $menu->call('setFavorite', true)->assertDispatched('refresh-favorites');
    $menu->call('setFavorite', true);
    expect($saved())->toBe(1);

    $menu->call('setFavorite', false);
    $menu->call('setFavorite', false);
    expect($saved())->toBe(0);
});
