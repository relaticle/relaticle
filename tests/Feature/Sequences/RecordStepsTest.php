<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Sequences\Actions\ApplyRecordStep;
use Relaticle\Sequences\Actions\ConfirmRecordChange;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\RunDueStep;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\RecordChangesQuery;
use Relaticle\Sequences\Queries\StageOptionsQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(ApplyRecordStep::class, ConfirmRecordChange::class, RecordChangesQuery::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 09:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->as = function (User $user): User {
        auth()->forgetGuards();
        $this->actingAs($user);
        Filament::setTenant($this->workspace);

        return $user;
    };
    ($this->as)($this->owner);
    resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Quote', 'type' => 'number', 'entity_type' => 'opportunity']);
    resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Renewal note', 'type' => 'text', 'entity_type' => 'opportunity']);
    $this->person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    $this->opportunity = fn (string $name, array $attributes = ['quote' => 100]): Opportunity => Opportunity::factory()->for($this->workspace)
        ->create(['name' => $name, 'contact_id' => $this->person->id, 'custom_attributes' => $attributes]);
    $this->renewal = ($this->opportunity)('Northwind renewal');
    $this->change = (string) Str::ulid();
    $this->note = (string) Str::ulid();
    $this->last = (string) Str::ulid();
    $this->raise = fn (array $changes = ['custom_attributes' => ['quote' => 150]]): array => [
        'id' => $this->change, 'kind' => 'update', 'title' => 'Raise the quote', 'entity' => 'opportunity', 'changes' => $changes,
    ];
    $this->log = fn (string $body = '<p>Followed up on {{record.name}}.</p>'): array => [
        'id' => $this->note, 'kind' => 'note', 'title' => 'Log the follow-up', 'body' => $body,
    ];
    $this->check = ['id' => $this->last, 'kind' => 'task', 'title' => 'Check the answer', 'gap' => 2];
    $this->publish = function (array $steps): Sequence {
        $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => $steps], 0);
        resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);

        return $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    };
    $this->editor = fn (): Testable => livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id]);
    $this->activate = function (): Testable {
        $editor = ($this->editor)();

        return $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
    };
    $this->enroll = function (Opportunity $opportunity, ?User $owner = null): Enrollment {
        $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$opportunity->id => 'opportunity']);
        if ($owner instanceof User) {
            $dialog->set("rows.$opportunity->id.ownerId", $owner->id);
        }
        $dialog->call('start')->assertHasNoErrors();

        return Enrollment::query()->where('target_id', $opportunity->id)->sole();
    };
    $this->ready = function (array $steps, ?Opportunity $opportunity = null): Enrollment {
        ($this->publish)($steps);
        ($this->activate)();

        return ($this->enroll)($opportunity ?? $this->renewal);
    };
    $this->due = fn () => $this->artisan('sequences:run-due')->assertSuccessful();
    $this->quote = fn (Opportunity $opportunity): mixed => DB::table('custom_attribute_values')
        ->join('custom_attributes', 'custom_attributes.id', '=', 'custom_attribute_values.custom_attribute_id')
        ->where('custom_attributes.code', 'quote')->where('entity_id', $opportunity->id)->value('custom_attribute_values.integer_value');
    $this->panel = fn (Enrollment $row): Testable => livewire(Recipients::class, ['sequenceId' => $row->sequence_id, 'enrollment' => $row->id]);
    $this->run = fn (Enrollment $row): object => DB::table('sequence_runs')->where('id', $row->run_id)->first();
    $this->events = fn (Enrollment $row): array => DB::table('sequence_run_events')->where('run_id', $row->run_id)->orderBy('id')->pluck('reason')->all();
    $this->review = function (Enrollment $row): array {
        $field = ($this->panel)($row)->viewData('progress')['change']['fields'][0];

        return array_map(static fn (string $side): int => (int) $field[$side]['value'], ['enrolled', 'current', 'proposed']);
    };
    $this->field = fn (string $name, string $type, array $options = [], array $settings = []): CustomAttribute => resolve(CreateCustomAttribute::class)->execute($this->owner, array_filter([
        'name' => $name, 'type' => $type, 'entity_type' => 'opportunity', 'settings' => $settings,
        'options' => array_map(static fn (string $option): array => ['name' => $option], $options),
    ]))->load('options');
    $this->stored = function (Opportunity $opportunity, string $code): mixed {
        $value = $opportunity->refresh()->load('customAttributeValues.customAttribute')->customAttributeValues->firstWhere('customAttribute.code', $code)?->getValue();

        return match (true) {
            $value instanceof Collection => $value->all(),
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i'),
            default => $value,
        };
    };
    $this->member = function (WorkspaceRole $role, string $name): User {
        $member = User::factory()->create(['name' => $name, 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
        $this->workspace->users()->attach($member, ['role' => $role->value]);

        return $member;
    };
});

it('does not overwrite a later quote', function (): void {
    $renamed = ($this->opportunity)('Northwind expansion');
    $held = ($this->ready)([($this->raise)(), $this->check]);
    $free = ($this->enroll)($renamed);

    $this->renewal->update(['custom_attributes' => ['quote' => 120]]);
    $renamed->update(['name' => 'Northwind expansion 2027']);
    ($this->due)();

    $review = ($this->review)($held);
    expect($review)->toBe([100, 120, 150])
        ->and(($this->quote)($this->renewal))->toEqual(120)
        ->and(($this->run)($held)->state)->toBe('failed')
        ->and($held->refresh()->automationHold())->toBe('change_conflict')
        ->and(($this->quote)($renamed))->toEqual(150)
        ->and(($this->run)($free)->step_id)->toBe($this->last)
        ->and(($this->events)($free))->toContain('record_changed');
});

it('keeps the run that moved the opportunity to an exit stage and ends the other run that follows it', function (): void {
    $won = (string) array_flip(resolve(StageOptionsQuery::class)->names($this->workspace))['Closed Won'];
    $runs = array_map(function (array $steps) use ($won): Enrollment {
        $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => $steps[0]['title'], 'exit_stages' => [$won], 'steps' => $steps], 0);
        resolve(PublishSequence::class)->execute($this->owner, $sequence, 1);
        $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $sequence, 2, true);
        if ($steps[0]['kind'] === 'update') {
            ($this->activate)();
        }
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity'], versionId: $this->sequence->published_version_id)
            ->call('start')->assertHasNoErrors();

        return Enrollment::query()->where('sequence_id', $sequence->id)->sole();
    }, [[$this->check], [($this->raise)(['custom_attributes' => ['stage' => $won]]), [...$this->check, 'id' => (string) Str::ulid()]]]);

    ($this->due)();

    expect(($this->events)($runs[1]))->toContain('record_changed')->not->toContain('stage_reached')
        ->and($runs[1]->refresh()->ended_at)->toBeNull()
        ->and(($this->events)($runs[0]))->toContain('stage_reached')
        ->and($runs[0]->refresh()->ended_at)->not->toBeNull();

    $this->renewal->update(['custom_attributes' => ['stage' => (string) array_flip(resolve(StageOptionsQuery::class)->names($this->workspace))['Prospecting']]]);
    $this->renewal->update(['custom_attributes' => ['stage' => $won]]);
    expect($runs[1]->refresh()->ended_at)->not->toBeNull();
});

it('holds a text value that was corrected to another spelling of the same number', function (): void {
    $this->renewal->update(['custom_attributes' => ['renewal_note' => '2134']]);
    $row = ($this->ready)([($this->raise)(['custom_attributes' => ['renewal_note' => '90210']]), $this->check]);

    $this->renewal->update(['custom_attributes' => ['renewal_note' => '02134']]);
    ($this->due)();

    $field = ($this->panel)($row)->viewData('progress')['change']['fields'][0];
    expect($row->refresh()->automationHold())->toBe('change_conflict')
        ->and(($this->stored)($this->renewal, 'renewal_note'))->toBe('02134')
        ->and([$field['enrolled']['text'], $field['current']['text'], $field['proposed']['text']])->toBe(['2134', '02134', '90210'])
        ->and(($this->events)($row))->not->toContain('record_changed');
});

it('writes a text value that differs from the current one only as text', function (string $current, string $proposed): void {
    $this->renewal->update(['name' => $current, 'custom_attributes' => ['renewal_note' => $current]]);
    $row = ($this->ready)([($this->raise)(['name' => $proposed, 'custom_attributes' => ['renewal_note' => $proposed]]), $this->check]);

    ($this->due)();

    expect(($this->events)($row))->toContain('record_changed')->not->toContain('record_unchanged')
        ->and(($this->stored)($this->renewal, 'renewal_note'))->toBe($proposed)
        ->and($this->renewal->refresh()->name)->toBe($proposed);
})->with([
    'a leading zero' => ['2134', '02134'],
    'a trailing zero' => ['1.5', '1.50'],
    'an exponent' => ['1000', '1e3'],
]);

it('compares each kind of field by its own type', function (string $type, array $options, mixed $enrolled, mixed $later, mixed $proposed): void {
    $several = $options === [] && is_array($enrolled) ? ['allow_multiple' => true, 'max_values' => 3] : [];
    $ids = ($this->field)('Probe', $type, $options, $several)->options->pluck('id', 'name');
    $input = static fn (mixed $value): mixed => match (true) {
        is_array($value) => array_map(static fn (string $name): string => (string) $ids->get($name, $name), $value),
        is_string($value) && $ids->has($value) => (string) $ids[$value],
        default => $value,
    };
    $kept = static fn (mixed $value): mixed => in_array($type, ['date', 'date-time'], true) ? Date::parse($value)->utc()->format('Y-m-d H:i') : $input($value);
    $make = fn (string $name): Opportunity => ($this->opportunity)($name, $enrolled === null ? [] : ['probe' => $input($enrolled)]);
    [$untouched, $edited, $already] = [$make('Harborline renewal'), $make('Juniper renewal'), $make('Kestrel renewal')];
    $free = ($this->ready)([($this->raise)(['custom_attributes' => ['probe' => $input($proposed)]]), $this->check], $untouched);
    $held = ($this->enroll)($edited);
    $done = ($this->enroll)($already);

    $edited->update(['custom_attributes' => ['probe' => $input($later)]]);
    $already->update(['custom_attributes' => ['probe' => $input($proposed)]]);
    ($this->due)();

    expect(($this->events)($free))->toContain('record_changed')
        ->and(($this->stored)($untouched, 'probe'))->toEqual($kept($proposed))
        ->and($held->refresh()->automationHold())->toBe('change_conflict')
        ->and(($this->stored)($edited, 'probe'))->toEqual($kept($later))
        ->and(($this->events)($done))->toContain('record_unchanged')->not->toContain('record_changed')
        ->and(($this->stored)($already, 'probe'))->toEqual($kept($proposed));
})->with([
    'a select' => ['select', ['Gold', 'Silver', 'Bronze'], 'Gold', 'Silver', 'Bronze'],
    'a multi-choice' => ['multi-select', ['North', 'South', 'East'], ['North'], ['South', 'North'], ['East']],
    'a toggle' => ['toggle', [], null, true, false],
    'a date' => ['date', [], '2027-03-01', '2027-04-01', '2027-05-01'],
    'a date and time' => ['date-time', [], '2027-03-01 10:00:00', '2027-03-01 11:00:00', '2027-03-02T09:00:00+00:00'],
    'a link that reads like a number' => ['text', [], '0044', '44', '0045'],
    'emails, where the first is the primary one' => ['email', [], ['ada@harborline.test', 'bo@harborline.test'], ['bo@harborline.test', 'ada@harborline.test'], ['cy@harborline.test']],
    'phone numbers in their order' => ['phone', [], ['+14155550100', '+14155550101'], ['+14155550101', '+14155550100'], ['+14155550102']],
]);

it('writes a list in a new order when its order carries meaning', function (): void {
    ($this->field)('Probe', 'email', [], ['allow_multiple' => true, 'max_values' => 3]);
    $record = ($this->opportunity)('Harborline renewal', ['probe' => ['ada@harborline.test', 'bo@harborline.test']]);
    $row = ($this->ready)([($this->raise)(['custom_attributes' => ['probe' => ['bo@harborline.test', 'ada@harborline.test']]]), $this->check], $record);

    ($this->due)();

    expect(($this->events)($row))->toContain('record_changed')->not->toContain('record_unchanged')
        ->and(($this->stored)($record, 'probe'))->toEqual(['bo@harborline.test', 'ada@harborline.test']);
});

it('does not hold a multi-choice value that was saved again in another order', function (): void {
    $ids = ($this->field)('Regions', 'multi-select', ['North', 'South', 'East'])->options->pluck('id', 'name');
    $record = ($this->opportunity)('Harborline renewal', ['regions' => [$ids['North'], $ids['South']]]);
    $row = ($this->ready)([($this->raise)(['custom_attributes' => ['regions' => [$ids['East']]]]), $this->check], $record);

    $record->update(['custom_attributes' => ['regions' => [$ids['South'], $ids['North']]]]);
    ($this->due)();

    expect(($this->events)($row))->toContain('record_changed')
        ->and(($this->stored)($record, 'regions'))->toEqual([$ids['East']]);
});

it('does not hold a value that the record form saved again without a change', function (string $type, mixed $enrolled, mixed $proposed): void {
    ($this->field)('Probe', $type);
    $record = ($this->opportunity)('Harborline renewal', $enrolled === null ? [] : ['probe' => $enrolled]);
    $row = ($this->ready)([($this->raise)(['custom_attributes' => ['probe' => $proposed]]), $this->check], $record);

    livewire(ViewOpportunity::class, ['record' => $record->getKey()])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: ['name' => 'Harborline renewal'])
        ->assertHasNoActionErrors();
    ($this->due)();

    expect($row->refresh()->automationHold())->toBeNull()
        ->and(($this->events)($row))->toContain('record_changed')
        ->and(($this->stored)($record, 'probe'))->toEqual($proposed);
})->with([
    'a toggle that was never set' => ['toggle', null, true],
    'rich text' => ['rich-editor', '<p>Call back in <strong>March</strong>.</p><ul><li>Bring the offer</li></ul>', '<p>Called.</p>'],
]);

it('applies a change when the value is still the enrolled one, and stores a clear as a change', function (): void {
    $this->renewal->update(['custom_attributes' => ['renewal_note' => 'Call back in March']]);
    $row = ($this->ready)([($this->raise)(['name' => 'Northwind renewal 2027', 'custom_attributes' => ['quote' => 150, 'renewal_note' => null]]), $this->check]);
    expect($row->field_values)->toHaveKeys(['name', 'custom_attributes.quote', 'custom_attributes.renewal_note']);

    ($this->due)();

    $event = DB::table('sequence_run_events')->where('run_id', $row->run_id)->where('reason', 'record_changed')->sole();
    expect(($this->quote)($this->renewal))->toEqual(150)
        ->and($this->renewal->refresh()->name)->toBe('Northwind renewal 2027')
        ->and(DB::table('custom_attribute_values')->where('entity_id', $this->renewal->id)->where('text_value', 'Call back in March')->exists())->toBeFalse()
        ->and($event->event_key)->toBe("effect:$this->change")
        ->and($event->detail)->toContain('Renewal note')
        ->and(($this->run)($row)->step_id)->toBe($this->last)
        ->and($row->refresh()->field_values['custom_attributes.renewal_note']['value'])->toBeNull();
});

it('records the step as done and writes nothing when the value is already the proposed one', function (): void {
    $row = ($this->ready)([($this->raise)(), $this->check]);
    $this->renewal->update(['custom_attributes' => ['quote' => 150]]);
    $stamp = DB::table('opportunities')->where('id', $this->renewal->id)->value('updated_at');
    $this->travel(1)->hours();

    ($this->due)();

    expect(($this->events)($row))->toContain('record_unchanged')->not->toContain('record_changed')
        ->and(($this->run)($row)->step_id)->toBe($this->last)
        ->and(DB::table('opportunities')->where('id', $this->renewal->id)->value('updated_at'))->toBe($stamp)
        ->and(($this->quote)($this->renewal))->toEqual(150);
});

it('binds a confirmation to the values it showed and refuses it after the value changed again', function (): void {
    $row = ($this->ready)([($this->raise)(), $this->check]);
    $this->renewal->update(['custom_attributes' => ['quote' => 120]]);
    ($this->due)();
    $seen = ($this->panel)($row)->viewData('progress')['change']['seen'];

    $this->renewal->update(['custom_attributes' => ['quote' => 130]]);
    $refused = ($this->panel)($row)->call('confirmChange', $row->id, $this->change, $seen)->assertHasErrors('change');
    expect(($this->quote)($this->renewal))->toEqual(130)
        ->and(($this->run)($row)->state)->toBe('failed')
        ->and(($this->review)($row))->toBe([100, 130, 150])
        ->and($refused->viewData('progress')['change']['seen'])->not->toBe($seen);

    $fresh = ($this->panel)($row)->viewData('progress')['change']['seen'];
    ($this->panel)($row)->call('confirmChange', $row->id, $this->change, $fresh)->assertHasNoErrors();
    ($this->panel)($row)->call('confirmChange', $row->id, $this->change, $fresh);

    expect(($this->quote)($this->renewal))->toEqual(150)
        ->and(($this->run)($row)->step_id)->toBe($this->last)
        ->and(array_count_values(($this->events)($row))['record_changed'])->toBe(1)
        ->and(($this->events)($row))->toContain('change_confirmed');
});

it('lets only the owner confirm a held change, and only in the app', function (): void {
    $row = ($this->ready)([($this->raise)(), $this->check]);
    $this->renewal->update(['custom_attributes' => ['quote' => 120]]);
    ($this->due)();
    $seen = ($this->panel)($row)->viewData('progress')['change']['seen'];
    $confirm = fn () => resolve(ConfirmRecordChange::class)->execute(auth()->user(), $row, $this->change, $seen);

    foreach ([CreationSource::API, CreationSource::MCP, CreationSource::CHAT] as $source) {
        expect(fn () => CurrentSource::during($source, $confirm))->toThrow(HttpException::class);
    }
    ($this->as)(($this->member)(WorkspaceRole::Admin, 'Ada Admin'));
    expect($confirm)->toThrow(HttpException::class)
        ->and(($this->panel)($row)->viewData('progress')['change']['canConfirm'])->toBeFalse()
        ->and(($this->quote)($this->renewal))->toEqual(120);
});

it('skips a held change without writing it', function (): void {
    $row = ($this->ready)([($this->raise)(), $this->check]);
    $this->renewal->update(['custom_attributes' => ['quote' => 120]]);
    ($this->due)();

    livewire(StepControls::class, ['enrollmentId' => $row->id])->call('apply', 'skipped')->assertHasNoErrors();

    expect(($this->quote)($this->renewal))->toEqual(120)
        ->and(($this->run)($row)->step_id)->toBe($this->last)
        ->and(($this->events)($row))->not->toContain('record_changed');
});

it('holds the run and writes nothing when a value can no longer be written', function (Closure $retire): void {
    $field = ($this->field)('Tier', 'select', ['Gold', 'Bronze']);
    $ids = $field->options->pluck('id', 'name');
    $record = ($this->opportunity)('Harborline renewal', ['tier' => (string) $ids['Gold']]);
    $row = ($this->ready)([($this->raise)(['custom_attributes' => ['tier' => (string) $ids['Bronze']]]), $this->check], $record);
    $values = fn (): array => DB::table('custom_attribute_values')->where('entity_id', $record->id)->where('custom_attribute_id', $field->id)->get()->all();
    $before = $values();

    $retire($field);
    ($this->due)();

    expect($row->refresh()->automationHold())->toBe('step')
        ->and($values())->toEqual($before)
        ->and(($this->events)($row))->not->toContain('record_changed', 'record_unchanged')
        ->and(($this->run)($row)->step_id)->toBe($this->change);
    ($this->panel)($row)->assertDontSeeHtml('data-open-settings');
})->with([
    'its option was deleted' => [fn (CustomAttribute $field) => $field->options->firstWhere('name', 'Bronze')->delete()],
    'its field became read-only' => [fn (CustomAttribute $field) => $field->forceFill(['settings' => [...$field->settings->toArray(), 'read_only' => true]])->save()],
    'its field was turned off' => [fn (CustomAttribute $field) => $field->forceFill(['active' => false])->save()],
]);

it('names a field that was turned off to an editor and to a reader', function (): void {
    $field = ($this->field)('Tier', 'select', ['Gold', 'Bronze']);
    ($this->publish)([($this->raise)(['custom_attributes' => ['quote' => 150, 'tier' => (string) $field->options->firstWhere('name', 'Bronze')->id]])]);
    $field->forceFill(['active' => false])->save();

    ($this->editor)()->assertSeeText('tier: '.__('sequences::record.field_gone'));
    $this->sequence->update(['access' => SequenceAccess::View]);
    ($this->as)(($this->member)(WorkspaceRole::Member, 'Mia Member'));
    livewire(EditSequence::class, ['sequenceId' => $this->sequence->id])->assertSeeText('tier: '.__('sequences::record.field_gone'));
});

it('lets a record step that can no longer run be skipped', function (): void {
    $field = ($this->field)('Tier', 'select', ['Gold', 'Bronze']);
    $bronze = $field->options->firstWhere('name', 'Bronze');
    $row = ($this->ready)([($this->raise)(['custom_attributes' => ['tier' => (string) $bronze->id]]), $this->check]);
    $bronze->delete();
    ($this->due)();

    $run = sequenceSurface($this, $this->owner, 'rest')('ListSequenceRuns', []);
    ($this->as)($this->owner);
    $controls = livewire(StepControls::class, ['enrollmentId' => $row->id]);
    expect($run['automation_hold'])->toMatchArray(['reason' => 'step', 'recovery' => 'skip_or_stop'])
        ->and($run['outcomes'])->toBe(['skipped'])
        ->and($controls->viewData('canSkip'))->toBeTrue();

    $controls->call('apply', 'skipped')->assertHasNoErrors();

    expect(($this->run)($row)->step_id)->toBe($this->last)
        ->and(($this->events)($row))->toContain('skipped')->not->toContain('record_changed');
});

it('holds with the step reason when the write refuses a value', function (array $step, string $model): void {
    $row = ($this->ready)([$step, $this->check]);
    $model::saving(fn () => throw ValidationException::withMessages(['value' => 'This value is not accepted.']));

    ($this->due)();

    expect($row->refresh()->automationHold())->toBe('step')
        ->and($row->blockReason())->not->toBe('access')
        ->and(Note::query()->count())->toBe(0)
        ->and(($this->quote)($this->renewal))->toEqual(100);
})->with([
    'a note' => [fn (): array => ($this->log)(), Note::class],
    'a change' => [fn (): array => ($this->raise)(), Opportunity::class],
]);

it('rolls the write back with its event when the step fails after the write', function (array $step): void {
    $row = ($this->ready)([$step, $this->check]);
    $fails = true;
    RunEvent::created(function (RunEvent $event) use (&$fails): void {
        throw_if($fails && in_array($event->reason, ['note_added', 'record_changed'], true), RuntimeException::class, 'The step failed after the write.');
    });

    ($this->due)();

    expect(Note::query()->count())->toBe(0)
        ->and(($this->quote)($this->renewal))->toEqual(100)
        ->and(($this->events)($row))->not->toContain('note_added', 'record_changed')
        ->and(DB::table('sequence_run_events')->where('run_id', $row->run_id)->where('event_key', 'like', 'effect:%')->count())->toBe(0)
        ->and(DB::table('activity_log')->where('subject_id', $this->renewal->id)->where('properties->source', CreationSource::SEQUENCE->value)->count())->toBe(0)
        ->and(($this->run)($row)->step_id)->toBe($step['id']);

    $fails = false;
    DB::table('sequence_runs')->where('id', $row->run_id)->update(['state' => 'waiting', 'wake_at' => now(), 'expected_event' => null]);
    ($this->due)();

    expect(DB::table('sequence_run_events')->where('run_id', $row->run_id)->where('event_key', 'like', 'effect:%')->count())->toBe(1)
        ->and([Note::query()->count(), (int) ($this->quote)($this->renewal)])->toBe($step['kind'] === 'note' ? [1, 100] : [0, 150])
        ->and(($this->run)($row)->step_id)->toBe($this->last);
})->with(['note' => fn (): array => ($this->log)(), 'change' => fn (): array => ($this->raise)()]);

it('reads the result of a record step in a later step', function (): void {
    $after = (string) Str::ulid();
    $summary = ['id' => $after, 'kind' => 'note', 'title' => 'Log the results', 'gap' => 1,
        'body' => "<p>Note: {{step.$this->note.result}} on {{step.$this->note.date}}. Change: {{step.$this->change.result}}.</p>"];
    $row = ($this->ready)([($this->log)(), [...($this->raise)(), 'gap' => 1], $summary, $this->check]);

    ($this->due)();
    $this->travelTo('2027-01-05 09:00:00');
    ($this->due)();
    $this->travelTo('2027-01-06 09:00:00');
    ($this->due)();

    $body = (string) Note::query()->where('title', 'Log the results')->sole()->customAttributeValues->firstWhere('customAttribute.code', 'body')?->getValue();
    expect($row->refresh()->blockReason())->toBeNull()
        ->and(($this->run)($row)->step_id)->toBe($this->last)
        ->and($body)->toContain('Note: '.__('sequences::progress.note_added').' on Jan 4, 2027', 'Change: '.__('sequences::progress.record_changed'));
});

it('keeps the values of a held change from a member who cannot view the record', function (): void {
    $row = ($this->ready)([($this->raise)(), $this->check]);
    $this->renewal->update(['custom_attributes' => ['quote' => 120]]);
    ($this->due)();
    Gate::before(static fn (User $user, string $ability, array $arguments): ?bool => $ability === 'view' && ($arguments[0] ?? null) instanceof Opportunity ? false : null);

    $run = sequenceSurface($this, $this->owner, 'rest')('ListSequenceRuns', []);
    ($this->as)($this->owner);

    expect($run['automation_hold']['reason'])->toBe('change_conflict')
        ->and($run['change'])->toBeNull()
        ->and(($this->panel)($row)->viewData('progress')['change'])->toBeNull();
});

it('adds one note however often the step is run again', function (): void {
    $row = ($this->ready)([($this->log)(), $this->check]);
    $first = ($this->run)($row);

    ($this->due)();
    ($this->due)();
    resolve(RunDueStep::class)->execute($this->workspace->id, $row->run_id, $this->note);
    DB::table('sequence_runs')->where('id', $row->run_id)->update(['step_id' => $this->note, 'state' => 'waiting', 'wake_at' => $first->wake_at, 'expected_event' => null]);
    ($this->due)();

    $note = Note::query()->sole();
    expect($note->title)->toBe('Log the follow-up')
        ->and($note->creation_source)->toBe(CreationSource::SEQUENCE)
        ->and($note->creator_id)->toBe($this->owner->id)
        ->and($note->opportunities()->pluck('opportunities.id')->all())->toBe([$this->renewal->id])
        ->and((string) $note->customAttributeValues->firstWhere('customAttribute.code', 'body')?->getValue())->toContain('Followed up on Northwind renewal.')
        ->and(array_count_values(($this->events)($row))['note_added'])->toBe(1)
        ->and(($this->run)($row)->step_id)->toBe($this->last)
        ->and(Task::query()->count())->toBe(0);
});

it('marks a change a step made with the sequence source', function (): void {
    ($this->ready)([($this->raise)(), $this->check]);
    ($this->due)();

    expect(DB::table('activity_log')->where('subject_id', $this->renewal->id)->latest('id')->value(DB::raw("properties::jsonb ->> 'source'")))->toBe(CreationSource::SEQUENCE->value)
        ->and(CreationSource::automated())->toContain(CreationSource::SEQUENCE);
});

it('holds the run with the access reason when the owner lost write access', function (array $step): void {
    $owner = ($this->member)(WorkspaceRole::Member, 'Mia Member');
    ($this->publish)([$step, $this->check]);
    ($this->activate)();
    $row = ($this->enroll)($this->renewal, $owner);
    $this->workspace->users()->updateExistingPivot($owner->id, ['role' => WorkspaceRole::Viewer->value]);

    ($this->due)();

    expect($row->refresh()->blockReason())->toBe('access')
        ->and(Note::query()->count())->toBe(0)
        ->and(($this->quote)($this->renewal))->toEqual(100)
        ->and(($this->events)($row))->not->toContain('note_added', 'record_changed');
})->with(['note' => fn (): array => ($this->log)(), 'change' => fn (): array => ($this->raise)()]);

it('holds a record step once the approval of its version is revoked', function (): void {
    $row = ($this->ready)([($this->log)(), ($this->raise)() + ['gap' => 1], $this->check]);
    $editor = ($this->editor)();
    $editor->call('revokePlan', $editor->viewData('authority')['approval']['id'])->assertHasNoErrors();

    ($this->due)();

    expect($row->refresh()->automationHold())->toBe('plan_revoked')
        ->and(Note::query()->count())->toBe(0);
});

it('asks for a new approval when a reply no longer ends the run as the approved plan said', function (): void {
    $row = ($this->ready)([($this->log)(), $this->check]);
    Feature::for(null)->deactivate(EmailIntegration::class);
    ($this->due)();

    expect($row->refresh()->automationHold())->toBe('plan_changed')
        ->and(Note::query()->count())->toBe(0);
});

it('runs reminders, notes and changes with the email integration off', function (): void {
    $off = fn () => Feature::for(null)->deactivate(EmailIntegration::class);
    $off();
    $task = ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Prepare the offer'];
    $row = ($this->ready)([$task, [...($this->log)(), 'gap' => 1], [...($this->raise)(), 'gap' => 1]]);
    expect(($this->editor)()->viewData('authority')['state'])->toBe('active');

    ($this->due)();
    $off();
    livewire(StepControls::class, ['enrollmentId' => $row->id])->call('apply', 'completed')->assertHasNoErrors();
    $this->travelTo('2027-01-05 09:00:00');
    ($this->due)();
    $off();
    $this->travelTo('2027-01-06 09:00:00');
    ($this->due)();

    expect(($this->events)($row))->toContain('completed', 'note_added', 'record_changed')
        ->and(Note::query()->count())->toBe(1)
        ->and(($this->quote)($this->renewal))->toEqual(150)
        ->and(($this->run)($row)->state)->toBe('finished')
        ->and(DB::table('emails')->count())->toBe(0);
});

it('lists what a note and a change write in the plan terms', function (): void {
    ($this->publish)([($this->log)(), [...($this->raise)(['custom_attributes' => ['quote' => 150, 'renewal_note' => null]]), 'gap' => 1]]);
    $terms = ($this->editor)()->viewData('authority')['terms']->steps;

    expect($terms[0])->toMatchArray(['kind' => 'note', 'title' => 'Log the follow-up', 'body' => '<p>Followed up on {{record.name}}.</p>'])
        ->and($terms[1])->toMatchArray(['kind' => 'update', 'entity' => 'opportunity', 'changes' => ['custom_attributes' => ['quote' => 150, 'renewal_note' => null]]]);
    ($this->editor)()->assertSeeInOrder(['Adds a note titled', 'Followed up on', 'Changes the opportunity', 'Quote', '150', 'Renewal note', 'Cleared']);
});

it('needs a new approval when the words of a step change', function (string $field, string $text): void {
    $row = ($this->ready)([($this->log)(), $this->check]);
    $before = ($this->editor)()->viewData('authority')['digest'];
    $draft = $this->sequence->refresh()->draft->toArray();
    $draft['steps'][0][$field] = $text;
    $saved = resolve(SaveSequence::class)->execute($this->owner, $this->sequence, ['name' => $this->sequence->name, ...$draft], $this->sequence->revision);
    resolve(PublishSequence::class)->execute($this->owner, $saved, $saved->revision);
    $this->sequence->refresh();
    $after = ($this->editor)()->viewData('authority');

    expect($after['digest'])->not->toBe($before)
        ->and($after['state'])->toBe('inactive');
    $later = ($this->opportunity)('Harborline renewal');
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$later->id => 'opportunity'])->call('start');
    ($this->due)();
    expect(Enrollment::query()->where('target_id', $later->id)->count())->toBe(0)
        ->and(Note::query()->whereHas('opportunities', fn ($query) => $query->whereKey($later->id))->count())->toBe(0)
        ->and(($this->events)($row))->toContain('note_added');
})->with([
    'the body' => ['body', '<p>Wording a person has not approved yet.</p>'],
    'the title' => ['title', 'A title a person has not approved yet'],
]);

it('shows what a change step sets and clears before the record is enrolled', function (): void {
    ($this->publish)([($this->raise)(['custom_attributes' => ['quote' => 150, 'renewal_note' => null]]), $this->check]);
    ($this->activate)();

    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity']);

    expect(array_column($dialog->viewData('writes')[$this->change], 'text', 'label'))->toBe(['Quote' => '150', 'Renewal note' => null]);
    $dialog->assertSeeHtml('data-step-changes="'.$this->change.'"')->assertSee(__('sequences::record.cleared'));
});

it('refuses a change step the record cannot take', function (): void {
    $company = ['id' => $this->change, 'kind' => 'update', 'title' => 'Rename the company', 'entity' => 'company', 'changes' => ['name' => 'Northwind Ltd']];
    ($this->publish)([$company, $this->check]);
    ($this->activate)();
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity']);

    $dialog->assertSee('Step 1 changes a company')->call('start');

    expect(Enrollment::query()->count())->toBe(0)
        ->and(fn () => ($this->publish)([($this->raise)(['custom_attributes' => ['no_such_field' => 1]]), $this->check]))->toThrow(ValidationException::class)
        ->and(fn () => ($this->publish)([($this->raise)(['custom_attributes' => ['quote' => 'many']]), $this->check]))->toThrow(ValidationException::class)
        ->and(fn () => ($this->publish)([($this->raise)([]), $this->check]))->toThrow(ValidationException::class)
        ->and(fn () => ($this->publish)([($this->log)(''), $this->check]))->toThrow(ValidationException::class);
});

it('holds a note the same way it holds an email when a protected value changed', function (): void {
    $row = ($this->ready)([$this->check + ['gap' => 0], [...($this->log)('<p>The quote of {{opportunity.quote}} stands.</p>'), 'gap' => 1]]);
    DB::table('sequence_runs')->where('id', $row->run_id)->update(['step_id' => $this->note, 'wake_at' => now()]);
    $this->renewal->update(['custom_attributes' => ['quote' => 120]]);

    ($this->due)();

    expect($row->refresh()->blockReason())->toBe('review')
        ->and(Note::query()->count())->toBe(0);
});

it('saves record steps and reads a held change with its three values on every surface, and none can confirm', function (string $surface): void {
    $call = sequenceSurface($this, $this->owner, $surface);
    $steps = [Arr::except(($this->log)(), 'id'), [...Arr::except(($this->raise)(), 'id'), 'gap' => 1], Arr::except($this->check, 'id')];
    $saved = $call('SaveSequence', ['records' => [['name' => 'Renewal follow-up', 'revision' => 0, 'steps' => $steps]]]);
    $call('PublishSequence', ['records' => [['sequence_id' => $saved['id'], 'revision' => 1, 'accept_starts' => true]]]);
    $read = $call('GetSequence', ['sequence_id' => $saved['id']]);
    expect(array_column($read['published']['steps'], 'kind'))->toBe(['note', 'update', 'task'])
        ->and($read['published']['steps'][0]['mode'])->toBe('automatic')
        ->and($read['published']['steps'][1])->toMatchArray(['entity' => 'opportunity', 'changes' => ['custom_attributes' => ['quote' => 150]]])
        ->and($read['automation'])->not->toBe('tasks');

    ($this->as)($this->owner);
    $this->sequence = Sequence::query()->findOrFail($saved['id']);
    ($this->activate)();
    $row = ($this->enroll)($this->renewal);
    ($this->due)();
    $this->renewal->update(['custom_attributes' => ['quote' => 120]]);
    $this->travelTo('2027-01-05 09:00:00');
    ($this->due)();

    $run = $call('ListSequenceRuns', ['enrollment_id' => $row->id]);
    expect($run['state'])->toBe('automation_held')
        ->and($run['automation_hold'])->toMatchArray(['reason' => 'change_conflict', 'recovery' => 'confirm_change'])
        ->and($run['change'])->toBe([['field' => 'Quote', 'enrolled' => '100', 'current' => '120', 'proposed' => '150']])
        ->and($run['outcomes'])->toBe(['skipped'])
        ->and(DB::table('notes')->count())->toBe(1)
        ->and(($this->quote)($this->renewal))->toEqual(120);
})->with(['rest', 'mcp', 'chat']);

it('reads a date and time typed in a change step in the timezone of the sequence', function (): void {
    ($this->field)('Meeting at', 'date-time');
    $edited = ($this->opportunity)('Harborline renewal', ['meeting_at' => '2027-02-01 12:00:00']);
    ($this->publish)([$this->check]);
    $editor = ($this->editor)()->set('settings.timezone', 'America/New_York')->call('addStep', 'update', 0);
    $update = $editor->get('order')[0];
    $editor->call('setEntity', $update, 'opportunity')->call('setChange', $update, 'custom_attributes.meeting_at', '2027-03-02T10:00');
    $typed = [$editor->get("steps.$update.changes.custom_attributes.meeting_at"), str_contains($editor->html(), 'value="2027-03-02T10:00"')];
    $editor->call('publish')->assertHasNoErrors();
    $this->sequence->refresh();
    $saved = ($this->activate)();
    $free = ($this->enroll)($this->renewal);
    $held = ($this->enroll)($edited);
    $edited->update(['custom_attributes' => ['meeting_at' => '2027-02-01 13:30:00']]);
    $this->travelTo('2027-01-05 16:00:00');
    ($this->due)();

    $review = ($this->panel)($held)->viewData('progress')['change']['fields'][0];
    expect([
        'typed' => $typed,
        'saved' => [$this->sequence->publishedVersion->definition->steps[0]->changes['custom_attributes']['meeting_at'], str_contains($saved->html(), 'value="2027-03-02T10:00"')],
        'terms' => str_contains($saved->html(), 'Mar 2, 2027 10:00 AM'),
        'written' => ($this->stored)($this->renewal, 'meeting_at'),
        'review' => [$review['enrolled']['text'], $review['current']['text'], $review['proposed']['text']],
        'kept' => ($this->stored)($edited, 'meeting_at'),
    ])->toBe([
        'typed' => ['2027-03-02T10:00:00-05:00', true],
        'saved' => ['2027-03-02 15:00:00', true],
        'terms' => true,
        'written' => '2027-03-02 15:00',
        'review' => ['Feb 1, 2027 7:00 AM', 'Feb 1, 2027 8:30 AM', 'Mar 2, 2027 10:00 AM'],
        'kept' => '2027-02-01 13:30',
    ])->and(($this->events)($free))->toContain('record_changed');
});

it('names the fields and the options of a change step on the card the assistant shows', function (): void {
    $bronze = ($this->field)('Tier', 'select', ['Gold', 'Bronze'])->options->firstWhere('name', 'Bronze');
    $regions = ($this->field)('Regions', 'multi-select', ['North', 'South'])->options->pluck('id')->map(strval(...))->all();
    $changes = ['name' => 'Northwind renewal 2027', 'custom_attributes' => ['quote' => 150, 'tier' => (string) $bronze->id, 'regions' => $regions, 'renewal_note' => null]];
    $steps = [Arr::except(($this->raise)($changes), 'id'), Arr::except($this->check, 'id')];
    $shown = __('sequences::record.name').': Northwind renewal 2027, Quote: 150, Tier: Bronze, Regions: North, South, Renewal note: '.__('sequences::record.cleared');

    $saved = sequenceSurface($this, $this->owner, 'chat')('SaveSequence', ['records' => [['name' => 'Renewal follow-up', 'revision' => 0, 'steps' => $steps]]], [$shown]);

    expect(Sequence::query()->findOrFail($saved['id'])->draft->steps[0]->changes['custom_attributes']['tier'])->toBe((string) $bronze->id);
});

it('builds a note and a record change in the editor', function (): void {
    ($this->publish)([$this->check]);
    $editor = ($this->editor)()->call('addStep', 'update', 0)->call('addStep', 'note', 1);
    [$update, $note] = array_slice($editor->get('order'), 0, 2);

    $editor->assertSeeHtml('data-record-changes')
        ->call('setEntity', $update, 'opportunity')
        ->call('setChange', $update, 'custom_attributes.quote', '150')
        ->call('setChange', $update, 'custom_attributes.renewal_note', '')
        ->assertSeeHtml('data-change-clears')
        ->set("steps.$note.body", '<p>Logged for {{record.name}}.</p>')
        ->call('publish')->assertHasNoErrors();
    $editor->call('setChange', $update, 'custom_attributes.no_such_field', 1)->assertStatus(422);

    $steps = $this->sequence->refresh()->publishedVersion->definition->steps;
    expect($steps[0]->kind)->toBe('update')
        ->and($steps[0]->mode)->toBe('automatic')
        ->and($steps[0]->changes)->toEqual(['custom_attributes' => ['quote' => 150, 'renewal_note' => null]])
        ->and($steps[1]->body)->toBe('<p>Logged for {{record.name}}.</p>')
        ->and(($this->editor)()->viewData('authority')['state'])->toBe('inactive');
});
