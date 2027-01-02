<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\Jetstream\RemoveWorkspaceMember;
use App\Actions\Jetstream\UpdateWorkspaceMemberRole;
use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Enums\Plan;
use App\Livewire\App\AppDatabaseNotifications;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CanonicalRecordUrl;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Tools\Sequences\GetSequenceTool;
use Relaticle\Sequences\Actions\EnrollRecord;
use Relaticle\Sequences\Actions\EvaluateTrigger;
use Relaticle\Sequences\Actions\ResolveProposal;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\StopRun;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Actions\SwitchTrigger;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Listeners\CaptureEntryListener;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSuppression;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\SequencesQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(EvaluateTrigger::class, SwitchTrigger::class, ResolveProposal::class);

beforeEach(sequenceTriggerFixture());

it('turns each unclear match into a proposal that says why and starts nothing', function (): void {
    ($this->turnOn)(($this->turnOn)(($this->publish)(['entity' => 'company', 'event' => 'created'])), 'automatic');
    $none = Company::factory()->for($this->workspace)->create(['name' => 'Nobody Ltd']);
    $many = Company::factory()->for($this->workspace)->create(['name' => 'Many Ltd']);
    DB::table('sequence_signals')->delete();
    People::factory()->for($this->workspace)->count(2)->create(['company_id' => $many->id, 'custom_attributes' => ['emails' => ['team@many.test']]]);
    foreach ([$none, $many] as $company) {
        resolve(CaptureEntryListener::class)->recordSaved(tap($company, static fn (Company $company) => $company->wasRecentlyCreated = true));
    }

    expect(DB::table('sequence_proposals')->orderBy('id')->pluck('unclear', 'target_id')->all())->toBe([$none->id => 'recipient', $many->id => 'recipient'])
        ->and(($this->counts)())->toBe([2, 0, 0])
        ->and(DB::table('sequence_enrollments')->count())->toBe(0);
});

it('enrolls with the only address of the recipient when :dataset', function (string $mode): void {
    $sequence = ($this->turnOn)(($this->turnOn)(($this->publish)(($this->intoProposal)())), $mode);

    ($this->move)($this->deal, 'Proposal/Price Quote');
    if ($mode === 'review') {
        livewire(Recipients::class, ['sequenceId' => $sequence->id])->call('accept', ($this->proposal)()->id)->assertHasNoErrors();
    }

    expect(Enrollment::query()->sole()->only(['recipient_id', 'address']))->toBe(['recipient_id' => $this->person->id, 'address' => 'lee@northwind.test'])
        ->and(($this->proposal)()->state)->toBe($mode === 'automatic' ? 'started' : 'accepted');
})->with(['a trigger starts the run by itself' => 'automatic', 'a person accepts in one click' => 'review']);

it('leaves the address to a person when the recipient has :dataset', function (array $emails, array $step, ?string $unclear, int $runs): void {
    $sequence = ($this->turnOn)(($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'email', 'title' => 'Send the proposal', ...$step]])), 'automatic');
    $this->person->update(['custom_attributes' => ['emails' => $emails]]);

    ($this->move)($this->deal, 'Proposal/Price Quote');

    expect(($this->proposal)())->toMatchObject(['unclear' => $unclear, 'recipient_id' => $this->person->id, 'state' => $runs === 1 ? 'started' : 'open'])
        ->and(Enrollment::query()->pluck('address')->all())->toBe(array_fill(0, $runs, null));
})->with([
    'two addresses' => [['lee@northwind.test', 'lee@home.test'], [], 'recipient', 0],
    'no address and a draft to prepare' => [[], ['mode' => 'draft', 'subject' => 'Your proposal', 'body' => '<p>Hello</p>'], 'recipient', 0],
    'no address and a message to send' => [[], ['mode' => 'automatic', 'subject' => 'Your proposal', 'body' => '<p>Hello</p>'], 'recipient', 0],
    'no address and only a reminder' => [[], [], null, 1],
]);

it('opens the enroll dialog for a recipient with two addresses and refuses the one-click accept', function (): void {
    $sequence = ($this->turnOn)(($this->publish)(($this->intoProposal)()));
    ($this->move)($this->deal, 'Proposal/Price Quote');
    $this->person->update(['custom_attributes' => ['emails' => ['lee@northwind.test', 'lee@home.test']]]);

    livewire(Recipients::class, ['sequenceId' => $sequence->id])->call('accept', ($this->proposal)()->id)->assertHasErrors('proposal');
    DB::table('sequence_proposals')->delete();
    ($this->move)($this->deal, 'Negotiation/Review');
    ($this->move)($this->deal, 'Proposal/Price Quote');

    livewire(Recipients::class, ['sequenceId' => $sequence->id])->assertSeeHtml(['data-proposal-unclear="recipient"', 'data-enroll-proposal'])->assertDontSee('Accept and start');
    livewire(Sequences::class)->assertSee('1 needs a decision');
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->deal->id => 'opportunity'], versionId: $sequence->published_version_id)
        ->call('recipient', $this->deal->id, $this->person->id)->assertSee(['lee@northwind.test', 'lee@home.test'])->set("rows.{$this->deal->id}.address", 'lee@home.test')->call('start')->assertHasNoErrors();

    expect(Enrollment::query()->sole()->address)->toBe('lee@home.test')->and(($this->proposal)()->state)->toBe('accepted');
});

it('ends a run a trigger started when the recipient replies from the address it enrolled with', function (): void {
    ($this->turnOn)(($this->turnOn)(($this->publish)(($this->intoProposal)())), 'automatic');
    ($this->move)($this->deal, 'Proposal/Price Quote');
    $run = Enrollment::query()->sole();
    ($this->mail)('olivia@acme.test', 'lee@northwind.test');
    $this->travel(1)->hours();

    ($this->mail)('lee@northwind.test');

    expect($run->refresh()->run->state)->toBe('replied')->and($run->ended_at)->not->toBeNull();
});

it('refuses a suppressed address for a trigger exactly as by hand', function (): void {
    $sequence = ($this->turnOn)(($this->turnOn)(($this->publish)(($this->intoProposal)(), [
        ['kind' => 'email', 'title' => 'Send the proposal', 'mode' => 'automatic', 'subject' => 'Your proposal', 'body' => '<p>Hello</p>'],
    ])), 'automatic');
    resolve(SuppressAddress::class)->execute($this->workspace, 'lee@northwind.test', SequenceSuppression::UNSUBSCRIBED, 'test:suppressed');

    ($this->move)($this->deal, 'Proposal/Price Quote');
    $byHand = resolve(SequencesQuery::class)->preview($this->owner, ['sequence_id' => $sequence->id, 'source_type' => 'opportunity', 'source_id' => $this->deal->id,
        'recipient_id' => $this->person->id, 'address' => 'lee@northwind.test']);

    expect($byHand['reasons'])->toContain(__('sequences::authority.suppressed'))
        ->and(($this->proposal)()->unclear)->toBe('preview')
        ->and(($this->detail)()['reasons'])->toBe($byHand['reasons'])
        ->and(DB::table('sequence_enrollments')->count())->toBe(0);
});

it('proposes instead of starting when another sequence already runs for the recipient, and leaves the decision to its owner', function (): void {
    $running = ($this->publish)([], name: 'Already running');
    $other = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind expansion', 'contact_id' => $this->person->id]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$other->id => 'opportunity'], versionId: $running->published_version_id)
        ->call('recipient', $other->id, $this->person->id)->set("rows.$other->id.address", 'lee@northwind.test')->call('start')->assertHasNoErrors();
    $sequence = ($this->turnOn)(($this->turnOn)(($this->publish)(($this->intoProposal)())), 'automatic');

    ($this->move)($this->deal, 'Proposal/Price Quote');

    expect(($this->proposal)()->unclear)->toBe('overlap')->and(Enrollment::query()->where('sequence_id', $sequence->id)->count())->toBe(0);

    livewire(Recipients::class, ['sequenceId' => $sequence->id])->assertSee('Another sequence is already running')
        ->call('accept', ($this->proposal)()->id)->assertHasNoErrors();

    expect(Enrollment::query()->where('sequence_id', $sequence->id)->sole()->progressState())->toBe('pending')
        ->and(($this->proposal)()->state)->toBe('accepted')
        ->and(Task::query()->whereHas('opportunities', fn ($query) => $query->whereKey($this->deal->id))->count())->toBe(0);
});

it('proposes a record that already finished the sequence and starts it again only when a person accepts', function (): void {
    $sequence = ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]));
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->deal->id => 'opportunity'], versionId: $sequence->published_version_id)->call('start')->assertHasNoErrors();
    resolve(StopRun::class)->execute($this->owner, Enrollment::query()->sole(), 'Lost touch', 'stop-1');
    ($this->turnOn)($sequence, 'automatic');

    ($this->move)($this->deal, 'Proposal/Price Quote');

    expect(($this->proposal)()->unclear)->toBe('restart')->and(Enrollment::query()->count())->toBe(1);

    livewire(Recipients::class, ['sequenceId' => $sequence->id])->call('selectProposal', ($this->proposal)()->id)->assertSee('already finished this sequence')
        ->call('accept', ($this->proposal)()->id)->assertHasNoErrors();

    expect(Enrollment::query()->count())->toBe(2)->and(Enrollment::query()->whereNull('ended_at')->sole()->owner_id)->toBe($this->owner->id);
});

it('drops a record that left the filter before the match was processed, with the reason on the signal', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)(['filter' => ['name' => ['$contains' => 'Northwind']]])));
    $other = Opportunity::factory()->for($this->workspace)->create(['name' => 'Contoso pilot', 'contact_id' => $this->person->id]);

    $signals = ($this->held)(function () use ($other): void {
        ($this->move)($this->deal, 'Proposal/Price Quote');
        ($this->move)($other, 'Proposal/Price Quote');
    });
    ($this->process)([$signals[1]]);
    $this->deal->update(['name' => 'Renamed renewal']);
    ($this->process)([$signals[0]]);
    $signals = ($this->held)(fn () => ($this->move)($this->deal->refresh(), 'Negotiation/Review'));
    ($this->process)($signals);

    expect(($this->counts)())->toBe([0, 0, 0])->and(($this->outcomes)())->toBe(['dropped:filter', 'dropped:filter']);
});

it('proposes with the reason when the filter can no longer be read for the record', function (): void {
    resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Tier', 'type' => 'select', 'entity_type' => 'opportunity', 'options' => [['name' => 'Gold'], ['name' => 'Silver']]]);
    $sequence = ($this->turnOn)(($this->turnOn)(($this->publish)(($this->intoProposal)(['filter' => ['custom_attributes' => ['tier' => ['$eq' => 'Gold']]]]), [['kind' => 'task', 'title' => 'Send the proposal']])), 'automatic');
    CustomAttribute::query()->where('code', 'tier')->sole()->update(['active' => false]);

    ($this->move)($this->deal, 'Proposal/Price Quote');

    expect(($this->proposal)())->toMatchObject(['unclear' => 'filter', 'state' => 'open'])
        ->and(($this->outcomes)())->toBe(['proposed:filter'])
        ->and(DB::table('sequence_enrollments')->count())->toBe(0);
    livewire(Recipients::class, ['sequenceId' => $sequence->id])->assertSee('The entry filter could not be read for this record.');
});

it('refuses a filter that is not valid for the record type and never reads another workspace through it', function (): void {
    expect(fn () => ($this->publish)(($this->intoProposal)(['filter' => ['nonsense' => ['$eq' => 1]]])))->toThrow(ValidationException::class);

    $stranger = User::factory()->withWorkspace()->create();
    $foreign = Opportunity::factory()->for($stranger->currentWorkspace)->create(['name' => 'Northwind elsewhere']);
    $trigger = ($this->publish)(['entity' => 'opportunity', 'event' => 'created', 'filter' => ['name' => ['$contains' => 'Northwind']]])->publishedVersion->definition->trigger;

    expect($trigger->passes($this->owner, $this->deal->id))->toBeTrue()
        ->and($trigger->passes($this->owner, $foreign->id))->toBeFalse()
        ->and(fn () => $trigger->passes($this->owner->forceFill(['email_verified_at' => null]), $this->deal->id))->toThrow(HttpException::class);
});

it('gives a trigger no delivery rights: an unattended email without plan activation holds as it does by hand', function (): void {
    $sequence = ($this->turnOn)(($this->turnOn)(($this->publish)(($this->intoProposal)(), [
        ['kind' => 'email', 'title' => 'Send the proposal', 'mode' => 'automatic', 'subject' => 'Your proposal', 'body' => '<p>Hello</p>'],
    ])), 'automatic');
    expect(DB::table('sequence_plan_approvals')->count())->toBe(0);

    ($this->move)($this->deal, 'Proposal/Price Quote');
    $byHand = resolve(SequencesQuery::class)->preview($this->owner, ['sequence_id' => $sequence->id, 'source_type' => 'opportunity', 'source_id' => $this->deal->id, 'recipient_id' => $this->person->id]);

    expect($byHand['disposition'])->toBe('review')
        ->and(($this->proposal)()->unclear)->toBe('preview')
        ->and(($this->detail)()['reasons'])->toBe($byHand['reasons'])->not->toBeEmpty()
        ->and(DB::table('sequence_enrollments')->count())->toBe(0)
        ->and(($this->counts)())->toBe([1, 0, 0]);

    livewire(Recipients::class, ['sequenceId' => $sequence->id])->call('accept', ($this->proposal)()->id)->assertHasErrors('proposal');
    $editor = ($this->editor)($sequence);
    $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();

    expect(DB::table('sequence_enrollments')->count())->toBe(0)
        ->and(DB::table('sequence_trigger_switches')->whereNotNull('automatic_by')->count())->toBe(1)
        ->and(DB::table('sequence_plan_approvals')->count())->toBe(1);
});

it('never turns a trigger on by activating the plan', function (): void {
    $sequence = ($this->publish)(($this->intoProposal)(), [
        ['kind' => 'email', 'title' => 'Send the proposal', 'mode' => 'automatic', 'subject' => 'Your proposal', 'body' => '<p>Hello</p>'],
    ]);
    $editor = ($this->editor)($sequence);
    $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();

    ($this->move)($this->deal, 'Proposal/Price Quote');

    expect(DB::table('sequence_trigger_switches')->count())->toBe(0)->and(DB::table('sequence_signals')->count())->toBe(0);
});

it('starts by itself as the person who chose that, only after review was on, and only for that version', function (): void {
    $sequence = ($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]);
    ($this->editor)($sequence)->call('switchTrigger', $sequence->published_version_id, 'automatic')->assertHasErrors('trigger');
    $admin = ($this->member)('admin', 'Ada Admin');
    ($this->turnOn)($sequence);
    $this->actingAs($admin);
    ($this->turnOn)($sequence, 'automatic');
    $this->actingAs($this->owner);

    ($this->move)($this->deal, 'Proposal/Price Quote');

    $run = Enrollment::query()->sole();
    expect($run->owner_id)->toBe($admin->id)
        ->and(($this->proposal)())->toMatchObject(['state' => 'started', 'enrollment_id' => $run->id, 'resolved_by' => $admin->id])
        ->and(($this->outcomes)())->toBe(['started'])
        ->and(($this->editor)($sequence)->viewData('entry'))->toMatchArray(['state' => 'automatic', 'by' => 'Ada Admin']);

    $editor = ($this->editor)($sequence)->set('steps.'.$sequence->draft->steps[0]->id.'.title', 'Send the new proposal');
    $editor->call('publish')->assertHasNoErrors();
    $other = Opportunity::factory()->for($this->workspace)->create(['contact_id' => $this->person->id]);
    ($this->move)($other, 'Proposal/Price Quote');

    expect(($this->editor)($sequence)->viewData('entry')['state'])->toBe('off')
        ->and(Enrollment::query()->count())->toBe(1)
        ->and(DB::table('sequence_signals')->count())->toBe(1);
});

it('searches proposals by the record name', function (): void {
    $sequence = ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]));
    ($this->move)($this->deal, 'Proposal/Price Quote');

    livewire(Recipients::class, ['sequenceId' => $sequence->id])
        ->set('search', 'northwind')->assertOk()->assertSee('Northwind renewal')->assertSet('proposal', ($this->proposal)()->id)
        ->set('search', 'Unknown')->assertOk()->assertDontSee('Northwind renewal')->assertSee('No enrollments match this view')->assertSet('proposal', null);
});

it('keeps who turned it on and when after start by itself is taken back', function (): void {
    $sequence = ($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]);
    $admin = ($this->member)('admin', 'Ada Admin');
    ($this->turnOn)($sequence);
    $since = DB::table('sequence_trigger_switches')->value('live_since');
    $this->travel(5)->minutes();
    $this->actingAs($admin);
    ($this->turnOn)($sequence, 'automatic');
    ($this->turnOn)($sequence);

    expect(DB::table('sequence_trigger_switches')->sole())->toMatchObject(['owner_id' => $this->owner->id, 'live_since' => $since, 'automatic_by' => null])
        ->and(($this->editor)($sequence)->viewData('entry'))->toMatchArray(['state' => 'review', 'by' => $this->owner->name]);
});

it('falls back to proposals for good when the person it starts as :dataset', function (Closure $leave, Closure $back): void {
    $sequence = ($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]);
    $admin = ($this->member)('admin', 'Ada Admin');
    ($this->turnOn)($sequence);
    $this->actingAs($admin);
    ($this->turnOn)($sequence, 'automatic');
    $this->actingAs($this->owner);
    $leave->call($this, $admin);

    ($this->move)($this->deal, 'Proposal/Price Quote');

    expect(DB::table('sequence_enrollments')->count())->toBe(0)
        ->and(($this->counts)())->toBe([1, 0, 0])
        ->and(($this->proposal)()->unclear)->toBeNull()
        ->and(($this->editor)($sequence)->assertSee('then lost the right to enroll records')->assertSeeHtml(['data-entry="fallback"', 'data-entry-automatic'])->viewData('entry'))->toMatchArray(['state' => 'fallback', 'fallback' => true]);

    $back->call($this, $admin);
    ($this->move)(Opportunity::factory()->for($this->workspace)->create(['name' => 'Contoso pilot', 'contact_id' => $this->person->id]), 'Proposal/Price Quote');

    expect(DB::table('sequence_enrollments')->count())->toBe(0)
        ->and(($this->counts)())->toBe([2, 0, 0])
        ->and(($this->editor)($sequence)->viewData('entry'))->toMatchArray(['state' => 'fallback', 'by' => 'Ada Admin', 'starter' => null]);

    $this->actingAs($admin);
    ($this->turnOn)($sequence, 'automatic');
    ($this->move)(Opportunity::factory()->for($this->workspace)->create(['name' => 'Fabrikam trial', 'contact_id' => $this->person->id]), 'Proposal/Price Quote');

    expect(Enrollment::query()->sole()->owner_id)->toBe($admin->id)
        ->and(($this->editor)($sequence)->viewData('entry'))->toMatchArray(['state' => 'automatic', 'by' => 'Ada Admin', 'starter' => 'Ada Admin']);
})->with([
    'leaves the workspace' => [fn (User $admin) => $this->workspace->users()->detach($admin), fn (User $admin) => $this->workspace->users()->attach($admin, ['role' => 'admin'])],
    'loses the right to enroll' => [
        fn (User $admin) => $this->workspace->users()->updateExistingPivot($admin->id, ['role' => 'viewer']),
        fn (User $admin) => $this->workspace->users()->updateExistingPivot($admin->id, ['role' => 'admin']),
    ],
]);

it('withdraws start by itself the moment its chooser is removed, even when they are back before the next match', function (): void {
    $sequence = ($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]);
    $admin = ($this->member)('admin', 'Ada Admin');
    ($this->turnOn)($sequence);
    $this->actingAs($admin);
    ($this->turnOn)($sequence, 'automatic');
    $this->actingAs($this->owner);

    resolve(RemoveWorkspaceMember::class)->remove($this->owner, $this->workspace, $admin);
    $this->workspace->users()->attach($admin, ['role' => 'admin']);
    ($this->move)($this->deal, 'Proposal/Price Quote');

    expect(DB::table('sequence_enrollments')->count())->toBe(0)
        ->and(($this->counts)())->toBe([1, 0, 0])
        ->and(($this->editor)($sequence)->viewData('entry'))->toMatchArray(['state' => 'fallback', 'by' => 'Ada Admin']);
});

it('withdraws start by itself the moment a role change takes the right to enroll, even when the role is back before the next match', function (): void {
    $sequence = ($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]);
    $admin = ($this->member)('admin', 'Ada Admin');
    ($this->turnOn)($sequence);
    $this->actingAs($admin);
    ($this->turnOn)($sequence, 'automatic');
    $this->actingAs($this->owner);

    resolve(UpdateWorkspaceMemberRole::class)->update($this->owner, $this->workspace, $admin->id, 'viewer');
    resolve(UpdateWorkspaceMemberRole::class)->update($this->owner, $this->workspace, $admin->id, 'admin');
    ($this->move)($this->deal, 'Proposal/Price Quote');

    expect(DB::table('sequence_enrollments')->count())->toBe(0)
        ->and(($this->counts)())->toBe([1, 0, 0])
        ->and(($this->editor)($sequence)->viewData('entry'))->toMatchArray(['state' => 'fallback', 'by' => 'Ada Admin', 'starter' => null]);
});

it('keeps start by itself through a role change that leaves the right to enroll', function (): void {
    $sequence = ($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]);
    $admin = ($this->member)('admin', 'Ada Admin');
    ($this->turnOn)($sequence);
    $this->actingAs($admin);
    ($this->turnOn)($sequence, 'automatic');
    $this->actingAs($this->owner);

    resolve(UpdateWorkspaceMemberRole::class)->update($this->owner, $this->workspace, $admin->id, 'member');
    ($this->move)($this->deal, 'Proposal/Price Quote');

    expect(Enrollment::query()->sole()->owner_id)->toBe($admin->id)
        ->and(($this->editor)($sequence)->viewData('entry'))->toMatchArray(['state' => 'automatic', 'starter' => 'Ada Admin']);
});

it('starts nothing while the hosted plan does not include sequences, and starts by itself again after it does', function (): void {
    withHostedBilling();
    $this->workspace->forceFill(['plan' => Plan::Pro])->save();
    $sequence = ($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]);
    ($this->turnOn)(($this->turnOn)($sequence), 'automatic');
    $later = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind expansion', 'contact_id' => $this->person->id]);

    $this->workspace->forceFill(['trial_ends_at' => now()->addDay()])->save();
    ($this->move)($this->deal, 'Proposal/Price Quote');
    expect(Enrollment::query()->count())->toBe(0)->and(Proposal::query()->count())->toBe(0)
        ->and(($this->outcomes)())->toBe(['dropped:subscription']);

    $this->workspace->forceFill(['trial_ends_at' => null])->save();
    ($this->move)($later, 'Proposal/Price Quote');
    expect(Enrollment::query()->sole()->target_id)->toBe($later->id);
});

it('proposes nothing once nobody who turned the trigger on can enroll, and says so until someone turns it on again: :dataset', function (string $mode): void {
    $sequence = ($this->publish)(($this->intoProposal)(['filter' => ['name' => ['$contains' => 'Northwind']]]), [['kind' => 'task', 'title' => 'Send the proposal']]);
    $admin = ($this->member)('admin', 'Ada Admin');
    $this->actingAs($admin);
    ($this->turnOn)(($this->turnOn)($sequence), $mode);
    $this->actingAs($this->owner);
    resolve(RemoveWorkspaceMember::class)->remove($this->owner, $this->workspace, $admin);
    $outside = Opportunity::factory()->for($this->workspace)->create(['name' => 'Contoso pilot', 'contact_id' => $this->person->id]);

    ($this->move)($this->deal, 'Proposal/Price Quote');
    ($this->move)($outside, 'Proposal/Price Quote');

    expect(DB::table('sequence_proposals')->count())->toBe(0)
        ->and(DB::table('sequence_enrollments')->count())->toBe(0)
        ->and(($this->outcomes)())->toBe(['dropped:owner', 'dropped:owner'])
        ->and(($this->editor)($sequence)->assertSee(['On, proposes nothing', 'turns it on again to run it as themselves'])->assertSeeHtml(['data-entry="blocked"', 'data-entry-on', 'data-live-trigger', 'data-tab-attention="steps"'])
            ->assertDontSeeHtml('data-entry-automatic')->viewData('entry'))->toMatchArray(['state' => 'blocked', 'starter' => null]);
    foreach (['chat', 'rest', 'mcp'] as $surface) {
        expect(sequenceSurface($this, $this->owner, $surface)('GetSequence', ['sequence_id' => $sequence->id])['entry'])->toMatchArray([
            'state' => 'blocked', 'starts_as' => null, 'open_proposals' => 0,
            'note' => 'The entry trigger is on but proposes nothing. Nobody who turned it on can still enroll records, so matching changes are dropped. An owner or admin turns it on again in the app.',
        ]);
    }
    $this->actingAs($this->owner);

    ($this->editor)($sequence)->call('switchTrigger', $sequence->published_version_id, 'automatic')->assertHasErrors('trigger');
    ($this->turnOn)($sequence);
    ($this->move)(Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind expansion', 'contact_id' => $this->person->id]), 'Proposal/Price Quote');

    expect(($this->editor)($sequence)->viewData('entry'))->toMatchArray(['state' => 'review', 'by' => 'Olivia Owner'])
        ->and(DB::table('sequence_proposals')->pluck('state')->all())->toBe(['open'])
        ->and(DB::table('sequence_trigger_switches')->sole())->toMatchObject(['owner_id' => $this->owner->id, 'automatic_by' => null, 'automatic_at' => null]);
})->with(['review', 'automatic']);

it('never enrolls through a step that writes the field its own trigger watches', function (): void {
    $stage = ($this->stage)('Proposal/Price Quote');
    $sequence = ($this->publish)(($this->intoProposal)(), [
        ['kind' => 'update', 'title' => 'Move to proposal', 'entity' => 'opportunity', 'changes' => ['custom_attributes' => ['stage' => $stage]]],
        ['kind' => 'task', 'title' => 'Send the proposal', 'gap' => 2],
    ]);
    ($this->turnOn)(($this->turnOn)($sequence), 'automatic');
    ($this->turnOn)(($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Other']], 'Other sequence')), 'automatic');
    $editor = ($this->editor)($sequence);
    $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->deal->id => 'opportunity'], versionId: $sequence->published_version_id)->call('start')->assertHasNoErrors();

    $this->artisan('sequences:run-due')->assertSuccessful();

    expect(DB::table('sequence_run_events')->where('reason', 'record_changed')->count())->toBe(1)
        ->and($this->deal->refresh()->load('customAttributeValues.customAttribute')->customAttributeValues->firstWhere('customAttribute.code', 'stage')?->getValue())->toEqual($stage)
        ->and(DB::table('sequence_signals')->where('kind', 'entry')->count())->toBe(0)
        ->and(DB::table('sequence_enrollments')->count())->toBe(1)
        ->and(DB::table('sequence_proposals')->count())->toBe(0);
});

it('lets a person who can enroll accept or dismiss, and answers the proposal when the record is enrolled by hand', function (): void {
    $sequence = ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]));
    $second = Opportunity::factory()->for($this->workspace)->create(['name' => 'Contoso pilot', 'contact_id' => $this->person->id]);
    $third = Opportunity::factory()->for($this->workspace)->create(['name' => 'Fabrikam trial', 'contact_id' => $this->person->id]);
    foreach ([$this->deal, $second, $third] as $deal) {
        ($this->move)($deal, 'Proposal/Price Quote');
    }
    [$first, $middle, $last] = DB::table('sequence_proposals')->orderBy('id')->pluck('id')->all();
    $this->actingAs(($this->member)('viewer', 'Vera Viewer'));
    livewire(Recipients::class, ['sequenceId' => $sequence->id])->assertDontSee('Accept and start')->call('selectProposal', $first)
        ->assertSee('Someone who can enroll people decides.')->assertDontSee('Accepting enrolls it as you.')->call('accept', $first)->assertForbidden();
    $member = ($this->member)('member', 'Tom Teammate');
    $this->actingAs($member);

    $panel = livewire(Recipients::class, ['sequenceId' => $sequence->id])
        ->assertSee(['Northwind renewal', 'Contoso pilot', 'Fabrikam trial', 'Stage changed to Proposal/Price Quote', 'From Web Interface, by Olivia Owner'])
        ->assertSeeHtml('data-total="decision"')->assertSeeInOrder([__('sequences::progress.decision'), '3'])->assertViewHas('report', fn (array $report): bool => $report['proposals'] === 3 && $report['runs'] === 0)
        ->call('selectProposal', $middle)->assertSet('proposal', $middle)->assertSee('Accepting enrolls it as you.')
        ->assertSeeHtml('href="'.resolve(CanonicalRecordUrl::class)->buildOrFail(CrmEntity::Opportunity, $second->id, $this->workspace).'"')
        ->call('dismiss', $middle)->assertHasNoErrors()->assertSet('proposal', $first)
        ->call('accept', $first)->assertHasNoErrors()->assertSet('proposal', null);

    $run = Enrollment::query()->sole();
    expect($panel->get('selected'))->toBe($run->id)
        ->and($run->owner_id)->toBe($member->id)
        ->and(DB::table('sequence_proposals')->orderBy('id')->pluck('state')->all())->toBe(['accepted', 'dismissed', 'open'])
        ->and(DB::table('sequence_proposals')->where('id', $first)->first())->toMatchObject(['enrollment_id' => $run->id, 'resolved_by' => $member->id]);

    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$third->id => 'opportunity'], versionId: $sequence->published_version_id)->call('start')->assertHasNoErrors();

    expect(DB::table('sequence_proposals')->where('id', $last)->first())->toMatchObject(['state' => 'accepted', 'resolved_by' => $member->id])
        ->and(Enrollment::query()->count())->toBe(2);
});

it('locks no proposal row while it accepts, and enrolls once when the accept runs twice', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]));
    ($this->move)($this->deal, 'Proposal/Price Quote');
    $proposal = Proposal::query()->sole();
    $accept = fn (): ?string => resolve(ResolveProposal::class)->execute($this->owner, $proposal, true);

    DB::enableQueryLog();
    $first = $accept();
    DB::disableQueryLog();
    $rowLocks = array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $sql): bool => str_contains($sql, '"sequence_proposals"') && str_contains($sql, 'for update'));

    expect($rowLocks)->toBe([])
        ->and($first)->not->toBeNull()
        ->and($accept())->toBe($first)
        ->and(Enrollment::query()->sole()->id)->toBe($first)
        ->and($proposal->refresh()->only(['state', 'enrollment_id', 'resolved_by']))->toBe(['state' => 'accepted', 'enrollment_id' => $first, 'resolved_by' => $this->owner->id]);
});

it('answers a second click with the run the first one started while the second was still checking', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]));
    ($this->move)($this->deal, 'Proposal/Price Quote');
    $proposal = Proposal::query()->sole();
    $first = null;
    DB::listen(function (QueryExecuted $query) use (&$first, $proposal): void {
        if ($first === null && str_starts_with($query->sql, 'select * from "sequence_versions"')) {
            $first = '';
            $first = resolve(ResolveProposal::class)->execute($this->owner, $proposal, true);
            $this->travel(1)->seconds();
        }
    });

    $second = resolve(ResolveProposal::class)->execute($this->owner, $proposal, true);

    expect($second)->toBe($first)->not->toBeEmpty()->and(Enrollment::query()->sole()->id)->toBe($first);
});

it('refuses to accept a proposal that :dataset and enrolls nobody', function (bool $during): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]));
    ($this->move)($this->deal, 'Proposal/Price Quote');
    $proposal = Proposal::query()->sole();
    $dismiss = fn () => resolve(ResolveProposal::class)->execute($this->owner, $proposal, false);
    if ($during) {
        DB::listen(function (QueryExecuted $query) use (&$during, $dismiss): void {
            if ($during && str_contains($query->sql, 'pg_advisory_xact_lock')) {
                $during = false;
                $dismiss();
            }
        });
    } else {
        $dismiss();
    }

    expect(fn () => resolve(ResolveProposal::class)->execute($this->owner, $proposal, true))->toThrow(ValidationException::class, __('sequences::progress.changed'))
        ->and(Enrollment::query()->count())->toBe(0);
})->with(['was dismissed' => false, 'is dismissed while it is being accepted' => true]);

it('answers the proposal of its own workspace whatever workspace happens to be bound', function (): void {
    $version = ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]))->publishedVersion;
    ($this->move)($this->deal, 'Proposal/Price Quote');
    $input = fn (?string $approval = null): EnrollmentInput => new EnrollmentInput(CrmEntity::Opportunity, $this->deal->id, "opportunity:{$this->deal->id}",
        ownerId: $this->owner->id, previewAt: now()->getTimestamp(), approval: $approval);
    $approval = resolve(EnrollmentPreviewQuery::class)->preview($this->owner, $version, $input())->approval($version->id);
    $elsewhere = User::factory()->withWorkspace()->create()->currentWorkspace;

    $result = resolve(CurrentWorkspace::class)->within($elsewhere, fn () => resolve(EnrollRecord::class)->execute($this->owner, $version, $input($approval), 'by-hand-1'));

    expect($result->enrollmentId)->not->toBeNull()
        ->and(($this->proposal)())->toMatchObject(['state' => 'accepted', 'enrollment_id' => $result->enrollmentId, 'resolved_by' => $this->owner->id]);
});

it('accepts into the version published now when a newer one replaced the version that proposed', function (): void {
    $sequence = ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]));
    ($this->move)($this->deal, 'Proposal/Price Quote');
    $proposed = $sequence->published_version_id;
    ($this->editor)($sequence)->set('steps.'.$sequence->draft->steps[0]->id.'.title', 'Send the new proposal')->call('publish')->assertHasNoErrors();

    livewire(Recipients::class, ['sequenceId' => $sequence->id])->assertSee('Northwind renewal')->call('accept', ($this->proposal)()->id)->assertHasNoErrors();

    expect(($this->proposal)())->toMatchObject(['state' => 'accepted', 'version_id' => $proposed])
        ->and(Enrollment::query()->sole()->run->version_id)->toBe($sequence->refresh()->published_version_id)->not->toBe($proposed);
});

it('refuses to accept while the sequence takes no new enrollments, and keeps the proposal', function (): void {
    $sequence = ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]));
    ($this->move)($this->deal, 'Proposal/Price Quote');
    resolve(SetSequenceEnabled::class)->execute($this->owner, $sequence, $sequence->refresh()->revision, false);

    livewire(Recipients::class, ['sequenceId' => $sequence->id])->call('accept', ($this->proposal)()->id)->assertHasErrors('proposal');

    expect(($this->proposal)()->state)->toBe('open')->and(DB::table('sequence_enrollments')->count())->toBe(0);
});

it('hides a proposal while its record is deleted: it is not listed, not counted and cannot be accepted', function (): void {
    $sequence = ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]));
    ($this->move)($this->deal, 'Proposal/Price Quote');
    $id = ($this->proposal)()->id;
    $this->deal->delete();

    livewire(Recipients::class, ['sequenceId' => $sequence->id])->assertOk()->assertDontSee('Northwind renewal')->assertSet('proposal', null)
        ->call('accept', $id)->assertStatus(409);

    expect(($this->proposal)()->state)->toBe('open')
        ->and(DB::table('sequence_enrollments')->count())->toBe(0)
        ->and(($this->editor)($sequence)->viewData('entry')['open'])->toBe(0);

    $this->deal->restore();

    livewire(Recipients::class, ['sequenceId' => $sequence->id])->assertSee('Northwind renewal')->assertSet('proposal', $id)->call('accept', $id)->assertHasNoErrors();

    expect(($this->proposal)()->state)->toBe('accepted')->and(DB::table('sequence_enrollments')->count())->toBe(1);
});

it('lets only an owner or admin switch a trigger, and only in the app', function (): void {
    $sequence = ($this->publish)(($this->intoProposal)());
    $version = $sequence->publishedVersion;
    $this->actingAs(($this->member)('member', 'Tom Teammate'));
    ($this->editor)($sequence)->call('switchTrigger', $version->id, 'review')->assertForbidden();
    $this->actingAs($this->owner);

    foreach ([CreationSource::API, CreationSource::MCP, CreationSource::CHAT] as $source) {
        expect(fn () => CurrentSource::during($source, fn () => resolve(SwitchTrigger::class)->execute($this->owner, $version, 'review')))->toThrow(HttpException::class);
    }

    expect(DB::table('sequence_trigger_switches')->count())->toBe(0);
});

it('edits the entry rule and tells the four states apart in words', function (): void {
    $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Proposal follow-up', 'steps' => [['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Send the proposal']]], 0);
    $editor = ($this->editor)($sequence)->assertSee(['Enrolled by hand', 'Records enter only when someone enrolls them.'])->assertSeeHtml('data-entry="none"');

    resolve(CreateCustomAttribute::class)->execute($this->owner, ['name' => 'Status', 'type' => 'select', 'entity_type' => 'people', 'options' => [['name' => 'Lead'], ['name' => 'Customer']]]);
    $editor->call('addTrigger')->assertSet('settings.trigger.entity', 'opportunity')->assertSet('settings.trigger.field', 'stage')
        ->call('publish')->assertHasErrors('trigger')
        ->call('setTrigger', 'entity', 'people')->assertSet('settings.trigger.field', 'status')
        ->call('setTrigger', 'event', 'created')->assertSet('settings.trigger.field', null)
        ->call('setTrigger', 'entity', 'opportunity')->call('setTrigger', 'event', 'changed')
        ->call('setTrigger', 'value', ($this->stage)('Proposal/Price Quote'))->set('settings.trigger.imports', true)
        ->call('publish')->assertHasNoErrors()->call('toggleEnabled')->assertHasNoErrors()
        ->assertSee(['Set up, off', 'Nothing is proposed until an owner or admin turns it on.'])->assertSeeHtml('data-entry="off"');
    $version = $sequence->refresh()->published_version_id;

    expect($sequence->publishedVersion->definition->trigger->toArray())->toMatchArray(['entity' => 'opportunity', 'event' => 'changed', 'field' => 'stage', 'imports' => true, 'mailbox' => false]);
    $editor->call('switchTrigger', $version, 'review')->assertSee(['On, proposes for review', 'Turned on by Olivia Owner on Jan 4, 2027 14:00'])->assertSeeHtml('data-entry="review"')
        ->call('switchTrigger', $version, 'automatic')->assertSee(['On, starts by itself', 'Set by Olivia Owner on Jan 4, 2027 14:00'])->assertSeeHtml('data-entry="automatic"')
        ->call('switchTrigger', $version, 'off')->assertSee(['Set up, off', 'Turned off by Olivia Owner on Jan 4, 2027 14:00'])
        ->call('switchTrigger', $version, 'review')->assertSeeHtml('data-entry="review"')
        ->call('removeTrigger')->assertSet('settings.trigger', null)->assertSee('This change works after you publish');
});

it('describes the trigger and lists its proposals the same way outside the app, where accepting is an enrollment', function (string $surface): void {
    $call = sequenceSurface($this, $this->owner, $surface);
    $saved = $call('SaveSequence', ['records' => [['revision' => 0, 'name' => 'Proposal follow-up', 'trigger' => ($this->intoProposal)(),
        'steps' => [['kind' => 'task', 'title' => 'Send the proposal']]]]], ['Proposal follow-up', 'Stage changes to Proposal/Price Quote', 'It stays off until an owner or admin turns it on in the app.']);
    $call('PublishSequence', ['records' => [['sequence_id' => $saved['id'], 'revision' => 1, 'accept_starts' => true]]], ['Proposal follow-up']);
    $sequence = Sequence::query()->withoutGlobalScopes()->findOrFail($saved['id']);
    $read = fn (): array => $call('GetSequence', ['sequence_id' => $sequence->id]);

    expect($read())->toMatchArray(['entry' => ['state' => 'off', 'note' => 'The entry trigger is set up and off. An owner or admin turns it on in the app.', 'since' => null, 'starts_as' => null, 'open_proposals' => 0, 'proposals' => []]])
        ->and($read()['published']['trigger'])->toMatchArray(['entity' => 'opportunity', 'event' => 'changed', 'field' => 'stage']);

    resolve(CurrentWorkspace::class)->within($this->workspace, fn () => CurrentSource::during(CreationSource::WEB, function () use ($sequence): void {
        resolve(SwitchTrigger::class)->execute($this->owner, $sequence->publishedVersion, 'review');
        $this->deal->update(['custom_attributes' => ['stage' => ($this->stage)('Proposal/Price Quote')]]);
    }));
    $entry = $read()['entry'];

    expect($entry)->toMatchArray(['state' => 'review', 'open_proposals' => 1])
        ->and($entry['proposals'][0])->toMatchArray(['source_type' => 'opportunity', 'source_id' => $this->deal->id, 'name' => 'Northwind renewal', 'reason' => 'Stage changed to Proposal/Price Quote', 'unclear' => null]);

    $preview = $call('PreviewEnrollment', ['records' => [['sequence_id' => $sequence->id, 'source_type' => 'opportunity', 'source_id' => $this->deal->id]]]);
    $call('EnrollRecords', ['records' => [[...$preview['record'], ...($surface === 'chat' ? [] : ['request_id' => 'accept-1'])]]], ['Northwind renewal']);

    expect($read()['entry'])->toMatchArray(['open_proposals' => 0, 'proposals' => []])
        ->and(($this->proposal)()->state)->toBe('accepted')
        ->and(DB::table('sequence_enrollments')->count())->toBe(1);
})->with(['rest', 'mcp', 'chat']);

it('states the real entry state on the card the assistant shows for a sequence', function (): void {
    $sequence = ($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]);
    $card = fn (): string => collect(json_decode(resolve(GetSequenceTool::class)->handle(new Request(['sequence_id' => $sequence->id])), true, flags: JSON_THROW_ON_ERROR)['display_block']['fields'])
        ->firstWhere('label', 'Entry')['value'];

    expect($card())->toContain('Stage changes to Proposal/Price Quote')->toContain('turns it on in the app');

    ($this->turnOn)($sequence);

    expect($card())->toContain('Stage changes to Proposal/Price Quote')->toContain('is on and proposes each match for review')->not->toContain('It stays off');

    ($this->turnOn)($sequence, 'automatic');

    expect($card())->toContain('starts clear matches by itself as Olivia Owner')->not->toContain('It stays off');
});

it('alerts the member who turned the trigger on, once for every record that waits', function (): void {
    $sequence = ($this->publish)(['entity' => 'company', 'event' => 'created']);
    $admin = ($this->member)('admin', 'Ada Admin');
    $this->actingAs($admin);
    ($this->turnOn)($sequence);

    $first = Company::factory()->for($this->workspace)->create(['name' => 'Nobody Ltd']);
    Company::factory()->for($this->workspace)->create(['name' => 'Second Ltd']);

    expect(DB::table('notifications')->pluck('notifiable_id')->all())->toBe([$admin->id]);
    livewire(AppDatabaseNotifications::class)->assertSee('2 records are proposed for this sequence')->assertSee('Proposal follow-up');

    $first->delete();
    Company::factory()->for($this->workspace)->create(['name' => 'Third Ltd']);

    livewire(AppDatabaseNotifications::class)->assertSee('2 records are proposed for this sequence');
});

it('counts a proposal alert down with each answer and takes it away after the last', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)()));
    $other = Opportunity::factory()->for($this->workspace)->create(['name' => 'Contoso pilot', 'contact_id' => $this->person->id]);
    ($this->move)($this->deal, 'Proposal/Price Quote');
    ($this->move)($other, 'Proposal/Price Quote');
    $proposal = static fn (Opportunity $deal): Proposal => Proposal::query()->where('target_id', $deal->id)->sole();
    livewire(AppDatabaseNotifications::class)->assertSee('2 records are proposed for this sequence');

    resolve(ResolveProposal::class)->execute($this->owner, $proposal($other), false);
    livewire(AppDatabaseNotifications::class)->assertSee('1 record is proposed for this sequence');

    resolve(ResolveProposal::class)->execute($this->owner, $proposal($this->deal), true);
    livewire(AppDatabaseNotifications::class)->assertDontSee('proposed for this sequence');
    expect($proposal($this->deal)->state)->toBe(Proposal::ACCEPTED)
        ->and(DB::table('notifications')->sole()->archived_at)->not->toBeNull();
});

it('builds the entry filter in the editor and proposes only the records that pass it', function (): void {
    $sequence = ($this->publish)(($this->intoProposal)());
    $me = $this->owner->id;
    ($this->editor)($sequence)
        ->call('setFilterRules', [
            ['field' => 'name', 'condition' => 'contains', 'value' => 'Northwind'],
            ['field' => 'creator', 'condition' => 'is_any_of', 'value' => ['@me']],
            ['field' => 'nonsense', 'condition' => 'is', 'value' => 'x'],
        ])->assertHasNoErrors()->call('publish')->assertHasNoErrors();

    expect($sequence->refresh()->publishedVersion->definition->trigger->filter)
        ->toBe(['$and' => [['name' => ['$contains' => 'Northwind']], ['creator' => ['$in' => [$me]]]]]);
    $shown = ($this->editor)($sequence)->instance()->getFilterBarData();
    expect(array_map(static fn (array $rule): array => [$rule['field'], $rule['condition'], $rule['value']], $shown['rules']))
        ->toBe([['name', 'contains', 'Northwind'], ['creator', 'is_any_of', ['@me']]])
        ->and(array_column(collect($shown['fields'])->firstWhere('key', 'created_at')['conditions'], 'value'))->toContain('after')->not->toContain('in_the_past');

    ($this->turnOn)($sequence);
    $this->deal->forceFill(['creator_id' => $me])->save();
    $other = Opportunity::factory()->for($this->workspace)->create(['name' => 'Contoso pilot', 'contact_id' => $this->person->id, 'creator_id' => $me]);
    ($this->move)($other, 'Proposal/Price Quote');
    ($this->move)($this->deal->refresh(), 'Proposal/Price Quote');

    expect(DB::table('sequence_proposals')->pluck('target_id')->all())->toBe([$this->deal->id]);
});

it('shows a filter written outside the editor as chips when :dataset', function (Closure $filter, array $rules): void {
    $sequence = ($this->publish)(($this->intoProposal)(['filter' => $filter->call($this)]));
    $shown = ($this->editor)($sequence)->assertDontSeeHtml('data-entry-filter-remove')->instance()->getFilterBarData()['rules'];

    expect(array_map(static fn (array $rule): array => [$rule['field'], $rule['condition'], $rule['display']], $shown))->toBe($rules);
})->with([
    'an option is named by its label' => [fn (): array => ['custom_attributes' => ['stage' => ['$eq' => 'Prospecting']]], [['custom_attributes.stage', 'is_any_of', 'Prospecting']]],
    'one object holds several conditions' => [fn (): array => ['name' => ['$contains' => 'renewal'], 'custom_attributes' => ['amount' => ['$gte' => 100, '$lt' => 5000]]],
        [['name', 'contains', 'renewal'], ['custom_attributes.amount', 'less_than', '$5,000.00'], ['custom_attributes.amount', 'greater_or_equal', '$100.00']]],
    'a condition is negated' => [fn (): array => ['$and' => [['$not' => ['name' => ['$contains' => 'test']]], ['contact' => ['$in' => [$this->person->id]]]]],
        [['name', 'does_not_contain', 'test'], ['contact', 'is_any_of', 'Lee Park']]],
]);

it('keeps a filter that chips cannot show in full as a list that can only be removed', function (array $filter): void {
    $sequence = ($this->publish)(($this->intoProposal)(['filter' => $filter]));

    ($this->editor)($sequence)->assertDontSeeHtml('data-filter-add')->assertSeeHtml('data-entry-filter-remove')
        ->call('setTrigger', 'imports', null)->assertStatus(422);
    expect($sequence->refresh()->draft->trigger->filter)->toBe($filter);

    ($this->editor)($sequence)->call('setTrigger', 'filter', null)->assertSet('settings.trigger.filter', null)->assertSeeHtml('data-filter-add');
})->with([
    'either of two conditions' => [['$or' => [['name' => ['$contains' => 'Northwind']], ['name' => ['$contains' => 'Contoso']]]]],
    'a condition on a linked record' => [['company' => ['name' => ['$contains' => 'Northwind']]]],
    'two conditions denied together' => [['$not' => ['name' => ['$contains' => 'a', '$ends_with' => 'b']]]],
]);

it('drops the filter with the record type it was written for', function (): void {
    $sequence = ($this->publish)(($this->intoProposal)(['filter' => ['custom_attributes' => ['stage' => ['$is_empty' => false]]]]));

    ($this->editor)($sequence)->call('setTrigger', 'entity', 'company')->call('setTrigger', 'event', 'created')
        ->assertSet('settings.trigger.filter', null)->call('publish')->assertHasNoErrors();
});
