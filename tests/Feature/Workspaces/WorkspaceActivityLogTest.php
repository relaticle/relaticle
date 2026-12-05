<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Filament\Pages\Workspace\ActivityLog;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldSection;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityLog\RequestActivityBatch;
use App\Support\CurrentSource;
use App\Support\PlainText;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\BadgeComponent;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\CustomAttributes\Data\CustomFieldSettingsData;
use Relaticle\EmailIntegration\Actions\DenyEmailAccessRequestAction;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;

mutates(ActivityLog::class, Activity::class, PlainText::class);

function slideOverChanges(Testable $component): string
{
    return (string) $component->instance()->getMountedAction()->getModalContent();
}

beforeEach(function (): void {
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Ada Owner']);
    $this->actingAs($this->owner);
    $this->workspace = $this->owner->currentWorkspace;
    Filament::setTenant($this->workspace);

    Activity::withoutGlobalScopes()->delete();
});

test('an admin sees who deleted a record and when', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Lumen Robotics']);
    $company->delete();

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Ada Owner')
        ->assertSee('Lumen Robotics')
        ->assertSee(__('workspaces.activity.events.deleted'));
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

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSeeInOrder([__('workspaces.activity.system'), 'Harbor Freight Lines', __('workspaces.activity.former_member'), 'Lumen Robotics']);
});

test('the audit row survives a permanent delete', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Vanished Corp']);
    $company->delete();
    $company->forceDelete();

    expect(Company::withTrashed()->find($company->getKey()))->toBeNull();

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Vanished Corp')
        ->assertSee('Ada Owner');
});

test('a record that still exists links back to it, a destroyed one does not', function (): void {
    $alive = Company::factory()->for($this->workspace)->create(['name' => 'Alive Corp']);
    $alive->delete();

    $destroyed = Company::factory()->for($this->workspace)->create(['name' => 'Vanished Corp']);
    $destroyedId = $destroyed->getKey();
    $destroyed->delete();
    $destroyed->forceDelete();

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee("companies/{$alive->getKey()}")
        ->assertDontSee("companies/{$destroyedId}");
});

test('it lists deletions across every crm record type', function (string $factory, string $name): void {
    $record = $factory::factory()->for($this->workspace)->create(['name' => $name]);
    $record->delete();

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee($name);
})->with([
    'company' => [Company::class, 'Deleted Company'],
    'people' => [People::class, 'Deleted Person'],
    'opportunity' => [Opportunity::class, 'Deleted Opportunity'],
]);

test('another workspace activity never leaks in', function (): void {
    $stranger = User::factory()->withWorkspace()->create(['name' => 'Mallory Stranger']);
    $strangerWorkspace = $stranger->currentWorkspace;

    $this->actingAs($stranger);
    Filament::setTenant($strangerWorkspace);
    Company::factory()->for($strangerWorkspace)->create(['name' => 'Foreign Holdings'])->delete();

    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertDontSee('Foreign Holdings')
        ->assertDontSee('Mallory Stranger');
});

test('a member without the admin role cannot open the audit log', function (): void {
    $member = User::factory()->create(['name' => 'Mandy Member']);
    $this->workspace->users()->attach($member, ['role' => 'member']);

    $this->actingAs($member);
    Filament::setTenant($this->workspace);

    expect(ActivityLog::canAccess())->toBeFalse();

    $this->get(ActivityLog::getUrl(tenant: $this->workspace))->assertForbidden();
});

test('an admin can open the audit log over http', function (): void {
    $this->get(ActivityLog::getUrl(tenant: $this->workspace))->assertSuccessful();
});

test('one save is one row, even when custom fields log their own event', function (): void {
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
        'description' => 'custom_field_changes',
        'event' => 'custom_field_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'batch_uuid' => $batch,
        'properties' => ['custom_field_changes' => [['label' => 'ICP', 'old' => null, 'new' => 'Yes']]],
    ]);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$native])
        ->assertCanNotSeeTableRecords([$sibling])
        ->assertSee('ICP: — → Yes', escape: false);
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
        'description' => 'custom_field_changes',
        'event' => 'custom_field_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'batch_uuid' => $batch,
        'properties' => ['custom_field_changes' => [['label' => 'Company Only Field', 'old' => null, 'new' => 'Set']]],
    ]);

    $component = livewire(ActivityLog::class)
        ->assertOk()
        ->assertCanSeeTableRecords($rows->all())
        ->assertSee('Batch Company')
        ->assertSee('Batch Person')
        ->mountAction(TestAction::make('viewChanges')->table($rows->first()));

    expect(slideOverChanges($component))
        ->toContain('Company Only Field')
        ->toContain('Set');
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

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertCanSeeTableRecords($rows->all())
        ->assertSee(__('workspaces.activity.events.created'))
        ->assertSee(__('workspaces.activity.events.deleted'));
});

function seedCustomFieldRow(object $test, Company $company, string $batch, string $label, string $old, string $new): Activity
{
    return Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_field_changes',
        'event' => 'custom_field_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $test->owner->getKey(),
        'workspace_id' => $test->workspace->getKey(),
        'batch_uuid' => $batch,
        'properties' => ['custom_field_changes' => [['label' => $label, 'old' => $old, 'new' => $new]]],
    ]);
}

test('a save touching several custom fields shows every one of them', function (): void {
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

    seedCustomFieldRow($this, $company, $batch, 'Status', 'None', 'To do');
    seedCustomFieldRow($this, $company, $batch, 'Priority', 'None', 'High');
    seedCustomFieldRow($this, $company, $batch, 'Due Date', 'None', '2026-08-08');

    $component = livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Status: None → To do', escape: false)
        ->assertDontSee('Priority: None → High', escape: false)
        ->mountAction(TestAction::make('viewChanges')->table($created));

    expect(slideOverChanges($component))
        ->toContain('Status')
        ->toContain('To do')
        ->toContain('Priority')
        ->toContain('High')
        ->toContain('Due Date')
        ->toContain('2026-08-08');
});

test('custom field rows with no native sibling collapse without borrowing each others diffs', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Field Only Co']);
    $batch = (string) Str::uuid();

    $first = seedCustomFieldRow($this, $company, $batch, 'Priority', 'Medium', 'High');
    $second = seedCustomFieldRow($this, $company, $batch, 'Description', 'Old copy', 'New copy');
    $third = seedCustomFieldRow($this, $company, $batch, 'Due Date', '2026-07-20', '2026-08-20');

    $component = livewire(ActivityLog::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$first])
        ->assertCanNotSeeTableRecords([$second, $third])
        ->assertSee('Priority: Medium → High', escape: false)
        ->mountAction(TestAction::make('viewChanges')->table($first));

    expect(slideOverChanges($component))
        ->toContain('Priority')
        ->toContain('Medium')
        ->toContain('High')
        ->toContain('Description')
        ->toContain('Old copy')
        ->toContain('New copy')
        ->toContain('Due Date')
        ->toContain('2026-07-20')
        ->toContain('2026-08-20');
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

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$orphan])
        ->assertSee('Neighbour Co')
        ->sortTable('created_at')
        ->assertOk();
});

test('renaming a record does not rewrite its history', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Original Name Ltd']);
    $company->update(['name' => 'Renamed Name Ltd']);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Original Name Ltd')
        ->assertSee('Renamed Name Ltd');
});

test('it spells out what actually changed on a row', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Diff Co']);
    $company->update(['name' => 'Diff Co Renamed']);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Diff Co → Diff Co Renamed', escape: false);
});

test('filter and sort state is bound to the url so a view can be shared', function (): void {
    $page = new ReflectionClass(ActivityLog::class);

    $bound = [];

    foreach (['tableFilters', 'tableSort'] as $property) {
        $attributes = $page->getProperty($property)->getAttributes(Url::class);
        $bound[$property] = $attributes !== [];
    }

    expect($bound)->toBe([
        'tableFilters' => true,
        'tableSort' => true,
    ]);
});

test('a shared filtered url renders already filtered', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Still Here']);
    Company::factory()->for($this->workspace)->create(['name' => 'Gone Already'])->delete();

    livewire(ActivityLog::class, ['tableFilters' => ['event' => ['value' => 'deleted']]])
        ->assertOk()
        ->assertSee('Gone Already')
        ->assertDontSee('Still Here');
});

test('a custom field edit reads as an update, not its raw event name', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Field Edited Co']);

    $row = seedCustomFieldRow($this, $company, (string) Str::uuid(), 'ICP', 'No', 'Yes');

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$row])
        ->assertSee(__('workspaces.activity.events.updated'))
        ->assertDontSee('custom_field_changes');
});

test('filtering on updated covers custom field edits too', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Field Edited Co']);
    Company::factory()->for($this->workspace)->create(['name' => 'Untouched Co'])->delete();
    app()->forgetInstance(RequestActivityBatch::class);

    // The custom-field edit is a later request, so it gets its own batch_uuid.
    // Without this the whole test shares one, RequestActivityBatch being scoped to
    // a request, and the edit collapses into the company's `created` row instead,
    // which is what the page is supposed to do to a create that carried fields.
    app()->forgetScopedInstances();

    activity()
        ->performedOn($company)
        ->causedBy($this->owner)
        ->event('custom_field_changes')
        ->log('custom field changed');

    livewire(ActivityLog::class)
        ->filterTable('event', 'updated')
        ->assertSee('Field Edited Co')
        ->assertDontSee('Untouched Co');
});

test('it filters down to deletions only', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Still Here']);
    Company::factory()->for($this->workspace)->create(['name' => 'Gone Already'])->delete();

    livewire(ActivityLog::class)
        ->filterTable('event', 'deleted')
        ->assertSee('Gone Already')
        ->assertDontSee('Still Here');
});

test('an untouched rich editor is not reported as a change', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Empty Editor Co']);

    Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_field_changes',
        'event' => 'custom_field_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_field_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => null, 'label' => '—'],
            'new' => ['value' => '<p></p>', 'label' => '<p></p>'],
        ]]],
    ]);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Empty Editor Co')
        ->assertDontSee('<p></p>', escape: false)
        ->assertDontSee('Description:', escape: false);
});

test('rich editor markup is read as its text, never as tags', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Rich Editor Co']);

    Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_field_changes',
        'event' => 'custom_field_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_field_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => '<p></p>', 'label' => '<p></p>'],
            'new' => ['value' => '<p><strong>Renewal</strong></p><p>due Friday</p>', 'label' => '<p><strong>Renewal</strong></p><p>due Friday</p>'],
        ]]],
    ]);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Description: — → Renewal due Friday', escape: false)
        ->assertDontSee('<strong>', escape: false);
});

test('a ticked checklist item shows in the activity log', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Prepare the quote']);
    $item = fn (string $checked): string => '<ul data-type="taskList"><li data-checked="'.$checked.'" data-type="taskItem"><label><input type="checkbox"><span></span></label><div><p>Call Bob</p></div></li></ul>';

    Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_field_changes',
        'event' => 'custom_field_changes',
        'subject_type' => $task->getMorphClass(),
        'subject_id' => $task->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_field_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => $item('false'), 'label' => $item('false')],
            'new' => ['value' => $item('true'), 'label' => $item('true')],
        ]]],
    ]);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Description: [ ] Call Bob → [x] Call Bob', escape: false);
});

test('a row whose only change fits inline offers no slide-over', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'One Change Co']);
    $company->update(['name' => 'One Change Co Renamed']);

    $updated = Activity::withoutGlobalScopes()->where('event', 'updated')->sole();

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertDontSee(__('workspaces.activity.changes_modal.trigger'))
        ->assertDontSee(__('workspaces.activity.changes_modal.trigger_full'))
        ->assertActionHidden(TestAction::make('viewChanges')->table($updated));
});

test('searching finds a record by the name it carries now', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Findable Holdings']);
    Company::factory()->for($this->workspace)->create(['name' => 'Unrelated Ltd']);

    livewire(ActivityLog::class)
        ->searchTable('findable')
        ->assertSee('Findable Holdings')
        ->assertDontSee('Unrelated Ltd');
});

test('searching still finds a record that no longer exists', function (): void {
    $destroyed = Company::factory()->for($this->workspace)->create(['name' => 'Erased Industries']);
    $destroyed->delete();
    $destroyed->forceDelete();

    Company::factory()->for($this->workspace)->create(['name' => 'Unrelated Ltd']);

    livewire(ActivityLog::class)
        ->searchTable('erased')
        ->assertSee('Erased Industries')
        ->assertDontSee('Unrelated Ltd');
});

test('a task row links to the modal that edits it', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Renew the contract']);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Renew the contract')
        ->assertSee('tasks?task='.$task->getKey());
});

test('searching never reaches into another workspace records', function (): void {
    $stranger = User::factory()->withWorkspace()->create(['name' => 'Mallory Stranger']);

    $this->actingAs($stranger);
    Filament::setTenant($stranger->currentWorkspace);
    Company::factory()->for($stranger->currentWorkspace)->create(['name' => 'Findable Holdings']);

    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    Company::factory()->for($this->workspace)->create(['name' => 'Findable Domestics']);

    livewire(ActivityLog::class)
        ->searchTable('findable')
        ->assertSee('Findable Domestics')
        ->assertDontSee('Findable Holdings');
});

test('the slide-over stamps the change in the readers own timezone', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $this->owner->forceFill(['timezone' => 'Asia/Yerevan'])->save();
    $this->travelTo('2026-08-08 22:30:00');

    $company = Company::factory()->for($this->workspace)->create(['name' => 'Timezone Co']);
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
    ]);

    seedCustomFieldRow($this, $company, $batch, 'Status', 'None', 'To do');
    seedCustomFieldRow($this, $company, $batch, 'Priority', 'None', 'High');

    $component = livewire(ActivityLog::class)
        ->assertOk()
        ->mountAction(TestAction::make('viewChanges')->table($created));

    expect((string) $component->instance()->getMountedAction()->getModalDescription())
        ->toContain('Aug 9, 2026 2:30 AM')
        ->not->toContain('Aug 8');
});

test('searching finds a record whose name was never written into a payload', function (): void {
    $silent = Company::factory()->for($this->workspace)->create(['name' => 'Silent Partners Ltd']);
    $unrelated = Company::factory()->for($this->workspace)->create(['name' => 'Unrelated Ltd']);

    Activity::withoutGlobalScopes()->delete();

    seedCustomFieldRow($this, $silent, (string) Str::uuid(), 'Priority', 'Low', 'High');
    seedCustomFieldRow($this, $unrelated, (string) Str::uuid(), 'Priority', 'Low', 'High');

    livewire(ActivityLog::class)
        ->searchTable('silent')
        ->assertSee('Silent Partners Ltd')
        ->assertDontSee('Unrelated Ltd');
});

test('a long rich editor body does not ship whole into every row title', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Long Copy Co']);
    $body = str_repeat('a renewal note that keeps going. ', 200);

    Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_field_changes',
        'event' => 'custom_field_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_field_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => null, 'label' => '—'],
            'new' => ['value' => '<p>'.$body.'</p>', 'label' => '<p>'.$body.'</p>'],
        ]]],
    ]);

    $html = livewire(ActivityLog::class)->assertOk()->html();

    preg_match('/<span title="([^"]*)"/', $html, $matches);

    expect($matches[1] ?? '')
        ->toContain('Description')
        ->and(mb_strlen($body))->toBeGreaterThan(6000)
        ->and(mb_strlen($matches[1] ?? ''))->toBeLessThan(300);
});

function auditedCustomField(object $context, string $name, string $type, CustomFieldSettingsData $settings = new CustomFieldSettingsData): CustomField
{
    $section = CustomFieldSection::query()->create([
        'tenant_id' => $context->workspace->getKey(),
        'entity_type' => 'opportunity',
        'code' => 'audit_'.Str::random(6),
        'name' => 'Audit',
        'type' => 'section',
        'sort_order' => 0,
        'active' => true,
    ]);

    $field = CustomField::query()->create([
        'tenant_id' => $context->workspace->getKey(),
        'custom_field_section_id' => $section->getKey(),
        'entity_type' => 'opportunity',
        'code' => Str::snake($name).'_'.Str::random(4),
        'name' => $name,
        'type' => $type,
        'sort_order' => 1,
        'active' => true,
        'validation_rules' => [],
        'settings' => $settings,
    ]);

    Activity::withoutGlobalScopes()->delete();

    return $field;
}

test('a custom field settings change reads one line per setting', function (): void {
    $field = auditedCustomField($this, 'Budget', 'currency', new CustomFieldSettingsData(additional: [
        'currency_code' => 'USD',
        'display_type' => 'symbol',
        'decimal_places' => 2,
    ]));

    $settings = $field->settings;
    $settings->additional = [...$settings->additional, 'decimal_places' => 0];
    $field->update(['settings' => $settings]);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Budget')
        ->assertSee(__('workspaces.activity.types.custom_field'))
        ->assertSee(__('custom-fields::custom-fields.currency.decimal_places'))
        ->assertDontSee('currency_code');
});

test('a deactivated custom field still reads by its name', function (): void {
    $field = auditedCustomField($this, 'Churn reason', 'text');

    $field->update(['active' => false]);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Churn reason');
});

test('each row names the channel it came through', function (): void {
    $typed = Company::factory()->for($this->workspace)->create(['name' => 'Typed In Co']);
    $posted = CurrentSource::during(CreationSource::API, fn (): Company => Company::factory()->for($this->workspace)->create(['name' => 'Posted Co']));

    livewire(ActivityLog::class)
        ->assertTableColumnStateSet('source', CreationSource::WEB, Activity::withoutGlobalScopes()->where('subject_id', $typed->getKey())->sole())
        ->assertTableColumnStateSet('source', CreationSource::API, Activity::withoutGlobalScopes()->where('subject_id', $posted->getKey())->sole());
});

test('a row with no source, or one this build does not know, shows none', function (): void {
    $legacy = Company::factory()->for($this->workspace)->create(['name' => 'Legacy Co']);
    $unknown = Company::factory()->for($this->workspace)->create(['name' => 'Unknown Co']);

    $legacyRow = Activity::withoutGlobalScopes()->where('subject_id', $legacy->getKey())->sole();
    $unknownRow = Activity::withoutGlobalScopes()->where('subject_id', $unknown->getKey())->sole();
    $legacyRow->update(['properties' => []]);
    $unknownRow->update(['properties' => ['source' => 'fax']]);

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSee('Legacy Co')
        ->assertTableColumnStateSet('source', null, $legacyRow)
        ->assertTableColumnStateSet('source', null, $unknownRow);
});

test('it filters down to one channel', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Typed In Co']);
    CurrentSource::during(CreationSource::API, fn (): Company => Company::factory()->for($this->workspace)->create(['name' => 'Posted Co']));

    livewire(ActivityLog::class)
        ->filterTable('source', CreationSource::API->value)
        ->assertSee('Posted Co')
        ->assertDontSee('Typed In Co');
});

test('every source badge color resolves to real shade classes in the app panel', function (): void {
    $this->get(ActivityLog::getUrl(tenant: $this->workspace))->assertSuccessful();

    foreach (CreationSource::cases() as $source) {
        $classes = FilamentColor::getComponentClasses(BadgeComponent::class, $source->getColor());

        if ($source->getColor() === 'gray') {
            expect($classes)->toBe([]);

            continue;
        }

        expect(array_filter($classes, fn (string $class): bool => str_starts_with($class, 'fi-text-color-')))
            ->not->toBeEmpty();
    }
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

    livewire(ActivityLog::class)
        ->assertOk()
        ->assertSeeInOrder(['Owned Co', __('filament/resources/company.fields.account_owner_id.label'), 'Ada Owner', 'Bea Seller']);
});

test('a single change too long to read inline opens whole in the slide-over', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Long Note Co']);
    $body = '<p>'.str_repeat('a renewal note that keeps going. ', 200).'</p><p>closing words</p>';

    $activity = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_field_changes',
        'event' => 'custom_field_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_field_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => '<p>Draft</p>', 'label' => '<p>Draft</p>'],
            'new' => ['value' => $body, 'label' => $body],
        ]]],
    ]);

    $component = livewire(ActivityLog::class)
        ->assertOk()
        ->assertDontSee('closing words')
        ->assertSee(__('workspaces.activity.changes_modal.trigger_full'))
        ->mountAction(TestAction::make('viewChanges')->table($activity));

    expect(slideOverChanges($component))
        ->toContain('Draft')
        ->toContain("going.\nclosing words")
        ->not->toContain('<p>');
});

test('a long plain text change keeps its line breaks in the slide-over', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Plain Note Co']);
    $body = str_repeat("a renewal line that keeps going\n", 10)."\nclosing words";

    $activity = Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_field_changes',
        'event' => 'custom_field_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'properties' => ['custom_field_changes' => [[
            'code' => 'summary',
            'label' => 'Summary',
            'type' => 'textarea',
            'old' => ['value' => 'Draft', 'label' => 'Draft'],
            'new' => ['value' => $body, 'label' => $body],
        ]]],
    ]);

    $component = livewire(ActivityLog::class)
        ->assertOk()
        ->mountAction(TestAction::make('viewChanges')->table($activity));

    expect(slideOverChanges($component))->toContain("keeps going\nclosing words");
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

    livewire(ActivityLog::class)
        ->assertCanSeeTableRecords([$deletion])
        ->assertCanNotSeeTableRecords([$decision]);
});
