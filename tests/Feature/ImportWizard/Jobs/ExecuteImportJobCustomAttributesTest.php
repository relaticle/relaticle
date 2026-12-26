<?php

declare(strict_types=1);

use App\Events\WorkspaceCreated;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use Filament\Events\TenantSet;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Facades\Event;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\DateFormat;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Enums\NumberFormat;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Tests\Helpers\ImportExecutionFixture;

mutates(ExecuteImportJob::class);

beforeEach(function (): void {
    Event::fake()->except([WorkspaceCreated::class, Authenticated::class, TenantSet::class]);

    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    Filament::setTenant($this->workspace);
});

afterEach(function (): void {
    if (isset($this->import)) {
        ImportStore::delete($this->import->id);
        $this->import->delete();
    }
});

// --- Custom Attribute Import Tests ---

it('imports a text custom attribute value stamped as written by the import', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'website_notes', 'text');

    ImportExecutionFixture::readyStore($this, ['Name', 'Notes'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Notes' => 'Some important text'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Notes', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    expect($person)->not->toBeNull();

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->text_value)->toBe('Some important text')
        ->and($cfv->source)->toBe(WriteSource::Import);
});

it('imports number custom attribute as integer', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'employee_count', 'number');

    ImportExecutionFixture::readyStore($this, ['Name', 'Employees'], [
        ImportExecutionFixture::row(2, ['Name' => 'Acme', 'Employees' => '42'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Employees', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'Acme')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->integer_value)->toBe(42);
});

it('imports currency custom attribute with point decimal format', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'revenue', 'currency');

    ImportExecutionFixture::readyStore($this, ['Name', 'Revenue'], [
        ImportExecutionFixture::row(2, ['Name' => 'Acme', 'Revenue' => '1234.56'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Revenue', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'Acme')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->float_value)->toBe(1234.56);
});

it('imports currency custom attribute with comma decimal format', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'revenue_eu', 'currency');

    ImportExecutionFixture::readyStore($this, ['Name', 'Revenue'], [
        ImportExecutionFixture::row(2, ['Name' => 'Acme', 'Revenue' => '1.234,56'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        (new ColumnData(
            source: 'Revenue',
            target: "custom_attributes_{$cf->code}",
            numberFormat: NumberFormat::COMMA,
        )),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'Acme')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->float_value)->toBe(1234.56);
});

it('imports date custom attribute with ISO format', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'start_date', 'date');

    ImportExecutionFixture::readyStore($this, ['Name', 'Start'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Start' => '2024-05-15'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Start', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->date_value->format('Y-m-d'))->toBe('2024-05-15');
});

it('imports date custom attribute with European format', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'start_date_eu', 'date');

    ImportExecutionFixture::readyStore($this, ['Name', 'Start'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Start' => '15/05/2024'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        (new ColumnData(
            source: 'Start',
            target: "custom_attributes_{$cf->code}",
            dateFormat: DateFormat::EUROPEAN,
        )),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->date_value->format('Y-m-d'))->toBe('2024-05-15');
});

it('imports a date corrected on Review in ISO under a European column', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'start_date_fixed', 'date');

    ImportExecutionFixture::readyStore($this, ['Name', 'Start'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Start' => '31/31/2024'], [
            'match_action' => RowMatchAction::Create->value,
            'corrections' => json_encode(['Start' => '2024-05-15']),
        ]),
        ImportExecutionFixture::row(3, ['Name' => 'Jane', 'Start' => '04/05/2024'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        new ColumnData(source: 'Start', target: "custom_attributes_{$cf->code}", dateFormat: DateFormat::EUROPEAN),
    ]);

    ImportExecutionFixture::run($this);

    $dateOf = fn (string $name): ?string => ImportExecutionFixture::customAttributeValue(
        $this,
        (string) People::where('workspace_id', $this->workspace->id)->where('name', $name)->value('id'),
        (string) $cf->id,
    )?->date_value?->format('Y-m-d');

    expect($dateOf('John'))->toBe('2024-05-15')
        ->and($dateOf('Jane'))->toBe('2024-05-04');
});

it('imports date custom attribute with American format', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'start_date_us', 'date');

    ImportExecutionFixture::readyStore($this, ['Name', 'Start'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Start' => '05/15/2024'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        (new ColumnData(
            source: 'Start',
            target: "custom_attributes_{$cf->code}",
            dateFormat: DateFormat::AMERICAN,
        )),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->date_value->format('Y-m-d'))->toBe('2024-05-15');
});

it('imports datetime custom attribute with ISO format including time', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'meeting_at', 'date-time');

    ImportExecutionFixture::readyStore($this, ['Name', 'Meeting'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Meeting' => '2024-05-15 14:30:00'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Meeting', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->datetime_value->format('Y-m-d H:i:s'))->toBe('2024-05-15 14:30:00');
});

it('imports datetime custom attribute with European format including time', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'meeting_at_eu', 'date-time');

    ImportExecutionFixture::readyStore($this, ['Name', 'Meeting'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Meeting' => '15/05/2024 14:30'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        (new ColumnData(
            source: 'Meeting',
            target: "custom_attributes_{$cf->code}",
            dateFormat: DateFormat::EUROPEAN,
        )),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->datetime_value->format('Y-m-d H:i'))->toBe('2024-05-15 14:30');
});

it('imports boolean custom attribute with truthy values', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'is_vip', 'checkbox');

    ImportExecutionFixture::readyStore($this, ['Name', 'VIP'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'VIP' => '1'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'VIP', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->boolean_value)->toBeTrue();
});

it('imports select custom attribute with option name resolved to ID', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'priority', 'select', 'people', ['Low', 'Medium', 'High']);
    $mediumOption = $cf->options->firstWhere('name', 'Medium');

    ImportExecutionFixture::readyStore($this, ['Name', 'Priority'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Priority' => 'Medium'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Priority', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->string_value)->toBe((string) $mediumOption->id);
});

it('imports multi-select custom attribute with option names resolved to IDs', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'tags_field', 'multi-select', 'people', ['Urgent', 'Follow-up', 'VIP']);
    $urgentOption = $cf->options->firstWhere('name', 'Urgent');
    $vipOption = $cf->options->firstWhere('name', 'VIP');

    ImportExecutionFixture::readyStore($this, ['Name', 'Tags'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Tags' => 'Urgent, VIP'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Tags', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull();

    $jsonValue = $cfv->json_value;
    expect($jsonValue)->toContain((string) $urgentOption->id)
        ->toContain((string) $vipOption->id);
});

it('imports tags-input custom attribute with comma-separated values', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'labels', 'tags-input');

    ImportExecutionFixture::readyStore($this, ['Name', 'Labels'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Labels' => 'tag1, tag2, tag3'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Labels', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull();

    $jsonValue = $cfv->json_value;
    expect($jsonValue)->toContain('tag1')
        ->toContain('tag2')
        ->toContain('tag3');
});

it('imports tags without the NUL characters in the file', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'labels', 'tags-input');

    ImportExecutionFixture::readyStore($this, ['Name', 'Labels'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Labels' => "v\0ip, partner"], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Labels', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->sole();

    expect(ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id)->json_value->all())
        ->toBe(['vip', 'partner']);
});

it('persists a blank mapped custom attribute value on create as carried, not skipped', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'optional_notes', 'text');

    ImportExecutionFixture::readyStore($this, ['Name', 'Notes'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Notes' => ''], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Notes', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    expect($person)->not->toBeNull();

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->text_value)->toBeEmpty()
        ->and($cfv->cleared_at)->toBeNull();
});

it('updates existing custom attribute value on record update and drops the AI rating it carried', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'note_field', 'text');

    $person = People::factory()->create([
        'name' => 'John',
        'workspace_id' => $this->workspace->id,
    ]);

    CustomAttributeValue::forceCreate([
        'custom_attribute_id' => $cf->id,
        'entity_type' => 'people',
        'entity_id' => $person->id,
        'tenant_id' => $this->workspace->id,
        'text_value' => 'old value',
        'source' => WriteSource::Ai,
        'confidence' => 0.9,
        'reasoning' => 'Two articles agree.',
        'citations' => ['https://news.example.test/john'],
    ]);

    ImportExecutionFixture::readyStore($this, ['ID', 'Name', 'Notes'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->id, 'Name' => 'John', 'Notes' => 'new value'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->id,
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Notes', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->text_value)->toBe('new value')
        ->and($cfv->source)->toBe(WriteSource::Import)
        ->and($cfv->confidence)->toBeNull()
        ->and($cfv->reasoning)->toBeNull()
        ->and($cfv->citations)->toBeNull();
});

it('clears existing custom attribute value when mapped column is blank on update', function (): void {
    $this->travelTo('2026-12-19 09:00:00');
    $cf = ImportExecutionFixture::customAttribute($this, 'note_field_blank', 'text');

    $person = People::factory()->create([
        'name' => 'John',
        'workspace_id' => $this->workspace->id,
    ]);

    CustomAttributeValue::forceCreate([
        'custom_attribute_id' => $cf->id,
        'entity_type' => 'people',
        'entity_id' => $person->id,
        'tenant_id' => $this->workspace->id,
        'text_value' => 'old value',
    ]);

    ImportExecutionFixture::readyStore($this, ['ID', 'Name', 'Notes'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->id, 'Name' => 'John', 'Notes' => ''], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->id,
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Notes', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->text_value)->toBeEmpty()
        ->and($cfv->cleared_at?->toDateTimeString())->toBe('2026-12-19 09:00:00');
});

it('stores a blank mapped date custom attribute as null instead of failing the import', function (): void {
    $date = ImportExecutionFixture::customAttribute($this, 'blank_start_date', 'date');
    $dateTime = ImportExecutionFixture::customAttribute($this, 'blank_start_datetime', 'date-time');

    ImportExecutionFixture::readyStore($this, ['Name', 'Start', 'StartAt'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Start' => '', 'StartAt' => ''], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Start', target: "custom_attributes_{$date->code}"),
        ColumnData::toField(source: 'StartAt', target: "custom_attributes_{$dateTime->code}"),
    ]);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh()->status)->toBe(ImportStatus::Completed);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    expect($person)->not->toBeNull()
        ->and(ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $date->id)->date_value)->toBeNull()
        ->and(ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $dateTime->id)->datetime_value)->toBeNull();
});

it('clears an existing date custom attribute value when the mapped column is blank on update', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'clearable_start_date', 'date');

    $person = People::factory()->create([
        'name' => 'John',
        'workspace_id' => $this->workspace->id,
    ]);

    CustomAttributeValue::forceCreate([
        'custom_attribute_id' => $cf->id,
        'entity_type' => 'people',
        'entity_id' => $person->id,
        'tenant_id' => $this->workspace->id,
        'date_value' => '2024-05-15',
    ]);

    ImportExecutionFixture::readyStore($this, ['ID', 'Name', 'Start'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->id, 'Name' => 'John', 'Start' => ''], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->id,
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Start', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->date_value)->toBeNull();
});

it('stores a whitespace-only mapped date custom attribute as null instead of failing the import', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'whitespace_start_date', 'date');

    ImportExecutionFixture::readyStore($this, ['Name', 'Start'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Start' => '   '], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Start', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh()->status)->toBe(ImportStatus::Completed);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    expect($person)->not->toBeNull()
        ->and(ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id)->date_value)->toBeNull();
});

it('leaves an existing custom attribute value untouched when the cell was skipped in review', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'skipped_note_field', 'text');

    $person = People::factory()->create([
        'name' => 'John',
        'workspace_id' => $this->workspace->id,
    ]);

    CustomAttributeValue::forceCreate([
        'custom_attribute_id' => $cf->id,
        'entity_type' => 'people',
        'entity_id' => $person->id,
        'tenant_id' => $this->workspace->id,
        'text_value' => 'keep me',
    ]);

    ImportExecutionFixture::readyStore($this, ['ID', 'Name', 'Notes'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->id, 'Name' => 'John', 'Notes' => 'discarded'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->id,
            'skipped' => json_encode(['Notes' => true]),
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Notes', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->text_value)->toBe('keep me');
});

it('imports email custom attribute with comma-separated addresses as array', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'contact_emails', 'email');

    ImportExecutionFixture::readyStore($this, ['Name', 'Emails'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Emails' => 'a@b.com, c@d.com'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Emails', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull();

    $jsonValue = collect($cfv->json_value)->all();
    expect($jsonValue)->toBeArray()
        ->toContain('a@b.com')
        ->toContain('c@d.com');
});

it('imports select custom attribute with case-insensitive option name', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'priority_ci', 'select', 'people', ['Low', 'Medium', 'High']);
    $mediumOption = $cf->options->firstWhere('name', 'Medium');

    ImportExecutionFixture::readyStore($this, ['Name', 'Priority'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Priority' => 'medium'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Priority', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->string_value)->toBe((string) $mediumOption->id);
});

it('imports select custom attribute with value already being an option ID', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'priority_id', 'select', 'people', ['Low', 'Medium', 'High']);
    $mediumOption = $cf->options->firstWhere('name', 'Medium');

    ImportExecutionFixture::readyStore($this, ['Name', 'Priority'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Priority' => (string) $mediumOption->id], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Priority', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->string_value)->toBe((string) $mediumOption->id);
});

it('imports multi-select custom attribute with mixed option names resolved to IDs', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'categories', 'multi-select', 'people', ['Alpha', 'Beta', 'Gamma']);
    $alphaOption = $cf->options->firstWhere('name', 'Alpha');
    $gammaOption = $cf->options->firstWhere('name', 'Gamma');

    ImportExecutionFixture::readyStore($this, ['Name', 'Categories'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Categories' => 'Alpha, Gamma'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Categories', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull();

    $jsonValue = collect($cfv->json_value)->all();
    expect($jsonValue)->toBeArray()
        ->toContain((string) $alphaOption->id)
        ->toContain((string) $gammaOption->id)
        ->not->toContain('Alpha')
        ->not->toContain('Gamma');
});
