<?php

declare(strict_types=1);

use App\Actions\Jetstream\RemoveWorkspaceMember;
use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\Task;
use App\Models\User;
use App\Queries\Tokens\LiveAgentCredentialsQuery;
use App\Support\CurrentSource;
use App\Support\Locales;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Server\Registrar;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Actions\LinkEmailAction;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\EmailSendingService;
use Relaticle\Sequences\Actions\ActivatePlan;
use Relaticle\Sequences\Actions\CheckExecution;
use Relaticle\Sequences\Actions\ConsentToMailbox;
use Relaticle\Sequences\Actions\DeliverStep;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\RevokeApproval;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Data\PlanTerms;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Filament\Pages\Sequences as SequencesPage;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\AuthorityQuery;
use Relaticle\Sequences\Queries\PlanTermsQuery;
use Relaticle\Sequences\Queries\StageOptionsQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(ActivatePlan::class, ConsentToMailbox::class, RevokeApproval::class, CheckExecution::class, DeliverStep::class, PlanTerms::class, PlanTermsQuery::class, AuthorityQuery::class, LiveAgentCredentialsQuery::class);

beforeEach(sequenceAuthorityFixture());

it('stops unattended steps after a revoke while a reminder step of another run still opens its task', function (): void {
    $held = ($this->ready)(($this->steps)(order: ['manual', 'auto']));
    $later = ($this->enroll)($this->expansion);
    ($this->due)();
    $task = Task::query()->whereHas('opportunities', fn ($query) => $query->whereKey($this->renewal->id))->sole();
    livewire(StepControls::class, ['enrollmentId' => $held->id, 'taskId' => $task->id])->call('apply', 'completed')->assertHasNoErrors();
    livewire(StepControls::class, ['enrollmentId' => $later->id])->set('reason', 'Wait for the board')->call('apply', 'paused')->assertHasNoErrors();
    $approval = DB::table('sequence_plan_approvals')->sole();

    ($this->editor)()->call('revokePlan', $approval->id)->assertHasNoErrors()->assertSee(__('sequences::authority.state_revoked', ['name' => 'Olivia Owner', 'time' => 'Jan 4, 2027 09:00']));
    DB::table('sequence_plan_approvals')->where('id', $approval->id)->update(['revoked_by' => null]);
    ($this->editor)()->assertSee(__('sequences::authority.state_revoked_unnamed', ['time' => 'Jan 4, 2027 09:00']))->assertDontSee('Revoked by');
    DB::table('sequence_plan_approvals')->where('id', $approval->id)->update(['revoked_by' => $this->owner->id]);
    $this->travelTo('2027-01-06 09:00:00');
    livewire(StepControls::class, ['enrollmentId' => $later->id])->set('date', '2027-01-06T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    $this->travelTo('2027-01-06 10:00:00');
    ($this->due)();

    $revoked = DB::table('sequence_plan_approvals')->sole();
    expect([$revoked->revoked_by, $revoked->revoked_at])->toBe([$this->owner->id, '2027-01-04 09:00:00'])
        ->and(($this->run)($held)['automation'])->toBe('plan_revoked')
        ->and(DB::table('sequence_runs')->where('id', $later->run_id)->value('state'))->toBe('open')
        ->and(Task::query()->count())->toBe(2)
        ->and(DB::table('emails')->count())->toBe(0);
});

it('stops new starts when Enable sequence is switched off and leaves a running, approved run alone', function (): void {
    $enrollment = ($this->ready)();

    ($this->editor)()->call('toggleEnabled')->assertHasNoErrors();
    $dialog = ($this->dialog)($this->expansion);
    $reasons = $dialog->viewData('previews')[$this->expansion->id]->reasons;
    $dialog->call('start');
    ($this->due)();

    expect($reasons)->toBe([__('sequences::enroll.disabled')])
        ->and(Enrollment::query()->count())->toBe(1)
        ->and(($this->run)($enrollment)['progress'])->toBe('queued')
        ->and(DB::table('sequence_plan_approvals')->sole()->revoked_at)->toBeNull();
    expect(($this->editor)()->viewData('authority')['state'])->toBe('active');
});

it('covers no new enrollment when the plan was reviewed with enrollments off', function (): void {
    ($this->publish)();
    ($this->editor)()->call('toggleEnabled')->assertHasNoErrors();
    ($this->activate)();
    ($this->consent)($this->account);

    ($this->editor)()->call('toggleEnabled')->assertHasNoErrors();

    expect(($this->editor)()->viewData('authority')['state'])->toBe('wider');
    $dialog = ($this->dialog)($this->renewal);
    expect($dialog->viewData('previews')[$this->renewal->id]->reasons)->toBe([__('sequences::authority.plan_closed')]);
    $dialog->call('start');
    expect(Enrollment::query()->count())->toBe(0);

    ($this->activate)();
    expect(DB::table('sequence_plan_approvals')->whereNull('revoked_at')->count())->toBe(1)
        ->and(DB::table('sequence_plan_approvals')->whereNotNull('revoked_at')->count())->toBe(1)
        ->and(($this->enroll)($this->renewal)->run->state)->toBe('waiting');
});

it('keeps the approval of an older version after the draft is edited and a newer version is published', function (): void {
    $enrollment = ($this->ready)();
    $first = DB::table('sequence_plan_approvals')->sole();

    $draft = ['steps' => ($this->steps)(['subject' => 'A different offer'])];
    resolve(SaveSequence::class)->execute($this->owner, $this->sequence->refresh(), ['name' => 'Renewal follow-up', ...$draft], $this->sequence->revision);
    expect(DB::table('sequence_plan_approvals')->sole())->toEqual($first)
        ->and(($this->editor)()->viewData('authority')['state'])->toBe('active');
    ($this->republish)($draft);

    $view = ($this->editor)();
    expect($view->viewData('authority')['state'])->toBe('inactive')
        ->and(DB::table('sequence_plan_approvals')->sole())->toEqual($first);
    $dialog = ($this->dialog)($this->expansion);
    expect($dialog->viewData('previews')[$this->expansion->id]->reasons)->toBe([__('sequences::authority.plan')]);
    ($this->due)();
    expect(($this->run)($enrollment)['progress'])->toBe('queued');

    ($this->activate)();
    expect(DB::table('sequence_plan_approvals')->whereNull('revoked_at')->pluck('version_id')->all())
        ->toEqualCanonicalizing(DB::table('sequence_versions')->pluck('id')->all());
});

it('does not let an approval of the old wording cover a new subject or body', function (string $field, string $text): void {
    ($this->ready)();
    $old = ($this->editor)()->viewData('authority');
    $approved = DB::table('sequence_versions')->sole()->id;

    ($this->republish)(['steps' => ($this->steps)([$field => $text])]);

    $new = ($this->editor)()->viewData('authority');
    expect($new['state'])->toBe('inactive')
        ->and($new['digest'])->not->toBe($old['digest'])
        ->and($new['terms']->steps[0][$field])->toContain($text)
        ->and($old['terms']->steps[0][$field])->not->toContain($text);
    ($this->editor)()->call('activate', $old['digest'])->assertHasErrors('authority');
    expect(DB::table('sequence_plan_approvals')->whereNull('revoked_at')->pluck('version_id')->all())->toBe([$approved])
        ->and(($this->dialog)($this->expansion)->viewData('previews')[$this->expansion->id]->reasons)->toBe([__('sequences::authority.plan')]);
})->with([
    'subject' => ['subject', 'A different offer'],
    'body' => ['body', 'Hello, a new offer is attached.'],
]);

it('changes nothing about who sends when a reminder task is reassigned', function (): void {
    $teammate = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    ($this->mailbox)($teammate);
    $enrollment = ($this->ready)(($this->steps)(order: ['manual', 'auto']));
    ($this->due)();
    $task = Task::query()->sole();

    livewire(StepControls::class, ['enrollmentId' => $enrollment->id, 'taskId' => $task->id])->set('assignee', $teammate->id)->call('apply', 'reassigned')->assertHasNoErrors();
    ($this->as)($teammate);
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id, 'taskId' => $task->id])->call('apply', 'completed')->assertHasNoErrors();
    $this->travelTo('2027-01-06 09:00:00');
    $this->account->update(['inbound_covered_at' => now()]);
    ($this->due)();

    $stored = Enrollment::query()->findOrFail($enrollment->id);
    expect($stored->owner_id)->toBe($this->owner->id)
        ->and($task->refresh()->assignees()->pluck('users.id')->all())->toBe([$teammate->id])
        ->and(($this->run)($enrollment)['progress'])->toBe('queued')
        ->and(DB::table('sequence_mailbox_consents')->pluck('user_id')->all())->toBe([$this->owner->id]);

    ($this->editor)()->call('revokeConsent', DB::table('sequence_mailbox_consents')->value('id'))->assertHasNoErrors();
    Bus::fake([SendEmailJob::class]);
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldNotReceive('make');
    app()->instance(MailServiceFactoryInterface::class, $factory);
    $this->artisan('email:dispatch-outbox')->assertSuccessful();
    (new SendEmailJob(DB::table('emails')->value('id')))->handle(resolve(EmailSendingService::class), resolve(LinkEmailAction::class));
    ($this->due)();

    expect(($this->run)($enrollment)['automation'])->toBe('consent_revoked')
        ->and(DB::table('emails')->sole()->status)->toBe(EmailStatus::CANCELLED->value);
});

it('explains a hold and how to recover in the language of the person reading it', function (): void {
    $enrollment = ($this->ready)();
    ($this->editor)()->call('revokePlan', DB::table('sequence_plan_approvals')->value('id'))->assertHasNoErrors();
    ($this->due)();

    $this->owner->forceFill(['locale' => 'de'])->save();
    $german = Locales::within('de', fn (): string => __('sequences::authority.plan_revoked'));
    expect($german)->not->toBe(__('sequences::authority.plan_revoked'));
    Locales::within('de', fn () => livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id])
        ->assertSee($german)->assertSeeHtml('data-automation-hold="plan_revoked"')->assertSeeHtml('data-retry-reminder'));

    $viewer = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    ($this->as)($viewer);
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id])
        ->assertSee(__('sequences::authority.plan_revoked'))->assertDontSeeHtml('data-retry-reminder');
});

it('shows each state of unattended work in Settings', function (): void {
    $view = fn (): array => ($this->editor)()->viewData('authority');
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Tasks only', 'steps' => [['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call']]], 0);
    ($this->editor)()->assertSee(__('sequences::authority.tasks_only'))->assertDontSeeHtml('data-activate');
    expect($view())->state->toBe('tasks')->terms->toBeNull();

    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => ($this->steps)()], 0);
    ($this->editor)()->assertSee(__('sequences::authority.publish_first'))->assertDontSeeHtml('data-activate');
    expect($view()['state'])->toBe('draft');

    ($this->publish)();
    $terms = $view()['terms'];
    expect($view()['state'])->toBe('inactive')
        ->and($terms)->toBeInstanceOf(PlanTerms::class)
        ->and($terms->version['number'])->toBe(1)
        ->and(array_column($terms->steps, 'mode'))->toBe(['automatic', 'reminder'])
        ->and($terms->steps[0])->toMatchArray(['position' => 1, 'kind' => 'email', 'subject' => 'Your renewal offer', 'wait' => 0, 'unit' => 'calendar'])
        ->and($terms->steps[1])->not->toHaveKey('subject')
        ->and($terms->schedule)->toBe(['days' => [1, 2, 3, 4, 5], 'starts_at' => '09:00', 'ends_at' => '17:00', 'timezone' => 'UTC'])
        ->and($terms->acceptsStarts)->toBeTrue()
        ->and($terms->senders)->toBe([['user_id' => $this->owner->id, 'mailbox_id' => $this->account->id, 'address' => $this->account->email_address]]);
    ($this->editor)()->assertSeeHtml('data-activate')->assertSeeHtml('data-consent');
    livewire(SequencesPage::class)->assertSee(__('sequences::editor.attention'));

    ($this->activate)()->assertSee(__('sequences::authority.state_active', ['name' => 'Olivia Owner', 'time' => 'Jan 4, 2027 09:00']))
        ->assertSee(__('sequences::authority.difference'))->assertSeeHtml('data-revoke-plan');
    ($this->consent)($this->account)->assertSeeHtml('data-revoke-consent')->assertDontSeeHtml('data-consent=');
    livewire(SequencesPage::class)->assertDontSee(__('sequences::editor.attention'));
    expect($view())->state->toBe('active')
        ->and($view()['senders'][0])->toMatchArray(['name' => 'Olivia Owner', 'consent' => 'given', 'own' => true]);

    $this->account->update(['status' => EmailAccountStatus::DISCONNECTED]);
    ($this->editor)()->assertSee(__('sequences::authority.no_mailbox'))->assertSeeHtml('data-connect-mailbox');
    expect($view()['unavailable'])->toBe('mailbox');
});

it('names every variable an unattended step fills in for each record', function (): void {
    $earlier = (string) Str::ulid();
    ($this->publish)([
        ['id' => $earlier, 'kind' => 'task', 'title' => 'Call first'],
        ...($this->steps)(['gap' => 1, 'subject' => 'Your offer, {{recipient.first_name|there}}', 'body' => "Hello {{recipient.first_name|there}}. {{step.$earlier.result|No call yet}}. {{sender.name}}"]),
    ]);

    ($this->editor)()->assertSeeInOrder([__('sequences::authority.variables'), implode(', ', [
        __('sequences::variables.scopes.recipient').' › '.__('sequences::variables.recipient.first_name'),
        __('sequences::variables.scopes.step').' › '.__('sequences::variables.step.result', ['number' => 1]),
        __('sequences::variables.scopes.sender').' › '.__('sequences::variables.sender.name'),
    ])]);
});

it('opens the sequence on its steps without a tab and on Settings from the review link', function (): void {
    ($this->publish)();
    $url = EditSequence::getUrl(['sequenceId' => $this->sequence->id]);

    $this->get($url)->assertOk()->assertSee('"tab":"steps"');
    $this->get("$url?tab=unknown")->assertOk()->assertSee('"tab":"steps"');
    $this->get("$url?tab=settings")->assertOk()->assertSee('"tab":"settings"')->assertDontSee('"tab":"steps"');
});

it('lets no surface but the app panel activate, consent or revoke', function (): void {
    ($this->publish)();
    $digest = ($this->editor)()->viewData('authority')['digest'];
    $version = $this->sequence->publishedVersion;

    foreach ([CreationSource::API, CreationSource::MCP, CreationSource::CHAT, CreationSource::SYSTEM] as $source) {
        expect(fn () => CurrentSource::during($source, fn () => resolve(ActivatePlan::class)->execute($this->owner, $version, $digest)))
            ->toThrow(HttpException::class)
            ->and(fn () => CurrentSource::during($source, fn () => resolve(ConsentToMailbox::class)->execute($this->owner, $this->sequence, $this->account)))
            ->toThrow(HttpException::class);
    }

    expect(($this->approvals)())->toBe(0)->and(DB::table('sequence_mailbox_consents')->count())->toBe(0)
        ->and(collect(Route::getRoutes()->getRoutes())->map->uri()->filter(fn (string $uri): bool => str_contains($uri, 'sequences'))->filter(fn (string $uri): bool => (bool) preg_match('/activ|consent|revok|approv/', $uri))->all())->toBe([])
        ->and(SequenceOperation::WRITES)->toBe(['save_sequence', 'publish_sequence', 'enroll_records', 'update_sequence_run', 'manage_sequences']);
});

it('judges a start and a resume by the grant of the calling token, not of another token of the same connector', function (string $surface): void {
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $paused = ($this->enroll)($this->expansion);
    ($this->pause)($paused);
    $client = ($this->connector)([Registrar::OAUTH_SCOPE, 'read', 'create', 'update', 'email:send']);
    ($this->connector)([Registrar::OAUTH_SCOPE, 'read', 'create', 'update'], $client);

    [$preview, $started] = ($this->start)($surface, $this->renewal);
    $resumed = ($this->update)($surface, $paused, 'resumed', ['at' => '2027-01-05T10:00:00+00:00']);

    expect($preview['reasons'])->toBe([__('sequences::authority.start_grant')])
        ->and($started)->not->toHaveKey('id')
        ->and($resumed)->toHaveKey('error')
        ->and(DB::table('sequence_runs')->where('id', $paused->run_id)->value('state'))->toBe('paused')
        ->and(Enrollment::withoutGlobalScopes()->count())->toBe(1)
        ->and(DB::table('oauth_access_tokens')->where('revoked', false)->where('scopes', 'like', '%email:send%')->count())->toBe(1);
})->with(['rest', 'mcp']);

it('shows a mailbox address only to its owner and to an owner or admin', function (): void {
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $peer = ($this->member)(WorkspaceRole::Member, 'Pat Peer');
    $admin = ($this->member)(WorkspaceRole::Admin, 'Ada Admin');
    ($this->mailbox)($member);
    ($this->mailbox)($peer);
    ($this->publish)();
    $all = ['Olivia Owner' => 'olivia-owner@acme.test', 'Pat Peer' => 'pat-peer@acme.test', 'Tom Teammate' => 'tom-teammate@acme.test'];
    $addresses = function (User $viewer): array {
        ($this->as)($viewer);

        return collect(($this->editor)()->viewData('authority')['senders'])->pluck('address', 'name')->all();
    };

    expect($addresses($member))->toEqual([...$all, 'Olivia Owner' => null, 'Pat Peer' => null])
        ->and($addresses($this->owner))->toEqual($all)
        ->and($addresses($admin))->toEqual($all);
    ($this->as)($member);
    ($this->editor)()->assertSee('Olivia Owner')->assertSee('Pat Peer')->assertSee('tom-teammate@acme.test')
        ->assertDontSee('olivia-owner@acme.test')->assertDontSee('pat-peer@acme.test');

    ($this->agent)(user: $member);
    $read = $this->getJson("/api/v1/sequences/{$this->sequence->id}")->assertOk()->getContent();
    $preview = $this->postJson('/api/v1/sequences/preview', ['records' => [[...($this->record)($this->renewal), 'owner_id' => $this->owner->id]]])->assertOk()->getContent();
    expect($read.$preview)->not->toContain('olivia-owner@acme.test')->not->toContain('pat-peer@acme.test');
});

it('lists an earlier version that is still approved, lets an owner or admin revoke it and tells its runs to start over', function (): void {
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $enrollment = ($this->ready)();
    $first = DB::table('sequence_plan_approvals')->sole();
    ($this->republish)(['steps' => [['id' => $this->manual, 'kind' => 'task', 'title' => 'Check the answer']]]);

    $view = ($this->editor)();
    expect($view->viewData('authority'))->state->toBe('tasks')
        ->and($view->viewData('authority')['earlier'])->toHaveCount(1)
        ->and($view->viewData('authority')['earlier'][0])->toMatchArray(['approval_id' => $first->id, 'version' => 1, 'runs' => 1, 'by' => 'Olivia Owner']);
    $view->assertDontSee(__('sequences::authority.tasks_only'))->assertSeeHtml('data-revoke-earlier');
    ($this->agent)();
    $read = $this->getJson("/api/v1/sequences/{$this->sequence->id}")->assertOk()->json('data');
    expect($read['automation'])->toBe('earlier')
        ->and($read['automation_note'])->toBe(trans_choice('sequences::authority.agent_earlier', 1))
        ->and($read['review_url'])->toEndWith('?tab=settings');

    ($this->as)($member);
    $this->withoutToken();
    ($this->editor)()->assertSeeHtml('data-earlier')->assertDontSeeHtml('data-revoke-earlier')->call('revokePlan', $first->id)->assertForbidden();
    ($this->as)($this->owner);
    ($this->editor)()->call('revokePlan', $first->id)->assertHasNoErrors()->assertSee(__('sequences::authority.tasks_only'))->assertDontSeeHtml('data-earlier');
    ($this->due)();

    expect(($this->run)($enrollment)['automation'])->toBe('plan_revoked');
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id])
        ->assertSee(__('sequences::authority.superseded'))->assertDontSee(__('sequences::authority.plan_revoked'));
    ($this->agent)();
    expect($this->getJson("/api/v1/sequences/runs?enrollment_id=$enrollment->id")->assertOk()->json('data.0.automation_hold'))
        ->toBe(['reason' => 'plan_revoked', 'detail' => __('sequences::authority.superseded'), 'recovery' => null])
        ->and($this->getJson("/api/v1/sequences/{$this->sequence->id}")->assertOk()->json('data.automation'))->toBe('tasks');
});

it('keeps the control for a live consent when its mailbox or its owner changes', function (string $change, bool $current): void {
    $sender = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $mailbox = ($this->mailbox)($sender);
    ($this->publish)();
    ($this->as)($sender);
    ($this->consent)($mailbox);
    match ($change) {
        'needs reconnecting' => $mailbox->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]),
        'no longer the default' => $mailbox->update(['is_default' => false]) && ($this->mailbox)($sender, ['email_address' => 'tom.private@acme.test', 'is_default' => true]),
        'owner demoted' => $this->workspace->users()->updateExistingPivot($sender, ['role' => WorkspaceRole::Viewer->value]),
    };

    ($this->as)($this->owner);
    $row = collect(($this->editor)()->viewData('authority')['senders'])->firstWhere('mailbox_id', $mailbox->id);
    expect($row)->toMatchArray(['name' => 'Tom Teammate', 'consent' => 'given', 'current' => $current, 'canRevoke' => true]);
    ($this->editor)()->assertSeeHtml('data-revoke-consent')->call('revokeConsent', $row['consent_id'])->assertHasNoErrors();
    expect(DB::table('sequence_mailbox_consents')->sole()->revoked_by)->toBe($this->owner->id);
})->with([['needs reconnecting', false], ['no longer the default', true], ['owner demoted', false]]);

it('lets a member who can only view sequences take back their own consent and nobody else\'s', function (): void {
    $sender = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $mailbox = ($this->mailbox)($sender);
    ($this->publish)();
    ($this->consent)($this->account);
    ($this->as)($sender);
    ($this->consent)($mailbox);
    $own = DB::table('sequence_mailbox_consents')->where('user_id', $sender->id)->value('id');
    $other = DB::table('sequence_mailbox_consents')->where('user_id', $this->owner->id)->value('id');
    $this->workspace->users()->updateExistingPivot($sender, ['role' => WorkspaceRole::Viewer->value]);
    ($this->as)($sender->refresh());

    livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id])->assertForbidden();
    livewire(SequencesPage::class)->assertSeeHtml('data-revoke-own-consent')->callAction('revokeConsent', arguments: ['consent' => $other])->assertForbidden();
    livewire(SequencesPage::class)->callAction('revokeConsent', arguments: ['consent' => $own])->assertHasNoErrors()->assertDontSeeHtml('data-revoke-own-consent');

    expect(DB::table('sequence_mailbox_consents')->whereNull('revoked_at')->pluck('id')->all())->toBe([$other])
        ->and(DB::table('sequence_mailbox_consents')->where('id', $own)->value('revoked_by'))->toBe($sender->id);
});

it('revokes what a removed member allowed and activated and does not revive it when they return', function (): void {
    $admin = ($this->member)(WorkspaceRole::Admin, 'Ada Admin');
    $mailbox = ($this->mailbox)($admin);
    ($this->publish)();
    ($this->as)($admin);
    ($this->activate)();
    ($this->consent)($mailbox);
    ($this->as)($this->owner);
    $this->travelTo('2027-01-05 09:00:00');

    resolve(RemoveWorkspaceMember::class)->remove($this->owner, $this->workspace, $admin);

    $stamp = [$this->owner->id, '2027-01-05 09:00:00'];
    expect(array_values((array) DB::table('sequence_plan_approvals')->sole(['revoked_by', 'revoked_at'])))->toBe($stamp)
        ->and(array_values((array) DB::table('sequence_mailbox_consents')->sole(['revoked_by', 'revoked_at'])))->toBe($stamp);

    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);
    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::withTrashed()->findOrFail($mailbox->id)->restore());
    $authority = ($this->editor)()->viewData('authority');
    expect($authority['state'])->toBe('revoked')
        ->and(collect($authority['senders'])->firstWhere('mailbox_id', $mailbox->id))->toMatchArray(['consent' => 'revoked', 'current' => true]);
});

it('revokes nothing when the person who activated is demoted', function (): void {
    $admin = ($this->member)(WorkspaceRole::Admin, 'Ada Admin');
    ($this->publish)();
    ($this->as)($admin);
    ($this->activate)();
    ($this->consent)(($this->mailbox)($admin));

    $this->workspace->users()->updateExistingPivot($admin, ['role' => WorkspaceRole::Member->value]);

    ($this->as)($this->owner);
    expect(DB::table('sequence_plan_approvals')->whereNotNull('revoked_at')->count())->toBe(0)
        ->and(DB::table('sequence_mailbox_consents')->whereNotNull('revoked_at')->count())->toBe(0)
        ->and(($this->editor)()->viewData('authority')['state'])->toBe('lapsed');
});

it('refuses only the owner whose mailbox was not in the reviewed terms and offers the review again', function (): void {
    $enrollment = ($this->ready)();
    ($this->due)();
    $teammate = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $mailbox = ($this->mailbox)($teammate);
    $reasons = fn (User $user): array => ($this->as)($user) ? ($this->dialog)($this->expansion)->viewData('previews')[$this->expansion->id]->reasons : [];

    $authority = ($this->editor)()->viewData('authority');
    expect($authority['state'])->toBe('active')
        ->and($authority['unreviewed'])->toBeTrue()
        ->and(collect($authority['senders'])->pluck('reviewed', 'name')->all())->toEqual(['Olivia Owner' => true, 'Tom Teammate' => false]);
    ($this->editor)()->assertSeeHtml('data-activate')->assertSeeHtml('data-unreviewed');
    ($this->agent)();
    expect($this->getJson("/api/v1/sequences/{$this->sequence->id}")->assertOk()->json('data.automation'))->toBe('active');

    ($this->as)($teammate);
    $this->withoutToken();
    ($this->consent)($mailbox);
    expect($reasons($teammate))->toBe([__('sequences::authority.sender')])
        ->and($reasons($this->owner))->toBe([]);

    ($this->activate)();
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    expect(DB::table('sequence_plan_approvals')->whereNull('revoked_at')->count())->toBe(1)
        ->and(($this->editor)()->viewData('authority'))->state->toBe('active')->unreviewed->toBeFalse()
        ->and(($this->run)($enrollment)['progress'])->toBe('queued')
        ->and($reasons($teammate))->toBe([]);
});

it('keeps running after an exit stage the version names is deleted', function (): void {
    $stage = (string) array_flip(resolve(StageOptionsQuery::class)->names($this->workspace))['Closed Won'];
    ($this->publish)(null, ['exit_stages' => [$stage]]);
    ($this->activate)();
    ($this->consent)($this->account);
    $enrollment = ($this->enroll)($this->renewal);

    DB::table('custom_attribute_options')->where('id', $stage)->delete();
    ($this->due)();

    $authority = ($this->editor)()->viewData('authority');
    expect(resolve(StageOptionsQuery::class)->names($this->workspace))->not->toHaveKey($stage)
        ->and(($this->run)($enrollment)['progress'])->toBe('queued')
        ->and($authority['state'])->toBe('active')
        ->and($authority['terms']->exits['stages'])->toBe([$stage]);
});

it('lets a connection start or resume unattended work only for its own user', function (string $surface): void {
    $admin = ($this->member)(WorkspaceRole::Admin, 'Ada Admin');
    $enrollment = ($this->ready)();
    ($this->pause)($enrollment);
    ($this->agent)(user: $admin);

    $preview = ($this->call)($surface, 'PreviewEnrollment', [...($this->record)($this->expansion), 'owner_id' => $this->owner->id]);
    $started = ($this->call)($surface, 'EnrollRecords', $preview['record'] + ['request_id' => 'enroll-for-owner']);
    $resumed = ($this->update)($surface, $enrollment, 'resumed', ['at' => '2027-01-05T10:00:00+00:00']);

    expect($preview['reasons'])->toBe([__('sequences::authority.start_owner')])
        ->and($started)->not->toHaveKey('id')
        ->and($resumed['error'] ?? null)->toBe(__('sequences::authority.start_owner'))
        ->and(DB::table('sequence_runs')->where('id', $enrollment->run_id)->value('state'))->toBe('paused')
        ->and(($this->credential)($enrollment))->toBe([null, null, null]);

    $stopped = ($this->update)($surface, $enrollment, 'stopped', ['reason' => 'No longer needed']);
    expect($stopped)->not->toHaveKey('error')->and($stopped['ended'])->toBeTrue();
})->with(['rest', 'mcp']);

it('releases a run from its connection when it is resumed in the app', function (): void {
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $token = ($this->agent)();
    ($this->start)('rest', $this->renewal);
    $enrollment = Enrollment::withoutGlobalScopes()->sole();
    ($this->update)('rest', $enrollment, 'paused', ['reason' => 'Customer is away']);
    expect(($this->credential)($enrollment))->toBe([$this->owner->id, null, $token]);
    ($this->as)($this->owner);
    $this->withoutToken();

    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])->set('date', '2027-01-04T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    DB::table('personal_access_tokens')->delete();
    $this->travelTo('2027-01-04 10:00:00');
    $this->account->update(['inbound_covered_at' => now()]);
    ($this->due)();

    expect(($this->credential)($enrollment))->toBe([null, null, null])
        ->and(DB::table('sequence_run_events')->where(['reason' => 'released', 'actor_id' => $this->owner->id, 'source' => 'web'])->count())->toBe(1)
        ->and(($this->run)($enrollment)['progress'])->toBe('queued');
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id])->assertSee(__('sequences::progress.released'));
});

it('keeps a run tied to its connection when a teammate resumes it in the app', function (): void {
    $teammate = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $token = ($this->agent)();
    ($this->start)('rest', $this->renewal);
    $enrollment = Enrollment::withoutGlobalScopes()->sole();
    ($this->update)('rest', $enrollment, 'paused', ['reason' => 'Customer is away']);
    ($this->as)($teammate);
    $this->withoutToken();

    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])->set('date', '2027-01-04T10:00')->call('apply', 'resumed')->assertHasNoErrors();

    expect(($this->credential)($enrollment))->toBe([$this->owner->id, null, $token])
        ->and(DB::table('sequence_runs')->where('id', $enrollment->run_id)->value('state'))->not->toBe('paused')
        ->and(DB::table('sequence_run_events')->where('reason', 'released')->count())->toBe(0);
});

it('lets the owner continue under their own name after the connection that started a run lapsed', function (string $lapse, string $reason): void {
    $teammate = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $token = DB::table('personal_access_tokens')->where('id', ($this->agent)());
    ($this->start)('mcp', $this->renewal);
    $enrollment = Enrollment::withoutGlobalScopes()->sole();
    match ($lapse) {
        'deleted' => $token->delete(),
        'expired' => $token->update(['expires_at' => now()->subMinute()]),
        'without the send grant' => $token->update(['abilities' => json_encode(['read', 'create', 'update'])]),
    };
    auth()->forgetGuards();
    ($this->due)();
    expect(($this->run)($enrollment)['automation'])->toBe($reason);

    ($this->as)($teammate);
    ($this->retry)($enrollment)->assertForbidden();
    expect(($this->credential)($enrollment)[0])->toBe($this->owner->id);
    ($this->as)($this->owner);
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id])->assertSee(__("sequences::authority.$reason"))
        ->assertSeeHtml('data-retry-reminder')->assertDontSeeHtml('data-open-settings');
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();

    expect(($this->credential)($enrollment))->toBe([null, null, null])
        ->and(DB::table('sequence_run_events')->where(['reason' => 'released', 'actor_id' => $this->owner->id])->count())->toBe(1)
        ->and(($this->run)($enrollment)['progress'])->toBe('queued');
})->with([['deleted', 'connection_revoked'], ['expired', 'connection_expired'], ['without the send grant', 'grant']]);

it('refuses to reassign a step that runs without a person', function (string $surface): void {
    $teammate = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $enrollment = ($this->ready)();
    $change = ['enrollment_id' => $enrollment->id, 'step_id' => $this->auto, 'revision' => 1, 'command' => 'reassigned', 'assignee_id' => $teammate->id, 'request_id' => 'reassign-1'];

    match ($surface) {
        'panel' => livewire(StepControls::class, ['enrollmentId' => $enrollment->id])->assertDontSeeHtml('data-reassign-step')
            ->set('assignee', $teammate->id)->call('apply', 'reassigned')->assertHasErrors('assignee')->assertSee(__('sequences::authority.reassign')),
        'chat' => expect(sequenceSurface($this, $this->owner, 'chat')('UpdateSequenceRun', ['records' => [$change]], refused: true)['error'] ?? null)->toContain(__('sequences::authority.reassign')),
        default => ($this->agent)() && expect(($this->call)($surface, 'UpdateSequenceRun', $change)['error'] ?? null)->toBe(__('sequences::authority.reassign')),
    };

    expect(DB::table('sequence_enrollments')->value('assignments'))->toBeNull()
        ->and(DB::table('sequence_run_events')->where('reason', 'reassigned')->count())->toBe(0)
        ->and(DB::table('pending_actions')->count())->toBe(0);
})->with(['panel', 'rest', 'mcp', 'chat']);

it('offers no activation and holds with its own reason while the email integration is off', function (): void {
    ($this->publish)();
    Feature::for(null)->deactivate(EmailIntegration::class);
    $editor = ($this->editor)()->assertDontSeeHtml('data-activate')->assertSee(__('sequences::authority.no_integration'));
    $editor->call('activate', $editor->viewData('authority')['digest'] ?? '')->assertHasErrors('authority');
    expect(($this->approvals)())->toBe(0);

    Feature::for(null)->activate(EmailIntegration::class);
    ($this->activate)();
    ($this->consent)($this->account);
    $enrollment = ($this->enroll)($this->renewal);
    Feature::for(null)->deactivate(EmailIntegration::class);
    $reasons = ($this->dialog)($this->expansion)->viewData('previews')[$this->expansion->id]->reasons;
    ($this->due)();
    Feature::for(null)->deactivate(EmailIntegration::class);

    expect($reasons)->toBe([__('sequences::authority.integration')])
        ->and(($this->run)($enrollment)['automation'])->toBe('integration');
    ($this->editor)()->assertDontSeeHtml('data-activate')->assertSeeHtml('data-revoke-plan');
    expect(($this->editor)()->viewData('authority')['state'])->toBe('off');
});

it('names only people who can activate and refuses the editor to one who cannot', function (): void {
    ($this->publish)();
    $unverified = ($this->member)(WorkspaceRole::Admin, 'Una Unverified');
    $unverified->forceFill(['email_verified_at' => null])->save();
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');

    ($this->as)($member);
    expect(($this->editor)()->viewData('authority'))->canActivate->toBeFalse()->activators->toBe(['Olivia Owner']);
    ($this->as)($unverified);
    livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id])->assertForbidden();
});

it('refuses to publish an unattended email whose message shows nothing', function (string $body): void {
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => ($this->steps)(['body' => $body])], 0);
    ($this->agent)();

    $row = ($this->call)('rest', 'PublishSequence', ['sequence_id' => $this->sequence->id, 'revision' => 1]);

    expect($row['error'] ?? null)->toBe(__('sequences::authority.invalid_content'))
        ->and(DB::table('sequence_versions')->count())->toBe(0);
})->with(['<p></p>', '<p> &nbsp; </p><p><br></p>']);

it('reads sequences of reminders without an authority query and a list with a fixed number', function (): void {
    $create = function (int $count, ?array $steps): void {
        foreach (range(1, $count) as $number) {
            $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Sequence '.Str::random(6), 'steps' => $steps ?? [['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call']]], 0);
            resolve(PublishSequence::class)->execute($this->owner, $sequence, 1);
        }
    };
    $list = fn (int $total): Collection => ($this->queries)(fn () => $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
        'params' => ['name' => 'list-sequences-tool', 'arguments' => ['per_page' => 25]],
    ])->assertOk()->assertJsonCount($total, 'result.structuredContent.data'));
    $create(2, null);
    ($this->connector)([Registrar::OAUTH_SCOPE, 'read', 'create', 'update']);

    $list(2);
    $two = $list(2);
    $create(3, null);
    $five = $list(5);
    $get = ($this->queries)(fn () => $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
        'params' => ['name' => 'get-sequence-tool', 'arguments' => ['sequence_id' => Sequence::withoutGlobalScopes()->value('id')]],
    ])->assertOk()->assertJsonCount(1, 'result.structuredContent.data'));
    $beyondLinks = fn (Collection $queries): int => $queries->reject(fn (string $sql): bool => str_contains($sql, '"sequences"."id" = ? limit 1'))->count();
    expect([($this->authorityQueries)($two), ($this->authorityQueries)($five), ($this->authorityQueries)($get)])->toBe([0, 0, 0])
        ->and($beyondLinks($five))->toBe($beyondLinks($two));

    $create(1, ($this->steps)());
    $one = $list(6);
    $create(3, ($this->steps)());
    $four = $list(9);
    expect(($this->authorityQueries)($four))->toBe(($this->authorityQueries)($one))->toBeGreaterThan(0)
        ->and($beyondLinks($four))->toBe($beyondLinks($one));
});

it('previews records with a fixed number of authority queries however many members can own a run', function (): void {
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $preview = function (): Collection {
        ($this->agent)();

        return ($this->queries)(fn () => $this->postJson('/api/v1/sequences/preview', ['records' => [($this->record)($this->renewal), ($this->record)($this->expansion)]])->assertOk());
    };

    $alone = $preview();
    foreach (['Tom Teammate', 'Pat Peer', 'Ada Admin'] as $name) {
        ($this->mailbox)(($this->member)(WorkspaceRole::Member, $name));
    }
    $crowded = $preview();

    expect(($this->authorityQueries)($crowded))->toBe(($this->authorityQueries)($alone))->toBeGreaterThan(0);
});
