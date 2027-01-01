<?php

declare(strict_types=1);

use App\Domain\Workspaces\Queries\AuditTrailQuery;
use App\Enums\CreationSource;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityLog\ActivityChangeSummary;
use App\Support\ActivityLog\RequestActivityBatch;
use App\Support\CurrentSource;
use App\Support\PlainText;
use App\Web\Workspaces\Controllers\ActivityController;
use App\Web\Workspaces\Presenters\ActivityRow;
use App\Web\Workspaces\ViewModels\ActivityViewModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\EmailIntegration\Actions\DenyEmailAccessRequestAction;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;

mutates(ActivityController::class, ActivityRow::class, ActivityViewModel::class, AuditTrailQuery::class, ActivityChangeSummary::class, Activity::class, PlainText::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Ada Owner']);
    $this->actingAs($this->owner);
    $this->workspace = $this->owner->currentWorkspace;

    Activity::withoutGlobalScopes()->delete();

    $this->rows = fn (string $query = ''): Collection => collect($this->get(route('app.workspace.activity', $this->workspace).$query)->assertOk()->inertiaProps('list.data'));
    $this->records = fn (string $query = ''): array => ($this->rows)($query)->pluck('record')->all();
    $this->ids = fn (string $query = ''): array => ($this->rows)($query)->pluck('id')->all();
    $this->row = fn (Activity $activity): array => ($this->rows)()->firstWhere('id', $activity->getKey());
    $this->changes = fn (Activity $activity): Collection => collect($this->getJson("/app/{$this->workspace->slug}/frame/workspace/activity/{$activity->getKey()}")->assertOk()->json());
});

test('a change by a deleted account names a former member, and a change with no author names the system', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'admin']);
    $byMember = Company::factory()->for($this->workspace)->create(['name' => 'Lumen Robotics']);
    $byNobody = Company::factory()->for($this->workspace)->create(['name' => 'Harbor Freight Lines']);

    Activity::withoutGlobalScopes()->delete();
    $this->actingAs($member);
    $byMember->delete();
    auth()->logout();
    $byNobody->delete();
    $member->delete();
    $this->actingAs($this->owner);

    expect(($this->rows)()->map(fn (array $row): array => [$row['who'], $row['record']])->all())->toBe([
        [__('workspaces.activity.system'), 'Harbor Freight Lines'],
        [__('workspaces.activity.former_member'), 'Lumen Robotics'],
    ]);
});

test('it lists deletions across every crm record type', function (string $factory, string $name): void {
    $record = $factory::factory()->for($this->workspace)->create(['name' => $name]);
    $record->delete();

    expect(($this->records)('?filters[event][value]=deleted'))->toBe([$name]);
})->with([
    'company' => [Company::class, 'Deleted Company'],
    'people' => [People::class, 'Deleted Person'],
    'opportunity' => [Opportunity::class, 'Deleted Opportunity'],
]);

test('an admin can open the audit log over http', function (): void {
    $this->get(route('app.workspace.activity', $this->workspace))->assertSuccessful();
});

test('one save is one row, even when custom attributes log their own event', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Batched Co']);

    $batch = (string) Str::uuid();

    $native = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'created',
        'event' => 'created',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'batch_uuid' => $batch,
        'attribute_changes' => ['attributes' => ['name' => 'Batched Co']],
    ]);

    $sibling = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'batch_uuid' => $batch,
        'properties' => ['custom_attribute_changes' => [['label' => 'ICP', 'old' => null, 'new' => 'Yes']]],
    ]);

    expect(($this->ids)())->toContain($native->getKey())->not->toContain($sibling->getKey())
        ->and(($this->row)($native)['change']['title'])->toBe('ICP: — → Yes');
});

test('one batch spanning two records keeps each record its own row and payload', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Batch Company']);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Batch Person']);

    $batch = (string) Str::uuid();

    $rows = collect([$company, $person])->map(fn ($record, $index) => Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'updated',
        'event' => 'updated',
        'subject_type' => $record->getMorphClass(),
        'subject_id' => $record->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'batch_uuid' => $batch,
        'attribute_changes' => ['attributes' => ['name' => $record->name], 'old' => ['name' => 'Was '.$index]],
    ]));

    Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'batch_uuid' => $batch,
        'properties' => ['custom_attribute_changes' => [['label' => 'Company Only Field', 'old' => null, 'new' => 'Set']]],
    ]);

    expect(($this->ids)())->toContain(...$rows->map->getKey()->all())
        ->and(($this->changes)($rows->first())->pluck('new', 'label')->all())->toMatchArray(['Company Only Field' => 'Set'])
        ->and(($this->changes)($rows->last())->pluck('label')->all())->not->toContain('Company Only Field');
});

test('a create and a delete in one request both stay on the record', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Short Lived Co']);
    $batch = (string) Str::uuid();

    $rows = collect(['created', 'deleted'])->map(fn (string $event) => Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => $event,
        'event' => $event,
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'batch_uuid' => $batch,
        'attribute_changes' => ['attributes' => ['name' => 'Short Lived Co']],
    ]));

    expect(($this->rows)()->pluck('event.label', 'id')->only($rows->map->getKey()->all())->sortKeys()->all())->toBe([
        $rows->first()->getKey() => __('workspaces.activity.events.created'),
        $rows->last()->getKey() => __('workspaces.activity.events.deleted'),
    ]);
});

function seedCustomAttributeRow(object $test, Company $company, string $batch, string $label, string $old, string $new): Activity
{
    return Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $test->owner->getKey(),
        'workspace_id' => $test->workspace->getKey(),
        'batch_uuid' => $batch,
        'properties' => ['custom_attribute_changes' => [['label' => $label, 'old' => $old, 'new' => $new]]],
    ]);
}

test('a save touching several custom attributes shows every one of them', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Many Fields Co']);
    $batch = (string) Str::uuid();

    $created = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'created',
        'event' => 'created',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'batch_uuid' => $batch,
        'attribute_changes' => ['attributes' => ['name' => 'Many Fields Co']],
    ]);

    seedCustomAttributeRow($this, $company, $batch, 'Status', 'None', 'To do');
    seedCustomAttributeRow($this, $company, $batch, 'Priority', 'None', 'High');
    seedCustomAttributeRow($this, $company, $batch, 'Due Date', 'None', '2026-08-08');

    $row = ($this->row)($created);

    expect($row['change']['title'])->toBe('Status: None → To do')
        ->and($row['more'])->toBe(2)
        ->and($row['hasMore'])->toBeTrue()
        ->and(($this->changes)($created)->pluck('new', 'label')->all())->toBe(['Status' => 'To do', 'Priority' => 'High', 'Due Date' => '2026-08-08']);
});

test('custom attribute rows with no native sibling collapse without borrowing each others diffs', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Field Only Co']);
    $batch = (string) Str::uuid();

    $first = seedCustomAttributeRow($this, $company, $batch, 'Priority', 'Medium', 'High');
    $second = seedCustomAttributeRow($this, $company, $batch, 'Description', 'Old copy', 'New copy');
    $third = seedCustomAttributeRow($this, $company, $batch, 'Due Date', '2026-07-20', '2026-08-20');

    expect(($this->ids)())->toContain($first->getKey())->not->toContain($second->getKey(), $third->getKey())
        ->and(($this->row)($first)['change']['title'])->toBe('Priority: Medium → High')
        ->and(($this->changes)($first)->map(fn (array $change): array => [$change['label'], $change['old'], $change['new']])->all())->toBe([
            ['Priority', 'Medium', 'High'],
            ['Description', 'Old copy', 'New copy'],
            ['Due Date', '2026-07-20', '2026-08-20'],
        ]);
});

test('a stale morph alias whose model is gone does not take the page down', function (): void {
    $orphan = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'meeting.created',
        'event' => 'meeting.created',
        'subject_type' => 'meeting',
        'subject_id' => '01kxn0qpzsz9hb0tseg3xy01mm',
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['title' => 'Quarterly review call'],
    ]);

    Company::factory()->for($this->workspace)->create(['name' => 'Neighbour Co'])->delete();

    expect(($this->ids)())->toContain($orphan->getKey())
        ->and(($this->records)())->toContain('Neighbour Co')
        ->and(($this->ids)('?sort=created_at:asc'))->toContain($orphan->getKey());
});

test('renaming a record does not rewrite its history', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Original Name Ltd']);
    $company->update(['name' => 'Renamed Name Ltd']);

    $updated = Activity::withoutGlobalScopes()->where('event', 'updated')->sole();
    $created = Activity::withoutGlobalScopes()->where('event', 'created')->sole();

    expect(($this->row)($updated)['change'])->toMatchArray(['old' => 'Original Name Ltd', 'new' => 'Renamed Name Ltd'])
        ->and(($this->ids)())->toContain($created->getKey());
});

test('it spells out what actually changed on a row', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Diff Co']);
    $company->update(['name' => 'Diff Co Renamed']);

    $updated = Activity::withoutGlobalScopes()->where('event', 'updated')->sole();

    expect(($this->row)($updated)['change']['title'])->toEndWith('Diff Co → Diff Co Renamed');
});

test('a custom attribute edit reads as an update, not its raw event name', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Field Edited Co']);

    $row = seedCustomAttributeRow($this, $company, (string) Str::uuid(), 'ICP', 'No', 'Yes');

    expect(($this->row)($row)['event']['label'])->toBe(__('workspaces.activity.events.updated'));
});

test('filtering on updated covers custom attribute edits too', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Field Edited Co']);
    Company::factory()->for($this->workspace)->create(['name' => 'Untouched Co'])->delete();
    app()->forgetInstance(RequestActivityBatch::class);

    app()->forgetScopedInstances();

    activity()
        ->performedOn($company)
        ->causedBy($this->owner)
        ->event('custom_attribute_changes')
        ->log('custom attribute changed');

    expect(($this->records)('?filters[event][value]=updated'))->toBe(['Field Edited Co']);
});

test('an untouched rich editor is not reported as a change', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Empty Editor Co']);

    $activity = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_attribute_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => null, 'label' => '—'],
            'new' => ['value' => '<p></p>', 'label' => '<p></p>'],
        ]]],
    ]);

    expect(($this->row)($activity))->toMatchArray(['record' => 'Empty Editor Co', 'change' => null])
        ->and(($this->changes)($activity)->all())->toBe([]);
});

test('rich editor markup is read as its text, never as tags', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Rich Editor Co']);

    $activity = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_attribute_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => '<p></p>', 'label' => '<p></p>'],
            'new' => ['value' => '<p><strong>Renewal</strong></p><p>due Friday</p>', 'label' => '<p><strong>Renewal</strong></p><p>due Friday</p>'],
        ]]],
    ]);

    expect(($this->row)($activity)['change']['title'])->toBe('Description: — → Renewal due Friday')
        ->and(json_encode(($this->changes)($activity)->all()))->not->toContain('strong');
});

test('a ticked checklist item shows in the activity log', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Prepare the quote']);
    $item = fn (string $checked): string => '<ul data-type="taskList"><li data-checked="'.$checked.'" data-type="taskItem"><label><input type="checkbox"><span></span></label><div><p>Call Bob</p></div></li></ul>';

    $activity = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $task->getMorphClass(),
        'subject_id' => $task->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_attribute_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => $item('false'), 'label' => $item('false')],
            'new' => ['value' => $item('true'), 'label' => $item('true')],
        ]]],
    ]);

    expect(($this->row)($activity)['change']['title'])->toBe('Description: [ ] Call Bob → [x] Call Bob');
});

test('a row whose only change fits inline offers no slide-over', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'One Change Co']);
    $company->update(['name' => 'One Change Co Renamed']);

    $updated = Activity::withoutGlobalScopes()->where('event', 'updated')->sole();

    expect(($this->row)($updated))->toMatchArray(['more' => 0, 'hasMore' => false]);
});

test('searching still finds a record that no longer exists', function (): void {
    $destroyed = Company::factory()->for($this->workspace)->create(['name' => 'Erased Industries']);
    $destroyed->delete();
    $destroyed->forceDelete();

    Company::factory()->for($this->workspace)->create(['name' => 'Unrelated Ltd']);

    expect(array_unique(($this->records)('?search=erased')))->toBe(['Erased Industries']);
});

test('a task row links to the modal that edits it', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Renew the contract']);

    expect(($this->rows)()->firstWhere('record', 'Renew the contract')['url'])->toEndWith('tasks?task='.$task->getKey());
});

test('searching finds a record whose name was never written into a payload', function (): void {
    $silent = Company::factory()->for($this->workspace)->create(['name' => 'Silent Partners Ltd']);
    $unrelated = Company::factory()->for($this->workspace)->create(['name' => 'Unrelated Ltd']);

    Activity::withoutGlobalScopes()->delete();

    seedCustomAttributeRow($this, $silent, (string) Str::uuid(), 'Priority', 'Low', 'High');
    seedCustomAttributeRow($this, $unrelated, (string) Str::uuid(), 'Priority', 'Low', 'High');

    expect(($this->records)('?search=silent'))->toBe(['Silent Partners Ltd']);
});

test('a long rich editor body does not ship whole into every row title', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Long Copy Co']);
    $body = str_repeat('a renewal note that keeps going. ', 200);

    $activity = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_attribute_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => null, 'label' => '—'],
            'new' => ['value' => '<p>'.$body.'</p>', 'label' => '<p>'.$body.'</p>'],
        ]]],
    ]);

    $title = ($this->row)($activity)['change']['title'];

    expect($title)->toContain('Description')
        ->and(mb_strlen($body))->toBeGreaterThan(6000)
        ->and(mb_strlen($title))->toBeLessThan(300);
});

function auditedCustomAttribute(object $context, string $name, string $type, CustomAttributeSettingsData $settings = new CustomAttributeSettingsData): CustomAttribute
{
    $field = CustomAttribute::query()->create([
        'tenant_id' => $context->workspace->getKey(),
        'entity_type' => 'opportunity',
        'code' => Str::snake($name).'_'.Str::random(4),
        'name' => $name,
        'type' => $type,
        'sort_order' => 1,
        'active' => true,
        'settings' => $settings,
    ]);

    Activity::withoutGlobalScopes()->delete();

    return $field;
}

test('a custom attribute settings change reads one line per setting', function (): void {
    $field = auditedCustomAttribute($this, 'Budget', 'currency', new CustomAttributeSettingsData(additional: [
        'currency_code' => 'USD',
        'display_type' => 'symbol',
        'decimal_places' => 2,
    ]));

    $settings = $field->settings;
    $settings->additional = [...$settings->additional, 'decimal_places' => 0];
    $field->update(['settings' => $settings]);

    $row = ($this->rows)()->sole();
    $activity = Activity::withoutGlobalScopes()->findOrFail($row['id']);

    expect($row['record'])->toBe('Budget')
        ->and($row['type']['label'])->toBe(__('workspaces.activity.types.custom_attribute'))
        ->and(($this->changes)($activity)->pluck('label')->all())->toBe([__('custom-attributes::custom-attributes.currency.decimal_places')])
        ->and(json_encode(($this->rows)()->all()))->not->toContain('currency_code');
});

test('a deactivated custom attribute still reads by its name', function (): void {
    $field = auditedCustomAttribute($this, 'Churn reason', 'text');

    $field->update(['active' => false]);

    expect(($this->records)())->toBe(['Churn reason']);
});

test('each row names the channel it came through, and none when it is missing or unknown', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Typed In Co']);
    CurrentSource::during(CreationSource::API, fn (): Company => Company::factory()->for($this->workspace)->create(['name' => 'Posted Co']));
    $legacy = Company::factory()->for($this->workspace)->create(['name' => 'Legacy Co']);
    $unknown = Company::factory()->for($this->workspace)->create(['name' => 'Unknown Co']);
    Activity::withoutGlobalScopes()->where('subject_id', $legacy->getKey())->sole()->update(['properties' => []]);
    Activity::withoutGlobalScopes()->where('subject_id', $unknown->getKey())->sole()->update(['properties' => ['source' => 'fax']]);

    expect(($this->rows)()->pluck('source.label', 'record')->sortKeys()->all())->toBe([
        'Legacy Co' => null,
        'Posted Co' => CreationSource::API->getLabel(),
        'Typed In Co' => CreationSource::WEB->getLabel(),
        'Unknown Co' => null,
    ]);
});

test('a company account owner change names both owners', function (): void {
    $seller = User::factory()->create(['name' => 'Bea Seller']);
    $this->workspace->users()->attach($seller, ['role' => 'member']);

    $company = Company::factory()->for($this->workspace)->create([
        'name' => 'Owned Co',
        'account_owner_id' => $this->owner->getKey(),
    ]);

    Activity::withoutGlobalScopes()->delete();

    $company->update(['account_owner_id' => $seller->getKey()]);

    expect(($this->rows)()->sole())->record->toBe('Owned Co')
        ->change->toMatchArray(['label' => __('filament/resources/company.fields.account_owner_id.label'), 'old' => 'Ada Owner', 'new' => 'Bea Seller']);
});

test('a single change too long to read inline opens whole in the slide-over', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Long Note Co']);
    $body = '<p>'.str_repeat('a renewal note that keeps going. ', 200).'</p><p>closing words</p>';

    $activity = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_attribute_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => '<p>Draft</p>', 'label' => '<p>Draft</p>'],
            'new' => ['value' => $body, 'label' => $body],
        ]]],
    ]);

    $row = ($this->row)($activity);
    $full = ($this->changes)($activity)->sole()['full'];

    expect(json_encode($row))->not->toContain('closing words')
        ->and($row['hasMore'])->toBeTrue()
        ->and($full['old'])->toBe('Draft')
        ->and($full['new'])->toContain("going.\nclosing words")->not->toContain('<p>');
});

test('a long plain text change keeps its line breaks in the slide-over', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Plain Note Co']);
    $body = str_repeat("a renewal line that keeps going\n", 10)."\nclosing words";

    $activity = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_attribute_changes' => [[
            'code' => 'summary',
            'label' => 'Summary',
            'type' => 'textarea',
            'old' => ['value' => 'Draft', 'label' => 'Draft'],
            'new' => ['value' => $body, 'label' => $body],
        ]]],
    ]);

    expect(($this->changes)($activity)->sole()['full']['new'])->toContain("keeps going\nclosing words");
});

test('a decided email access request is logged under its own name and stays off the audit trail', function (): void {
    $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($requester, ['role' => 'member']);
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
    ]));
    $email = Email::factory()->private()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
        'connected_account_id' => $account->getKey(),
    ]);
    $request = EmailAccessRequest::factory()->create([
        'requester_id' => $requester->id,
        'owner_id' => $this->owner->id,
        'email_id' => $email->getKey(),
    ]);
    Company::factory()->for($this->workspace)->create(['name' => 'Lumen Robotics'])->delete();

    resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

    $decision = Activity::query()->where('subject_id', $request->getKey())->sole();
    $deletion = Activity::query()->where('event', 'deleted')->sole();

    expect($decision->log_name)->toBe(Activity::EMAIL_ACCESS_LOG);

    expect(($this->ids)())->toContain($deletion->getKey())->not->toContain($decision->getKey());
});
