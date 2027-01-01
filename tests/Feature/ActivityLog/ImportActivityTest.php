<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLog\ActivityValue;
use App\Support\ActivityLog\MergedActivityRenderer;
use App\Web\Workspaces\Presenters\ActivityRow;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Tests\Helpers\ImportExecutionFixture;

mutates(ExecuteImportJob::class, ActivityRow::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

/** @return list<array<string, mixed>> */
function workspaceActivityRows(Workspace $workspace): array
{
    return test()->get(route('app.workspace.activity', $workspace))->assertOk()->inertiaProps('list.data');
}

afterEach(function (): void {
    if (property_exists($this, 'import') && $this->import !== null) {
        ImportStore::delete($this->import->id);
        $this->import->delete();
    }
});

it('logs a custom attribute an import update changed, with its old and new value', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'lead_source', 'text');
    $person = People::factory()->create(['name' => 'John', 'workspace_id' => $this->workspace->getKey()]);

    CustomAttributeValue::query()->forceCreate([
        'custom_attribute_id' => $cf->getKey(),
        'entity_type' => 'people',
        'entity_id' => $person->getKey(),
        'tenant_id' => $this->workspace->getKey(),
        'text_value' => 'old value',
    ]);

    Activity::query()->withoutGlobalScopes()->delete();

    ImportExecutionFixture::readyStore($this, ['ID', 'Source'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->getKey(), 'Source' => 'new value'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->getKey(),
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Source', target: "custom_attributes_{$cf->code}"),
    ]);

    $this->actingAs(User::factory()->create());

    ImportExecutionFixture::run($this);

    $activity = Activity::query()->withoutGlobalScopes()->where('event', 'custom_attribute_changes')->firstOrFail();
    $change = $activity->properties['custom_attribute_changes'][0];

    expect($change['code'])->toBe('lead_source')
        ->and($change['old']['label'])->toBe('old value')
        ->and($change['new']['label'])->toBe('new value')
        ->and($activity->subject_id)->toBe($person->getKey())
        ->and($activity->causer_id)->toBe($this->user->getKey())
        ->and($activity->workspace_id)->toBe($this->workspace->getKey());
});

it('logs an import update that sets a toggle with no prior value to false', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'opted_out', 'toggle');
    $person = People::factory()->create(['name' => 'John', 'workspace_id' => $this->workspace->getKey()]);

    Activity::query()->withoutGlobalScopes()->delete();

    ImportExecutionFixture::readyStore($this, ['ID', 'OptedOut'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->getKey(), 'OptedOut' => '0'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->getKey(),
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'OptedOut', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $change = Activity::query()->withoutGlobalScopes()->where('event', 'custom_attribute_changes')->sole()->properties['custom_attribute_changes'][0];

    expect($change['code'])->toBe('opted_out')
        ->and($change['old']['label'])->toBe(ActivityValue::EMPTY)
        ->and($change['new']['label'])->toBe('No');
});

it('does not log an import update that leaves a custom attribute as it was', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'lead_source', 'text');
    $person = People::factory()->create(['name' => 'John', 'workspace_id' => $this->workspace->getKey()]);

    CustomAttributeValue::query()->forceCreate([
        'custom_attribute_id' => $cf->getKey(),
        'entity_type' => 'people',
        'entity_id' => $person->getKey(),
        'tenant_id' => $this->workspace->getKey(),
        'text_value' => 'same value',
    ]);

    Activity::query()->withoutGlobalScopes()->delete();

    ImportExecutionFixture::readyStore($this, ['ID', 'Source'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->getKey(), 'Source' => 'same value'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->getKey(),
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Source', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    expect(Activity::query()->where('event', 'custom_attribute_changes')->count())->toBe(0);
});

it('does not log custom attribute values on import creates', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'lead_source', 'text');
    Activity::query()->withoutGlobalScopes()->delete();

    ImportExecutionFixture::readyStore($this, ['Name', 'Source'], [
        ImportExecutionFixture::row(2, ['Name' => 'Jane', 'Source' => 'referral'], [
            'match_action' => RowMatchAction::Create->value,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Source', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    expect(Activity::query()->where('event', 'custom_attribute_changes')->count())->toBe(0)
        ->and(Activity::query()->where('event', 'created')->count())->toBe(1);
});

it('logs an import update on a record that already holds several custom attribute values', function (): void {
    $source = ImportExecutionFixture::customAttribute($this, 'lead_source', 'text');
    $region = ImportExecutionFixture::customAttribute($this, 'region', 'text');
    $person = People::factory()->create(['name' => 'John', 'workspace_id' => $this->workspace->getKey()]);

    foreach ([[$source, 'old source'], [$region, 'EMEA']] as [$field, $text]) {
        CustomAttributeValue::query()->forceCreate([
            'custom_attribute_id' => $field->getKey(),
            'entity_type' => 'people',
            'entity_id' => $person->getKey(),
            'tenant_id' => $this->workspace->getKey(),
            'text_value' => $text,
        ]);
    }

    Activity::query()->withoutGlobalScopes()->delete();

    ImportExecutionFixture::readyStore($this, ['ID', 'Source'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->getKey(), 'Source' => 'new source'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->getKey(),
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Source', target: "custom_attributes_{$source->code}"),
    ]);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh()->failed_rows)->toBe(0)
        ->and($this->import->fresh()->updated_rows)->toBe(1)
        ->and(Activity::query()->where('event', 'custom_attribute_changes')->count())->toBe(1);
});

it('logs nothing extra when a later row of the same import lands on a record it just created', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'lead_source', 'text');
    Activity::query()->withoutGlobalScopes()->delete();

    ImportExecutionFixture::readyStore($this, ['Name', 'Email', 'Source'], [
        ImportExecutionFixture::row(2, ['Name' => 'Jane', 'Email' => 'jane@acme.test', 'Source' => 'referral'], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(3, ['Name' => 'Jane', 'Email' => 'jane@acme.test', 'Source' => 'referral'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
        ColumnData::toField(source: 'Source', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    expect(Activity::query()->where('event', 'custom_attribute_changes')->count())->toBe(0);
});

function runThreePersonImport(object $context): void
{
    Activity::query()->withoutGlobalScopes()->delete();

    ImportExecutionFixture::readyStore($context, ['Name'], [
        ImportExecutionFixture::row(2, ['Name' => 'Ada'], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(3, ['Name' => 'Grace'], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(4, ['Name' => 'Linus'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    ImportExecutionFixture::run($context);
}

it('stamps every record row of one import with the import and its file', function (): void {
    runThreePersonImport($this);

    $rows = Activity::query()->withoutGlobalScopes()->where('event', 'created')->get();

    expect($rows)->toHaveCount(3)
        ->and($rows->pluck('properties.import_id')->unique()->all())->toBe([$this->import->id])
        ->and($rows->pluck('properties.import_file')->unique()->all())->toBe(['test.csv']);
});

it('writes one summary row for the import, caused by the importer', function (): void {
    runThreePersonImport($this);

    $summary = Activity::query()->withoutGlobalScopes()->where('event', 'imported')->sole();

    expect($summary->subject_type)->toBe('import')
        ->and($summary->subject_id)->toBe($this->import->id)
        ->and($summary->causer_id)->toBe($this->user->getKey())
        ->and($summary->workspace_id)->toBe($this->workspace->getKey())
        ->and($summary->properties['created'])->toBe(3)
        ->and($summary->properties->has('import_id'))->toBeFalse();
});

it('keeps one summary row when a retried import runs again', function (): void {
    runThreePersonImport($this);

    ImportExecutionFixture::run($this);

    expect(Activity::query()->withoutGlobalScopes()->where('subject_type', 'import')->count())->toBe(1);
});

it('stamps every row an import writes, its summary included, as an import', function (): void {
    runThreePersonImport($this);

    $sources = Activity::query()->withoutGlobalScopes()->get()->pluck('properties.source')->unique()->values()->all();

    expect($sources)->toBe(['import']);
});

it('records an import that exhausts its attempts as one failed entry', function (): void {
    ImportExecutionFixture::readyStore($this, ['Name'], [
        ImportExecutionFixture::row(2, ['Name' => 'Ada'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);
    $this->import->update(['created_rows' => 1]);
    Activity::query()->withoutGlobalScopes()->delete();

    $job = new ExecuteImportJob(importId: $this->import->id, workspaceId: (string) $this->workspace->id);
    $job->failed(new RuntimeException('Timed out'));
    $job->failed(new RuntimeException('Timed out'));

    $summary = Activity::query()->withoutGlobalScopes()->where('subject_type', 'import')->sole();

    expect($summary->event)->toBe('import_failed')
        ->and($summary->causer_id)->toBe($this->user->getKey())
        ->and($summary->properties['created'])->toBe(1)
        ->and($summary->properties['source'])->toBe('import');

    $rows = workspaceActivityRows($this->workspace);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['event']['label'])->toBe(__('workspaces.activity.events.import_failed'));
});

it('shows the import as one entry on the workspace activity page', function (): void {
    runThreePersonImport($this);

    $rows = workspaceActivityRows($this->workspace);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['record'])->toContain('test.csv')
        ->and($rows[0]['event']['label'])->toBe(__('workspaces.activity.events.imported'));
});

it('keeps each imported record its own created entry, marked with the import', function (): void {
    runThreePersonImport($this);

    $person = People::query()->where('workspace_id', $this->workspace->getKey())->where('name', 'Ada')->sole();
    $html = (new MergedActivityRenderer)->render($person->timeline()->get()->first())->render();

    expect($html)->toContain(__('workspaces.activity.via_import', ['file' => 'test.csv']))
        ->and($html)->not->toContain(__('workspaces.activity.via_source', ['source' => CreationSource::IMPORT->getLabel()]));
});

it('stops stamping once the import job is over', function (): void {
    runThreePersonImport($this);

    $company = Company::factory()->for($this->workspace)->create(['name' => 'After Import Co']);

    $row = Activity::query()->withoutGlobalScopes()->where('subject_type', 'company')->where('subject_id', $company->getKey())->sole();

    expect($row->properties->has('import_id'))->toBeFalse()
        ->and($row->properties['source'])->toBe('web');
});

it('stops stamping once the import job has thrown', function (): void {
    ImportExecutionFixture::readyStore($this, ['Name'], [
        ImportExecutionFixture::row(2, ['Name' => 'Ada'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    Import::updating(function (Import $import): void {
        throw_if($import->status === ImportStatus::Completed, RuntimeException::class, 'Storage went away');
    });

    expect(fn () => ImportExecutionFixture::run($this))->toThrow(RuntimeException::class, 'Storage went away');

    $company = Company::factory()->for($this->workspace)->create(['name' => 'After Failed Import Co']);

    $row = Activity::query()->withoutGlobalScopes()->where('subject_type', 'company')->where('subject_id', $company->getKey())->sole();

    expect($row->properties->has('import_id'))->toBeFalse()
        ->and($row->properties['source'])->toBe('web');
});

it('never writes the plaintext of an encrypted field value an import updated', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'salary_note', 'text');
    $cf->update(['settings' => new CustomAttributeSettingsData(encrypted: true)]);
    $person = People::factory()->create(['name' => 'John', 'workspace_id' => $this->workspace->getKey()]);
    $person->saveCustomAttributes(['salary_note' => 'old secret']);

    Activity::query()->withoutGlobalScopes()->delete();

    ImportExecutionFixture::readyStore($this, ['ID', 'Note'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->getKey(), 'Note' => 'new secret'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->getKey(),
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Note', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $change = Activity::query()->withoutGlobalScopes()->where('event', 'custom_attribute_changes')->sole()->properties['custom_attribute_changes'][0];

    expect(json_encode($change))->not->toContain('old secret')->not->toContain('new secret')
        ->and($change['new']['label'])->toBe(ActivityValue::REDACTED);
});
