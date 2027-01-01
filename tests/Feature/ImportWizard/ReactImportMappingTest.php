<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\ImportWizard\Actions\SaveColumnMappings;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\ImportField;
use Relaticle\ImportWizard\Data\ImportFieldCollection;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Http\Controllers\ImportMappingController;
use Relaticle\ImportWizard\Http\Requests\ImportMappingRequest;
use Relaticle\ImportWizard\Http\ViewModels\ImportMappingViewModel;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\ColumnMapper;
use Tests\Helpers\ImportExecutionFixture;
use Tests\Helpers\RecordFieldFixture;

mutates(
    ImportMappingController::class,
    ImportMappingRequest::class,
    ImportMappingViewModel::class,
    SaveColumnMappings::class,
    ColumnMapper::class,
    ColumnData::class,
    ImportField::class,
    ImportFieldCollection::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->home = "/app/{$this->workspace->slug}";
    $this->import = function (array $headers, array $rows = [], ImportEntityType $type = ImportEntityType::People): Import {
        $rows = $rows === [] ? [array_fill_keys($headers, 'sample')] : $rows;
        $import = Import::factory()->recycle($this->user)->create([
            'workspace_id' => $this->workspace->getKey(),
            'entity_type' => $type,
            'status' => ImportStatus::Mapping,
            'total_rows' => count($rows),
            'headers' => $headers,
        ]);
        $store = ImportStore::create($import->id);
        foreach ($rows as $index => $row) {
            $store->query()->insert(['row_number' => $index + 2, 'raw_data' => json_encode($row)]);
        }
        ImportExecutionFixture::publish($store);

        return $import;
    };
    $this->page = function (Import $import): array {
        $records = match ($import->entity_type) {
            ImportEntityType::Company => 'companies',
            ImportEntityType::People => 'people',
            ImportEntityType::Opportunity => 'opportunities',
            ImportEntityType::Task => 'tasks',
            ImportEntityType::Note => 'notes',
        };
        $this->get("{$this->home}/{$records}/import?import={$import->id}")->assertInertia(function (AssertableInertia $page): void {
            $page->component('Imports/Wizard')->where('step', 'mapping');
            $this->shown = $page->toArray()['props'];
        });

        return $this->shown;
    };
    $this->guessed = fn (array $headers, array $rows = [], ImportEntityType $type = ImportEntityType::People): array => array_column(
        ($this->page)(($this->import)($headers, $rows, $type))['mapping']['mapping'],
        null,
        'source',
    );
});

afterEach(function (): void {
    Import::query()->pluck('id')->each(ImportStore::delete(...));
});

it('words the mapping in the language of the member and calls every target an attribute', function (): void {
    $this->user->forceFill(['locale' => 'de'])->save();

    expect(($this->page)(($this->import)(['Name', 'Phone']))['strings'])
        ->upload->choose->toBe('CSV-Datei auswählen')
        ->mapping->target->toBe('Zuordnen zu')
        ->mapping->samples->toBe('Beispielwerte werden angezeigt')
        ->mapping->select_for->toBe('Spalte :column einem Attribut zuordnen')
        ->mapping->targets->toBe('Verfügbare Attribute')
        ->mapping->search_targets->toBe('Attribute durchsuchen');
});

it('shows a few values of each column of the file', function (): void {
    $mapping = ($this->page)(($this->import)(['Name', 'Email'], [
        ['Name' => 'John', 'Email' => 'john@test.com'],
        ['Name' => 'Jane', 'Email' => 'jane@test.com'],
    ]))['mapping'];

    expect($mapping['columns'])->toBe([
        ['name' => 'Name', 'samples' => ['John', 'Jane']],
        ['name' => 'Email', 'samples' => ['john@test.com', 'jane@test.com']],
    ]);
});

it('maps a Name column to the name and a Company column to the company link', function (): void {
    $guessed = ($this->guessed)(['Name', 'Company', 'Phone'], [['Name' => 'John', 'Company' => 'Acme Inc', 'Phone' => '']]);

    expect($guessed['Name'])->toMatchArray(['target' => 'name', 'entityLink' => null])
        ->and($guessed['Company']['entityLink'])->toBe('company');
});

it('maps a header to the custom link attribute it names before a built-in link that guesses it', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'employer', RelationshipCardinality::ManyToOne, name: 'Employer');

    expect(($this->guessed)(['Name', 'Employer'], [['Name' => 'John', 'Employer' => 'Acme Inc']])['Employer']['entityLink'])->toBe('custom_attributes_employer');
});

it('maps the person column of an opportunity export to the point of contact', function (string $header): void {
    expect(($this->guessed)(['Name', $header], [['Name' => 'Renewal', $header => 'Jane Roe']], ImportEntityType::Opportunity)[$header]['entityLink'])->toBe('contact');
})->with(['Point of Contact', 'Contact Person']);

it('offers the opportunity contact link as point of contact', function (): void {
    $targets = ($this->page)(($this->import)(['Name', 'Person'], [['Name' => 'Renewal', 'Person' => 'Jane Roe']], ImportEntityType::Opportunity))['mapping']['targets'];

    expect(array_column($targets, 'label', 'key')['contact'])->toBe('Point of Contact');
});

it('maps a column of urls of a company import by what the urls hold', function (array $rows, array $expected): void {
    $guessed = ($this->guessed)(array_keys($rows[0]), $rows, ImportEntityType::Company);

    expect(array_map(fn (string $source): ?string => $guessed[$source]['target'] ?? null, array_keys($expected)))->toBe(array_values($expected));
})->with([
    'one homepage column' => [[['Name' => 'Acme', 'Site' => 'https://acme.com'], ['Name' => 'Globex', 'Site' => 'https://globex.com']], ['Site' => 'custom_attributes_domains']],
    'a homepage and a profile column' => [[['Name' => 'Acme', 'Site' => 'https://acme.com', 'Profile' => 'https://linkedin.com/company/acme'], ['Name' => 'Globex', 'Site' => 'https://globex.com', 'Profile' => 'https://linkedin.com/company/globex']], ['Site' => 'custom_attributes_domains', 'Profile' => 'custom_attributes_linkedin']],
    'values with a path' => [[['Name' => 'Acme', 'Profile' => 'https://www.linkedin.com/company/acme'], ['Name' => 'Globex', 'Profile' => 'https://www.linkedin.com/company/globex']], ['Profile' => 'custom_attributes_linkedin']],
    'a profile column before a homepage column' => [[['Name' => 'Acme', 'Profile' => 'https://linkedin.com/company/acme', 'Site' => 'https://www.acme.com/'], ['Name' => 'Globex', 'Profile' => 'https://linkedin.com/company/globex', 'Site' => 'https://globex.com']], ['Profile' => 'custom_attributes_linkedin', 'Site' => 'custom_attributes_domains']],
    'a homepage column with a few deep links' => [[['Name' => 'Acme', 'Site' => 'https://acme.com'], ['Name' => 'Globex', 'Site' => 'https://globex.com/about'], ['Name' => 'Initech', 'Site' => 'https://initech.com']], ['Site' => 'custom_attributes_domains']],
    'a second profile column stays unmapped' => [[['Name' => 'Acme', 'Profile' => 'https://linkedin.com/company/acme', 'Feed' => 'https://twitter.com/acme'], ['Name' => 'Globex', 'Profile' => 'https://linkedin.com/company/globex', 'Feed' => 'https://twitter.com/globex']], ['Profile' => 'custom_attributes_linkedin', 'Feed' => null]],
    'a path that also appears in the host' => [[['Name' => 'Acme', 'Page' => 'https://about.acme.com/about'], ['Name' => 'Globex', 'Page' => 'https://globex.com/globex']], ['Page' => 'custom_attributes_linkedin']],
    'a query string and no path' => [[['Name' => 'Acme', 'Page' => 'https://maps.example.com/?cid=123'], ['Name' => 'Globex', 'Page' => 'https://example.org/?p=42']], ['Page' => 'custom_attributes_linkedin']],
]);

it('maps a column of linkedin urls of a people import to the linkedin attribute', function (): void {
    expect(($this->guessed)(['Name', 'Profile'], [['Name' => 'Ada', 'Profile' => 'https://linkedin.com/in/ada'], ['Name' => 'Grace', 'Profile' => 'https://linkedin.com/in/grace']])['Profile']['target'])
        ->toBe('custom_attributes_linkedin');
});

it('suggests the url attribute of a company by its oldest id, and domains ahead of one a member created and ordered', function (string $id, int $sortOrder, string $expected): void {
    $seeded = DB::table('custom_attributes')->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'company')->where('code', 'linkedin')->first();
    DB::table('custom_attributes')->insert([...(array) $seeded, 'id' => $id, 'code' => 'press_page', 'name' => 'Press page', 'sort_order' => $sortOrder, 'system_defined' => false]);

    expect(($this->guessed)(['Name', 'Site'], [['Name' => 'Acme', 'Site' => 'https://acme.com'], ['Name' => 'Globex', 'Site' => 'https://globex.com']], ImportEntityType::Company)['Site']['target'])
        ->toBe($expected);
})->with([
    'the oldest id' => fn (): array => ['00000000000000000000000000', 0, 'custom_attributes_press_page'],
    'ordered by a member' => fn (): array => [strtolower((string) Str::ulid()), 1, 'custom_attributes_domains'],
]);

it('maps a column of values that are not urls by their type', function (string $header, array $values, string $target): void {
    expect(($this->guessed)(['Name', $header], [['Name' => 'Ana', $header => $values[0]], ['Name' => 'Bob', $header => $values[1]]])[$header]['target'])->toBe($target);
})->with([
    'emails' => ['Reach', ['ana@acme.com', 'bob@globex.com'], 'custom_attributes_emails'],
    'phones' => ['Dial', ['+14155550100', '+14155550101'], 'custom_attributes_phone_number'],
]);

it('maps a link column to the attribute its header names', function (ImportEntityType $type, string $header, string $link, string $matcher, string $sample): void {
    expect(($this->guessed)(['Name', $header], [['Name' => 'Harbor Lane', $header => $sample]], $type)[$header])->toMatchArray(['entityLink' => $link, 'target' => $matcher]);
})->with([
    'company account owner email (blank cells)' => [ImportEntityType::Company, 'Account Owner Email', 'account_owner', 'email', ''],
    'company owner_email' => [ImportEntityType::Company, 'owner_email', 'account_owner', 'email', 'maya@example.com'],
    'company owner_id' => [ImportEntityType::Company, 'owner_id', 'account_owner', 'id', '01j9example'],
    'task assignee email' => [ImportEntityType::Task, 'Assignee Email', 'assignees', 'email', ''],
    'people company domain' => [ImportEntityType::People, 'Company Domain', 'company', 'custom_attributes_domains', ''],
    'opportunity contact email' => [ImportEntityType::Opportunity, 'Contact Email', 'contact', 'custom_attributes_emails', ''],
]);

it('reads the attribute of a link column from its values when the header gives no hint', function (ImportEntityType $type, string $header, string $sample, string $link, string $matcher): void {
    expect(($this->guessed)(['Name', $header], [['Name' => 'Maya Chen', $header => $sample]], $type)[$header])->toMatchArray(['entityLink' => $link, 'target' => $matcher]);
})->with([
    'company link holding domains' => [ImportEntityType::People, 'Company', 'harborlane.com', 'company', 'custom_attributes_domains'],
    'point of contact holding emails' => [ImportEntityType::Opportunity, 'Point of Contact', 'maya@harborlane.com', 'contact', 'custom_attributes_emails'],
    'task people holding emails' => [ImportEntityType::Task, 'People', 'maya@harborlane.com', 'people', 'custom_attributes_emails'],
    'account owner holding emails' => [ImportEntityType::Company, 'Account Owner', 'maya@relaticle.com', 'account_owner', 'email'],
    'company link holding plain names stays on id' => [ImportEntityType::People, 'Company', 'Harbor Lane Logistics', 'company', 'id'],
]);

it('maps a date and time header that carries a timezone', function (string $header): void {
    expect(($this->guessed)(['Title', $header], [['Title' => 'Follow up', $header => '2026-08-19 08:30:00']], ImportEntityType::Task)[$header]['target'])->toBe('custom_attributes_due_date');
})->with(['Due Date (Asia/Yerevan)', 'Due Date AsiaYerevan', 'Due Date (UTC)', 'Due Date UTC']);

it('does not read another suffix of a header as a timezone', function (string $header): void {
    expect(($this->guessed)(['Name', $header], [['Name' => 'Renewal', $header => '12000']], ImportEntityType::Opportunity))->not->toHaveKey($header);
})->with(['Amount (USD)', 'Amount USD']);

it('keeps the mapping a member saves and goes on to the review', function (): void {
    $import = ($this->import)(['Full Name', 'Notes']);

    $this->put("{$this->home}/frame/imports/{$import->id}/mapping", ['columns' => [['source' => 'Full Name', 'target' => 'name']]])->assertRedirect();

    expect($import->refresh()->status)->toBe(ImportStatus::Reviewing)
        ->and($import->columnMappings()->map(fn (ColumnData $column): array => [$column->source, $column->target, $column->entityLink])->all())->toBe([['Full Name', 'name', null]]);
});

it('saves a column that finds a linked record by one of its attributes', function (): void {
    $import = ($this->import)(['Name', 'Org']);

    $this->put("{$this->home}/frame/imports/{$import->id}/mapping", ['columns' => [['source' => 'Name', 'target' => 'name'], ['source' => 'Org', 'target' => 'name', 'entityLink' => 'company']]])->assertRedirect();

    expect($import->refresh())->status->toBe(ImportStatus::Reviewing)
        ->and($import->getColumnMapping('Org'))->entityLink->toBe('company')->target->toBe('name');
});

it('refuses two columns that fill the same attribute', function (): void {
    $import = ($this->import)(['Col A', 'Col B']);

    $this->putJson("{$this->home}/frame/imports/{$import->id}/mapping", ['columns' => [['source' => 'Col A', 'target' => 'name'], ['source' => 'Col B', 'target' => 'name']]])->assertUnprocessable();

    expect($import->refresh())->status->toBe(ImportStatus::Mapping)->column_mappings->toBe([]);
});

describe('on a remote store disk', function (): void {
    beforeEach(function (): void {
        useRemoteImportStore();
    });

    it('shows the values of the columns from the remote store', function (): void {
        $mapping = ($this->page)(($this->import)(['Name', 'Email'], [['Name' => 'John', 'Email' => 'john@test.com'], ['Name' => 'Jane', 'Email' => 'jane@test.com']]))['mapping'];

        expect($mapping['columns'][0])->toBe(['name' => 'Name', 'samples' => ['John', 'Jane']]);
    });

    it('keeps a second reader of the same copy working after the first closes', function (): void {
        $import = ($this->import)(['Name', 'Email'], [['Name' => 'John', 'Email' => 'john@test.com']]);
        $first = ImportStore::forRead($import->id);
        $second = ImportStore::forRead($import->id);

        $first->close();

        expect($second->query()->count())->toBe(1);
    });
});
