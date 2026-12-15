<?php

declare(strict_types=1);

use App\Events\WorkspaceCreated;
use App\Models\People;
use App\Models\User;
use Filament\Events\TenantSet;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Facades\Event;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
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

// --- Missing Custom Attribute Type Tests ---

it('imports phone custom attribute with comma-separated numbers as array', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'phones', 'phone');

    ImportExecutionFixture::readyStore($this, ['Name', 'Phones'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Phones' => '+1-555-0101, +44-20-7946-0958'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Phones', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull();

    $jsonValue = collect($cfv->json_value)->all();
    expect($jsonValue)->toBeArray()
        ->toContain('+15550101')
        ->toContain('+442079460958');
});

it('imports link custom attribute with URL value', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'website', 'link');

    ImportExecutionFixture::readyStore($this, ['Name', 'Website'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Website' => 'https://example.com'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Website', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull();

    $jsonValue = collect($cfv->json_value)->all();
    expect($jsonValue)->toBe(['https://example.com']);
});

it('imports toggle custom attribute with truthy values', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'is_active', 'toggle');

    ImportExecutionFixture::readyStore($this, ['Name', 'Active'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Active' => 'yes'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Active', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->boolean_value)->toBeTrue();
});

it('imports toggle custom attribute with falsy values', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'opted_out', 'toggle');

    ImportExecutionFixture::readyStore($this, ['Name', 'OptedOut'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'OptedOut' => '0'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'OptedOut', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->boolean_value)->toBeFalse();
});

it('imports textarea custom attribute value', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'bio', 'textarea');

    ImportExecutionFixture::readyStore($this, ['Name', 'Bio'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Bio' => 'A long biography text that spans multiple lines conceptually.'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Bio', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->text_value)->toBe('A long biography text that spans multiple lines conceptually.');
});

it('imports rich-editor custom attribute value as text', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'detailed_notes', 'rich-editor');

    ImportExecutionFixture::readyStore($this, ['Name', 'Notes'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Notes' => '<p>Bold statement</p>'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Notes', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->text_value)->toBe('<p>Bold statement</p>');
});

it('imports checkbox-list custom attribute with option names resolved to IDs', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'interests', 'checkbox-list', 'people', ['Sports', 'Music', 'Tech']);
    $sportsOption = $cf->options->firstWhere('name', 'Sports');
    $techOption = $cf->options->firstWhere('name', 'Tech');

    ImportExecutionFixture::readyStore($this, ['Name', 'Interests'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Interests' => 'Sports, Tech'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Interests', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull();

    $jsonValue = collect($cfv->json_value)->all();
    expect($jsonValue)->toBeArray()
        ->toContain((string) $sportsOption->id)
        ->toContain((string) $techOption->id);
});

it('imports radio custom attribute with option name resolved to ID', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'size', 'radio', 'people', ['Small', 'Medium', 'Large']);
    $mediumOption = $cf->options->firstWhere('name', 'Medium');

    ImportExecutionFixture::readyStore($this, ['Name', 'Size'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Size' => 'Medium'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Size', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->string_value)->toBe((string) $mediumOption->id);
});

it('imports toggle-buttons custom attribute with option name resolved to ID', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'urgency', 'toggle-buttons', 'people', ['Low', 'Normal', 'Urgent']);
    $urgentOption = $cf->options->firstWhere('name', 'Urgent');

    ImportExecutionFixture::readyStore($this, ['Name', 'Urgency'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Urgency' => 'Urgent'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Urgency', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->string_value)->toBe((string) $urgentOption->id);
});

it('imports color-picker custom attribute value as text', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'brand_color', 'color-picker');

    ImportExecutionFixture::readyStore($this, ['Name', 'Color'], [
        ImportExecutionFixture::row(2, ['Name' => 'John', 'Color' => '#ff5733'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Color', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::where('workspace_id', $this->workspace->id)->where('name', 'John')->first();
    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->text_value)->toBe('#ff5733');
});
