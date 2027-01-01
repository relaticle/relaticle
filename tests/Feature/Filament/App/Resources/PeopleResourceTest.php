<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\CompanyField;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Filament\Resources\PeopleResource\RelationManagers\EmailsRelationManager;
use App\Filament\Resources\PeopleResource\RelationManagers\MeetingsRelationManager;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Tests\Helpers\RecordFieldFixture;

mutates(PeopleResource::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    Filament::setCurrentPanel(Filament::getPanel('app'));
});

it('can render the index page', function (): void {
    livewire(ListPeople::class)
        ->loadTable()
        ->assertOk();
});

it('describes an empty list in one line', function (): void {
    livewire(ListPeople::class)
        ->loadTable()
        ->assertSee('People you add or import appear here.');
});

it('can render the view page', function (): void {
    $record = People::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewPeople::class, ['record' => $record->getKey()])
        ->assertOk();
});

it('links every email and phone number, in international format, and a link without its scheme', function (string $page): void {
    $record = People::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => [
            'emails' => ['brian@airbnb.com', 'brian.chesky@gmail.com'],
            'phone_number' => ['+14155550100', '+442071838750'],
            'linkedin' => ['https://www.linkedin.com/in/brianchesky', 'airbnb.com/brian'],
        ],
    ]);

    DB::table('custom_attribute_values')
        ->where('entity_id', $record->getKey())
        ->whereIn('custom_attribute_id', DB::table('custom_attributes')->where('code', 'emails')->select('id'))
        ->update(['json_value' => json_encode(['brian@airbnb.com', '', 'brian.chesky@gmail.com'])]);

    $component = $page === ViewPeople::class
        ? livewire($page, ['record' => $record->getKey()])
        : livewire($page)->loadTable();

    $component
        ->assertDontSeeHtml('href="mailto:"')
        ->assertSeeHtml('href="https://airbnb.com/brian"')
        ->assertSeeHtml('href="mailto:brian@airbnb.com"')
        ->assertSeeHtml('href="mailto:brian.chesky@gmail.com"')
        ->assertSeeHtml('href="tel:+442071838750"')
        ->assertSeeHtml('href="tel:+14155550100"')
        ->assertSee('+1 415-555-0100')
        ->assertDontSee('>+14155550100<', escape: false)
        ->assertSeeHtml('href="https://www.linkedin.com/in/brianchesky"')
        ->assertSeeHtml('>linkedin.com/in/brianchesky</a>');
})->with([
    'list' => ListPeople::class,
    'record page' => ViewPeople::class,
]);

it('registers the emails and meetings relation managers on the person view page', function (): void {
    $record = People::factory()->recycle([$this->user, $this->workspace])->create();

    $managers = livewire(ViewPeople::class, ['record' => $record->getKey()])
        ->instance()
        ->getRelationManagers();

    expect($managers)->toContain(EmailsRelationManager::class)
        ->and($managers)->toContain(MeetingsRelationManager::class);
});

// Column metadata is checked against a single mounted table rather than one
// dataset case per column: mounting the page dominates the cost, and Filament's
// assertion messages already name the offending column.
it('exposes the expected table columns', function (): void {
    $table = livewire(ListPeople::class)->loadTable();

    foreach (['name', 'company.name', 'creator.name', 'created_at', 'updated_at', 'deleted_at'] as $column) {
        $table->assertTableColumnExists($column);
    }

    foreach (['name', 'company.name', 'creator.name', 'created_at', 'updated_at', 'deleted_at'] as $column) {
        $table->assertTableColumnVisible($column);
    }

    foreach (['name', 'company.name', 'creator.name'] as $column) {
        $table->assertCanRenderTableColumn($column);
    }

    foreach (['created_at', 'updated_at', 'deleted_at'] as $column) {
        $table->assertCanNotRenderTableColumn($column);
    }
});

it('renders record attribute titles without a query per row', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'task', 'next_task', RelationshipCardinality::ManyToOne, 'Next task');

    $renderQueryCount = function (int $rows): int {
        foreach (range(People::query()->count() + 1, $rows) as $row) {
            $task = Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => "Follow-up {$row}"]);
            People::factory()->recycle([$this->user, $this->workspace])->create([
                'custom_attributes' => ['next_task' => $task->getKey()],
            ]);
        }

        livewire(ListPeople::class)->loadTable();

        DB::flushQueryLog();
        DB::enableQueryLog();

        livewire(ListPeople::class)->loadTable()->assertSee(['Follow-up 1', "Follow-up {$rows}"]);

        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($renderQueryCount(2))->toBe($renderQueryCount(5));
});

it('renders linked company logos without a query per row', function (): void {
    config()->set('services.brandfetch.client_id', 'test-client');
    Model::preventLazyLoading();

    RecordFieldFixture::record($this->workspace, 'people', 'company', 'referred_by', RelationshipCardinality::ManyToOne, 'Referred by');

    $renderQueryCount = function (int $rows): int {
        foreach (range(People::query()->count() + 1, $rows) as $row) {
            $company = Company::factory()->recycle([$this->user, $this->workspace])->create([
                'custom_attributes' => [CompanyField::DOMAINS->value => ["referrer-{$row}.com"]],
            ]);
            People::factory()->recycle([$this->user, $this->workspace])->create([
                'custom_attributes' => ['referred_by' => $company->getKey()],
            ]);
        }

        livewire(ListPeople::class)->loadTable();

        DB::flushQueryLog();
        DB::enableQueryLog();

        livewire(ListPeople::class)->loadTable()->assertSee([
            'https://cdn.brandfetch.io/domain/referrer-1.com/',
            "https://cdn.brandfetch.io/domain/referrer-{$rows}.com/",
        ]);

        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($renderQueryCount(2))->toBe($renderQueryCount(5));
});

it('renders the companies a person links to on their page and in the edit form without a query per company', function (): void {
    config()->set('services.brandfetch.client_id', 'test-client');
    Model::preventLazyLoading();

    $vendors = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany, 'Vendors');
    $person = People::factory()->recycle([$this->user, $this->workspace])->create();

    $renderQueryCount = function (int $companies) use ($person, $vendors): array {
        foreach (range(Company::query()->count() + 1, $companies) as $index) {
            Company::factory()->recycle([$this->user, $this->workspace])->create([
                'custom_attributes' => [CompanyField::DOMAINS->value => ["vendor-{$index}.com"]],
            ]);
        }

        $person->update(['custom_attributes' => [$vendors->code => Company::query()->pluck('id')->all()]]);

        $count = function (Closure $render): int {
            $render();

            DB::flushQueryLog();
            DB::enableQueryLog();
            $render();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        return [
            'page' => $count(fn () => livewire(ViewPeople::class, ['record' => $person->getKey()])
                ->assertSee("https://cdn.brandfetch.io/domain/vendor-{$companies}.com/")),
            'form' => $count(fn () => livewire(ViewPeople::class, ['record' => $person->getKey()])
                ->mountAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'))
                ->assertSee("https://cdn.brandfetch.io/domain/vendor-{$companies}.com/")),
        ];
    };

    expect($renderQueryCount(2))->toBe($renderQueryCount(5));
});

it('can sort `:dataset` column', function (string $column): void {
    $records = People::factory(3)->recycle([$this->user, $this->workspace])->create();

    $sortingKey = data_get($records->first(), $column) instanceof BackedEnum
        ? fn (Model $record) => data_get($record, $column)->value
        : $column;

    livewire(ListPeople::class)
        ->loadTable()
        ->toggleAllTableColumns()
        ->sortTable($column)
        ->assertCanSeeTableRecords($records->sortBy($sortingKey), inOrder: true)
        ->sortTable($column, 'desc')
        ->assertCanSeeTableRecords($records->sortByDesc($sortingKey), inOrder: true);
})->with(['company.name', 'creator.name', 'created_at', 'updated_at', 'deleted_at']);

it('narrows the list with a contains rule on its name', function (): void {
    $records = People::factory(3)->recycle([$this->user, $this->workspace])->create();
    $value = $records->first()->name;

    livewire(ListPeople::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'name', 'condition' => 'contains', 'value' => $value]])
        ->assertCanSeeTableRecords($records->filter(fn (Model $record): bool => $record->name === $value))
        ->assertCanNotSeeTableRecords($records->filter(fn (Model $record): bool => $record->name !== $value));
});

it('narrows the list to the people of a company', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $inside = People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => $company->getKey()]);
    $outside = People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => null]);

    livewire(ListPeople::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'company', 'condition' => 'is_any_of', 'value' => [$company->getKey()]]])
        ->assertCanSeeTableRecords([$inside])
        ->assertCanNotSeeTableRecords([$outside]);
});

it('narrows the list by creator to the records one member holds', function (): void {
    $colleague = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($colleague, ['role' => 'member']);
    $mine = People::factory()->recycle([$this->user, $this->workspace])->create(['creator_id' => $this->user->getKey()]);
    $theirs = People::factory()->recycle([$this->user, $this->workspace])->create(['creator_id' => $colleague->getKey()]);

    livewire(ListPeople::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'creator', 'condition' => 'is_any_of', 'value' => [$colleague->getKey()]]])
        ->assertCanSeeTableRecords([$theirs])
        ->assertCanNotSeeTableRecords([$mine]);
});

it('cannot display trashed records by default', function (): void {
    $records = People::factory()->count(4)->recycle([$this->user, $this->workspace])->create();
    $trashedRecords = People::factory()->trashed()->count(6)->recycle([$this->user, $this->workspace])->create();

    livewire(ListPeople::class)
        ->loadTable()
        ->assertCanSeeTableRecords($records)
        ->assertCanNotSeeTableRecords($trashedRecords)
        ->assertCountTableRecords(4);
});

it('can paginate records', function (): void {
    $records = People::factory(30)->recycle([$this->user, $this->workspace])->create();

    livewire(ListPeople::class)
        ->loadTable()
        ->assertCanSeeTableRecords($records->take(25), inOrder: true)
        ->call('gotoPage', 2)
        ->assertCanSeeTableRecords($records->skip(25), inOrder: true);
});

it('can bulk delete records', function (): void {
    $records = People::factory(5)->recycle([$this->user, $this->workspace])->create();

    livewire(ListPeople::class)
        ->loadTable()
        ->assertCanSeeTableRecords($records)
        ->selectTableRecords($records)
        // NOTE: Using direct action array instead of TestAction::make()->bulk()
        // because TestAction triggers unnecessary form building during bulk actions
        ->callAction([['name' => 'delete', 'context' => ['table' => true, 'bulk' => true]]])
        ->assertNotified()
        ->assertCanNotSeeTableRecords($records);

    $this->assertSoftDeleted($records);
});

it('can create a person', function (): void {
    livewire(ListPeople::class)
        ->loadTable()
        ->callAction('create', data: [
            'name' => 'Jane Doe',
        ])
        ->assertHasNoActionErrors();

    $this->assertDatabaseHas(People::class, [
        'name' => 'Jane Doe',
        'workspace_id' => $this->workspace->id,
    ]);
});

it('can edit a person', function (): void {
    $record = People::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewPeople::class, ['record' => $record->getKey()])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: [
            'name' => 'Updated Person',
        ])
        ->assertHasNoActionErrors();

    expect($record->refresh()->name)->toBe('Updated Person');
});

it('keeps a read-only custom attribute when the person is edited', function (): void {
    $record = People::factory()->recycle([$this->user, $this->workspace])->create();
    $jobTitle = CustomAttribute::query()->where('entity_type', 'people')->where('code', 'job_title')->firstOrFail();
    $record->saveCustomAttributeValue($jobTitle, 'Founder');
    $jobTitle->forceFill(['settings' => [...$jobTitle->settings->toArray(), 'read_only' => true]])->save();

    livewire(ViewPeople::class, ['record' => $record->getKey()])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: [
            'name' => 'Updated Person',
            'custom_attributes' => ['job_title' => 'CEO'],
        ])
        ->assertHasNoActionErrors();

    $record->refresh()->load('customAttributeValues.customAttribute');

    expect($record->name)->toBe('Updated Person')
        ->and($record->getCustomAttributeValue($jobTitle->refresh()))->toBe('Founder');
});

it('offers delete for a person in the bulk bar, not on its row', function (): void {
    $record = People::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ListPeople::class)
        ->loadTable()
        ->assertActionDoesNotExist(TestAction::make('delete')->table($record))
        ->assertActionExists(TestAction::make('delete')->table()->bulk());
});

function personWithEmails(User $user, string $name, array $emails, bool $trashed = false): People
{
    $person = People::factory()->recycle([$user, $user->currentWorkspace])->create(['name' => $name]);
    $emailsField = CustomAttribute::query()->withoutGlobalScopes()
        ->where('tenant_id', $user->currentWorkspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->firstOrFail();

    $person->saveCustomAttributeValue($emailsField, $emails, $user->currentWorkspace);

    if ($trashed) {
        $person->delete();
    }

    return $person;
}

it('restores a deleted person whose email is still free', function (): void {
    $person = personWithEmails($this->user, 'Grace Hopper', ['grace@navy.mil'], trashed: true);

    livewire(ListPeople::class)
        ->loadTable()
        ->filterTable('trashed', false)
        ->selectTableRecords([$person])
        ->callAction([['name' => 'restore', 'context' => ['table' => true, 'bulk' => true]]]);

    expect($person->fresh()->trashed())->toBeFalse();
});

it('refuses to restore a deleted person whose email another person now holds', function (): void {
    $person = personWithEmails($this->user, 'Grace Hopper', ['grace@navy.mil'], trashed: true);
    personWithEmails($this->user, 'Grace Returns', ['grace@navy.mil']);

    livewire(ListPeople::class)
        ->loadTable()
        ->filterTable('trashed', false)
        ->selectTableRecords([$person])
        ->callAction([['name' => 'restore', 'context' => ['table' => true, 'bulk' => true]]])
        ->assertNotified(
            Notification::make()
                ->warning()
                ->title('1 record wasn\'t restored')
                ->body('Grace Hopper: grace@navy.mil in Emails now belongs to Grace Returns.'),
        );

    expect($person->fresh()->trashed())->toBeTrue();
});

it('shows record names as plain text when a restore is refused', function (): void {
    $person = personWithEmails($this->user, '<b>Grace Hopper</b>', ['grace@navy.mil'], trashed: true);
    personWithEmails($this->user, '<i>Grace Returns</i>', ['grace@navy.mil']);

    livewire(ListPeople::class)
        ->loadTable()
        ->filterTable('trashed', false)
        ->selectTableRecords([$person])
        ->callAction([['name' => 'restore', 'context' => ['table' => true, 'bulk' => true]]])
        ->assertNotified(
            Notification::make()
                ->warning()
                ->title('1 record wasn\'t restored')
                ->body('&lt;b&gt;Grace Hopper&lt;/b&gt;: grace@navy.mil in Emails now belongs to &lt;i&gt;Grace Returns&lt;/i&gt;.'),
        );
});

it('bulk restores the free people and names the ones it skipped', function (): void {
    $free = personWithEmails($this->user, 'Ada Lovelace', ['ada@example.test'], trashed: true);
    $blocked = personWithEmails($this->user, 'Grace Hopper', ['grace@navy.mil'], trashed: true);
    personWithEmails($this->user, 'Grace Returns', ['grace@navy.mil']);

    livewire(ListPeople::class)
        ->loadTable()
        ->filterTable('trashed', false)
        ->selectTableRecords([$free, $blocked])
        ->callAction([['name' => 'restore', 'context' => ['table' => true, 'bulk' => true]]])
        ->assertNotified(
            Notification::make()
                ->warning()
                ->title('1 record wasn\'t restored')
                ->body('Grace Hopper: grace@navy.mil in Emails now belongs to Grace Returns.'),
        );

    expect($free->fresh()->trashed())->toBeFalse()
        ->and($blocked->fresh()->trashed())->toBeTrue();
});

it('validates name is required on create', function (): void {
    livewire(ListPeople::class)
        ->loadTable()
        ->callAction('create', data: [
            'name' => null,
        ])
        ->assertHasActionErrors(['name' => 'required']);
});

it('has `:dataset` filter', function (string $filter): void {
    livewire(ListPeople::class)
        ->loadTable()
        ->assertTableFilterExists($filter);
})->with(['conditions', 'trashed']);

it('sets creator_id and workspace_id via observer when creating a person', function (): void {
    livewire(ListPeople::class)
        ->loadTable()
        ->callAction('create', data: [
            'name' => 'Observer Test Person',
        ])
        ->assertHasNoActionErrors();

    $person = People::query()->where('name', 'Observer Test Person')->first();

    expect($person->creator_id)->toBe($this->user->id)
        ->and($person->workspace_id)->toBe($this->workspace->id);
});

it('authorizes workspace member to view and update own workspace person', function (): void {
    $record = People::factory()->recycle([$this->user, $this->workspace])->create();

    expect($this->user->can('view', $record))->toBeTrue()
        ->and($this->user->can('update', $record))->toBeTrue()
        ->and($this->user->can('delete', $record))->toBeTrue();
});

it('denies non-workspace-member from viewing another workspace person', function (): void {
    $otherUser = User::factory()->withWorkspace()->create();
    $otherWorkspace = $otherUser->currentWorkspace;

    $this->actingAs($otherUser);
    $record = People::factory()->for($otherWorkspace)->create();
    $this->actingAs($this->user);

    expect($this->user->can('view', $record))->toBeFalse()
        ->and($this->user->can('update', $record))->toBeFalse()
        ->and($this->user->can('delete', $record))->toBeFalse();
});
