<?php

declare(strict_types=1);

use App\Actions\Company\UpdateCompany;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\People\UpdatePeople;
use App\Domain\Records\Actions\ChangeRecordField;
use App\Domain\Records\Actions\UpdateRecord;
use App\Domain\Records\Data\SeenValue;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CustomAttributeMerger;
use App\Web\Records\Controllers\RecordFieldController;
use App\Web\Records\Requests\RecordFieldRequest;
use App\Web\Records\ViewModels\RecordFieldViewModel;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;

mutates(RecordFieldController::class, RecordFieldRequest::class, RecordFieldViewModel::class, ChangeRecordField::class, UpdateRecord::class, SeenValue::class, CustomAttributeMerger::class, UpdateCompany::class, UpdatePeople::class, UpdateOpportunity::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'America/New_York']);
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->page = fn (Company|People|Opportunity $record): string => route('app.'.match ($record::class) {
        Company::class => 'companies',
        People::class => 'people',
        Opportunity::class => 'opportunities',
    }.'.index', $this->workspace)."/{$record->id}";
    $this->open = fn (Company|People|Opportunity $record, string $field): TestResponse => $this->getJson(($this->page)($record)."/fields/{$field}");
    $this->save = fn (Company|People|Opportunity $record, string $field, mixed $value, ?string $seen = null): TestResponse => $this->putJson(($this->page)($record)."/fields/{$field}", ['value' => $value, 'seen' => $seen ?? ($this->open)($record, $field)->json('seen')]);
    $this->stored = fn (Company|People|Opportunity $record, string $code): mixed => $record->fresh('customAttributeValues.customAttribute')
        ->getCustomAttributeValue(CustomAttribute::query()->where('entity_type', $record->getMorphClass())->where('code', $code)->sole());
    $this->viewer = function (): User {
        $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);

        return $viewer;
    };
    $this->attribute = fn (string $code, string $type = 'text', array $settings = [], string $entity = 'company'): CustomAttribute => CustomAttribute::factory()->create(['tenant_id' => $this->workspace->id, 'entity_type' => $entity, 'code' => $code, 'name' => $code, 'type' => $type, 'settings' => $settings]);
});

it('opens, sets and clears a custom attribute of every type', function (string $type, mixed $value, mixed $cleared): void {
    $option = (string) ($this->attribute)('qa_field', $type)->options()->create(['tenant_id' => $this->workspace->id, 'name' => 'Beta', 'sort_order' => 0])->getKey();
    $company = Company::factory()->for($this->workspace)->create();
    $value = match ($value) {
        'Beta' => $option,
        ['Beta'] => [$option],
        default => $value,
    };

    ($this->save)($company, 'custom_attributes.qa_field', $value)->assertOk();
    ($this->open)($company, 'custom_attributes.qa_field')->assertOk()->assertJsonPath('field.type', $type)->assertJsonPath('value', $value);

    ($this->save)($company, 'custom_attributes.qa_field', $cleared)->assertOk();
    expect(collect(Arr::wrap(($this->open)($company, 'custom_attributes.qa_field')->json('value')))->reject(fn (mixed $held): bool => in_array($held, [null, '', false, '<p></p>'], true))->all())->toBe([]);
})->with([
    'text' => ['text', 'Acme deal', ''],
    'number' => ['number', 42, null],
    'currency' => ['currency', 1250.5, null],
    'email' => ['email', ['ceo@example.com'], []],
    'phone' => ['phone', [['country' => 'US', 'number' => '2025550143']], []],
    'link' => ['link', ['https://example.com'], []],
    'text area' => ['textarea', "First\nSecond", ''],
    'rich text' => ['rich-editor', '<p>Brief</p>', '<p></p>'],
    'checkbox' => ['checkbox', true, false],
    'toggle' => ['toggle', true, false],
    'date' => ['date', '2026-03-15', null],
    'date and time' => ['date-time', '2026-03-15T10:30', null],
    'color' => ['color-picker', '#266df0', ''],
    'tags' => ['tags-input', ['renewal'], []],
    'select' => ['select', 'Beta', null],
    'status' => ['status', 'Beta', null],
    'radio' => ['radio', 'Beta', null],
    'toggle buttons' => ['toggle-buttons', 'Beta', null],
    'multi-select' => ['multi-select', ['Beta'], []],
    'checkbox list' => ['checkbox-list', ['Beta'], []],
]);

it('saves one attribute and keeps the others, encrypted ones included', function (): void {
    ($this->attribute)('deal_code');
    ($this->attribute)('secret', settings: ['encrypted' => true]);
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['deal_code' => 'OLD-001', 'secret' => 'hush']]);

    ($this->save)($company, 'custom_attributes.deal_code', 'NEW-002')->assertOk();

    expect(($this->stored)($company, 'deal_code'))->toBe('NEW-002')
        ->and(($this->stored)($company, 'secret'))->toBe('hush');
});

it('sets and clears a built-in field and refuses one from another workspace', function (string $model, string $field, string $related): void {
    $record = $model::factory()->for($this->workspace)->create([$field => null]);
    [$ours, $foreign] = $related === User::class
        ? [$this->user, User::factory()->create()]
        : [$related::factory()->for($this->workspace)->create(), $related::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create()];

    ($this->save)($record, $field, $foreign->id)->assertJsonValidationErrors($field);
    expect($record->refresh()->{$field})->toBeNull();

    ($this->save)($record, $field, $ours->id)->assertOk();
    ($this->open)($record, $field)->assertJsonPath('value', $ours->id)->assertJsonPath('field.name', $field);

    ($this->save)($record, $field, null)->assertOk();
    expect($record->refresh()->{$field})->toBeNull();
})->with([
    'owner of a company' => [Company::class, 'account_owner_id', User::class],
    'company of a person' => [People::class, 'company_id', Company::class],
    'company of an opportunity' => [Opportunity::class, 'company_id', Company::class],
    'contact of an opportunity' => [Opportunity::class, 'contact_id', People::class],
]);

it('answers nothing for a field that is not edited in place', function (string $field): void {
    ($this->attribute)('synced', settings: ['read_only' => true]);
    ($this->attribute)('retired')->update(['active' => false]);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    ($this->open)($company, $field)->assertNotFound();
    ($this->save)($company, $field, 'Changed', 'seen')->assertNotFound();

    expect($company->refresh())->name->toBe('Acme')->workspace_id->toBe($this->workspace->id);
})->with(['name', 'workspace_id', 'contact_id', 'custom_attributes.nope', 'custom_attributes.synced', 'custom_attributes.retired']);

it('refuses a wrong value under the name of its field', function (): void {
    ($this->attribute)('mails', 'email', ['allow_multiple' => true, 'max_values' => 3]);
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['mails' => ['a@acme.test']]]);

    ($this->save)($company, 'custom_attributes.mails', ['a@acme.test', 'nope'])->assertJsonValidationErrors('custom_attributes.mails.1');

    expect(collect(($this->stored)($company, 'mails'))->all())->toBe(['a@acme.test']);
});

it('refuses a save once the same field changed, and takes it while only another one did', function (): void {
    ($this->attribute)('deal_code');
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);
    $code = ($this->open)($company, 'custom_attributes.deal_code')->json('seen');
    $owner = ($this->open)($company, 'account_owner_id')->json('seen');

    $now = ($this->save)($company, 'custom_attributes.deal_code', 'THEIRS', $code)->assertOk()->json('seen');

    ($this->save)($company, 'custom_attributes.deal_code', 'MINE', $code)->assertJsonValidationErrors(['record' => __('filament/record-page.inline_edit.stale')]);
    ($this->save)($company, 'custom_attributes.deal_code', 'MINE', 'forged')->assertJsonValidationErrors('record');
    expect(($this->stored)($company, 'deal_code'))->toBe('THEIRS');

    ($this->save)($company, 'account_owner_id', $this->user->id, $owner)->assertOk();
    ($this->save)($company, 'custom_attributes.deal_code', 'MINE', $now)->assertOk();
    expect(($this->stored)($company, 'deal_code'))->toBe('MINE')
        ->and($company->refresh()->account_owner_id)->toBe($this->user->id);
});

it('takes a new order of a list for a change', function (): void {
    ($this->attribute)('mails', 'email', ['allow_multiple' => true, 'max_values' => 3]);
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['mails' => ['a@acme.test', 'b@acme.test']]]);
    $seen = ($this->open)($company, 'custom_attributes.mails')->json('seen');

    ($this->save)($company, 'custom_attributes.mails', ['b@acme.test', 'a@acme.test'], $seen)->assertOk();

    ($this->save)($company, 'custom_attributes.mails', ['c@acme.test'], $seen)->assertJsonValidationErrors('record');
});

it('tells a viewer why the record is locked and refuses the editor and the save', function (): void {
    ($this->attribute)('deal_code');
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);
    $seen = ($this->open)($company, 'custom_attributes.deal_code')->json('seen');
    expect($this->get(($this->page)($company))->inertiaProps('lock'))->toBeNull();

    $this->actingAs(($this->viewer)());

    expect($this->get(($this->page)($company))->inertiaProps())
        ->lock->toBe(__('workspaces.capabilities.records.update.denied'))
        ->can->update->toBeFalse();
    ($this->open)($company, 'custom_attributes.deal_code')->assertForbidden();
    ($this->save)($company, 'custom_attributes.deal_code', 'NEW', $seen)->assertForbidden();
    expect(($this->stored)($company, 'deal_code'))->toBe('OLD-001');
});

it('refuses every save on a deleted record with the reason, until it is restored', function (): void {
    ($this->attribute)('deal_code');
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme', 'custom_attributes' => ['deal_code' => 'OLD-001']]);
    $seen = ($this->open)($company, 'custom_attributes.deal_code')->json('seen');
    $reason = ['record' => __('filament/record-page.inline_edit.deleted')];
    $company->delete();

    expect($this->get(($this->page)($company))->inertiaProps())
        ->lock->toBe($reason['record'])
        ->can->update->toBeFalse()
        ->can->restore->toBeTrue();
    ($this->open)($company, 'custom_attributes.deal_code')->assertJsonValidationErrors($reason);
    ($this->save)($company, 'custom_attributes.deal_code', 'NEW', $seen)->assertJsonValidationErrors($reason);
    $this->putJson(dirname(($this->page)($company))."/forms/company/{$company->id}", ['name' => 'Renamed'])->assertJsonValidationErrors($reason);
    expect($company->refresh()->name)->toBe('Acme');

    $company->restore();
    ($this->save)($company, 'custom_attributes.deal_code', 'NEW', $seen)->assertOk();
});

it('hides a record of another workspace', function (): void {
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    ($this->open)($foreign, 'account_owner_id')->assertNotFound();
    ($this->save)($foreign, 'account_owner_id', null, 'seen')->assertNotFound();
});

it('names the field each detail edits and locks a read-only one', function (): void {
    ($this->attribute)('deal_code');
    ($this->attribute)('synced', settings: ['read_only' => true]);
    $company = Company::factory()->for($this->workspace)->create();

    $details = collect($this->get(($this->page)($company))->inertiaProps('details.fields'))->keyBy('name');

    expect($details['accountOwner.name'])->field->toBe('account_owner_id')
        ->and($details['custom_attributes.deal_code'])->field->toBe('custom_attributes.deal_code')
        ->and($details['custom_attributes.synced'])->isLocked->toBeTrue()->not->toHaveKey('field');
});

it('keeps a value saved by someone else after the record was loaded', function (string $model, string $action): void {
    $entity = (new $model)->getMorphClass();
    ($this->attribute)('deal_code', entity: $entity);
    ($this->attribute)('region', entity: $entity);
    $record = $model::factory()->for($this->workspace)->create(['custom_attributes' => ['deal_code' => 'OLD-001', 'region' => 'EMEA']]);
    $loaded = $record->fresh('customAttributeValues.customAttribute');

    resolve($action)->execute($this->user, $record->fresh(), ['custom_attributes' => ['region' => 'APAC']]);
    resolve($action)->execute($this->user, $loaded, ['custom_attributes' => ['deal_code' => 'NEW-002']]);

    expect(($this->stored)($record, 'deal_code'))->toBe('NEW-002')
        ->and(($this->stored)($record, 'region'))->toBe('APAC');
})->with([
    'company' => [Company::class, UpdateCompany::class],
    'person' => [People::class, UpdatePeople::class],
    'opportunity' => [Opportunity::class, UpdateOpportunity::class],
]);
