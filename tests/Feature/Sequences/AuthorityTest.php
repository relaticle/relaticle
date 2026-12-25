<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Queries\Tokens\LiveAgentCredentialsQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Registrar;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\Sequences\Actions\ActivatePlan;
use Relaticle\Sequences\Actions\CheckExecution;
use Relaticle\Sequences\Actions\ConsentToMailbox;
use Relaticle\Sequences\Actions\DeliverStep;
use Relaticle\Sequences\Actions\RevokeApproval;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\PlanTerms;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\AuthorityQuery;
use Relaticle\Sequences\Queries\PlanTermsQuery;

mutates(ActivatePlan::class, ConsentToMailbox::class, RevokeApproval::class, CheckExecution::class, DeliverStep::class, PlanTerms::class, PlanTermsQuery::class, AuthorityQuery::class, LiveAgentCredentialsQuery::class);

beforeEach(sequenceAuthorityFixture());

it('cannot widen a reviewed audience', function (string $change): void {
    ($this->publish)();
    $teammate = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $editor = ($this->editor)()
        ->assertSee('Your renewal offer')->assertSee('Hello, the offer is attached.')
        ->assertSee(__('sequences::authority.mode_automatic'))->assertSee($this->account->email_address);
    $reviewed = $editor->viewData('authority')['digest'];
    expect($reviewed)->toBeString()->toHaveLength(64);

    match ($change) {
        'subject' => ($this->republish)(['steps' => ($this->steps)(['subject' => 'A much better offer'])]),
        'body' => ($this->republish)(['steps' => ($this->steps)(['body' => 'Hello, reply today to keep your price.'])]),
        'schedule' => ($this->republish)(['days' => [1, 2, 3, 4, 5, 6, 7], 'starts_at' => '00:00', 'ends_at' => '23:59']),
        'who may be enrolled' => resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 3, false),
        'a new mailbox' => ($this->mailbox)($teammate),
        'the sender mailbox' => $this->account->update(['is_default' => false]) && ($this->mailbox)($this->owner, ['email_address' => 'sales@acme.test', 'is_default' => true]),
    };

    $editor->call('activate', $reviewed)->assertHasErrors('authority')->assertNotified(__('sequences::authority.stale'));
    expect(($this->approvals)())->toBe(0);

    $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
    expect(($this->approvals)())->toBe(1);
})->with(['subject', 'body', 'schedule', 'who may be enrolled', 'a new mailbox', 'the sender mailbox']);

it('forbids activation to a member and consent for another person\'s mailbox', function (): void {
    ($this->publish)();
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $admin = ($this->member)(WorkspaceRole::Admin, 'Ada Admin');
    $own = ($this->mailbox)($member);
    $digest = ($this->editor)()->viewData('authority')['digest'];

    ($this->as)($member);
    $view = ($this->editor)();
    expect($view->viewData('authority'))->canActivate->toBeFalse()->activators->toBe(['Ada Admin', 'Olivia Owner']);
    $view->assertDontSeeHtml('data-activate')->call('activate', $digest)->assertForbidden();
    ($this->editor)()->call('consent', $this->account->id)->assertForbidden();
    ($this->as)($admin);
    ($this->editor)()->call('consent', $own->id)->assertForbidden();
    expect(($this->approvals)())->toBe(0)->and(DB::table('sequence_mailbox_consents')->count())->toBe(0);

    ($this->as)($member);
    ($this->consent)($own);
    ($this->as)($admin);
    ($this->activate)();
    $approval = DB::table('sequence_plan_approvals')->sole();
    $consent = DB::table('sequence_mailbox_consents')->sole();
    expect([$approval->activated_by, $consent->user_id, $consent->connected_account_id])->toBe([$admin->id, $member->id, $own->id]);

    ($this->as)($member);
    ($this->editor)()->call('revokePlan', $approval->id)->assertForbidden();
    ($this->as)($this->owner);
    ($this->editor)()->call('revokeConsent', $consent->id)->assertHasNoErrors();
    expect(DB::table('sequence_mailbox_consents')->sole())->revoked_by->toBe($this->owner->id)->revoked_at->toBe('2027-01-04 09:00:00');
});

it('queues one message for a checked step, once, and creates no task or draft', function (): void {
    $enrollment = ($this->ready)();
    $before = ($this->effects)();
    expect($enrollment->run->state)->toBe('waiting');

    ($this->due)();
    ($this->due)();

    $run = ($this->run)($enrollment);
    expect($before)->toBe([0, 0, 0, 0])
        ->and(($this->effects)())->toBe([0, 1, 0, 0])
        ->and(DB::table('emails')->sole()->status)->toBe(EmailStatus::QUEUED->value)
        ->and($run['automation'])->toBeNull()
        ->and([$run['row']->state, $run['progress'], $run['sql'], Enrollment::query()->inProgressState('queued')->whereKey($enrollment->id)->exists()])->toBe(['waiting', 'queued', false, true])
        ->and(DB::table('sequence_run_events')->where('reason', 'blocked')->count())->toBe(0);
    $view = livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id])
        ->assertSee(__('sequences::progress.queued'))->assertSeeHtml('data-total="waiting"');
    expect(sequenceStatusTotals($view))->toBe(['waiting' => 1]);
    $view->set('status', 'waiting')->assertSee('Northwind renewal')
        ->set('status', 'held')->assertDontSee('Northwind renewal');
});

it('holds the step with its own reason when one condition stops holding', function (string $failure, string $reason): void {
    $admin = ($this->member)(WorkspaceRole::Admin, 'Ada Admin');
    $sender = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $mailbox = ($this->mailbox)($sender);
    ($this->publish)();
    ($this->as)($admin);
    ($this->activate)();
    ($this->as)($sender);
    ($this->consent)($mailbox);
    $enrollment = ($this->enroll)($this->renewal);
    expect($enrollment->owner_id)->toBe($sender->id);
    ($this->as)($this->owner);
    if (str_starts_with($failure, 'mailbox replaced')) {
        DB::table('sequence_enrollments')->update(['connected_account_id' => null]);
    }

    match ($failure) {
        'approval revoked' => ($this->editor)()->call('revokePlan', DB::table('sequence_plan_approvals')->value('id'))->assertHasNoErrors(),
        'activator demoted' => $this->workspace->users()->updateExistingPivot($admin, ['role' => WorkspaceRole::Member->value]),
        'activator removed' => $this->workspace->users()->detach($admin),
        'approved terms altered' => DB::table('sequence_plan_approvals')->update(['terms' => DB::raw("jsonb_set(terms, '{exits,stages}', '[\"01j00000000000000000000000\"]')")]),
        'consent revoked' => ($this->editor)()->call('revokeConsent', DB::table('sequence_mailbox_consents')->value('id'))->assertHasNoErrors(),
        'mailbox disconnected' => $mailbox->update(['status' => EmailAccountStatus::DISCONNECTED]),
        'mailbox needs reconnecting' => $mailbox->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]),
        'mailbox moved to another user' => $mailbox->update(['user_id' => $admin->id]),
        'mailbox replaced' => $mailbox->update(['is_default' => false]) && ($this->mailbox)($sender, ['email_address' => 'tom.private@acme.test', 'is_default' => true]),
        'mailbox replaced and the plan activated again' => $mailbox->update(['is_default' => false]) && ($this->mailbox)($sender, ['email_address' => 'tom.private@acme.test', 'is_default' => true]) && ($this->activate)(),
        'owner demoted' => $this->workspace->users()->updateExistingPivot($sender, ['role' => WorkspaceRole::Viewer->value]),
        'owner removed' => $this->workspace->users()->detach($sender),
    };
    ($this->due)();

    $run = ($this->run)($enrollment);
    expect($run['automation'])->toBe($reason)
        ->and([$run['row']->state, $run['progress'], $run['sql']])->toBe(['failed', 'automation_held', true])
        ->and(($this->effects)())->toBe([0, 0, 0, 0]);
})->with([
    ['approval revoked', 'plan_revoked'],
    ['activator demoted', 'activator'],
    ['activator removed', 'activator'],
    ['approved terms altered', 'plan_changed'],
    ['consent revoked', 'consent_revoked'],
    ['mailbox disconnected', 'mailbox'],
    ['mailbox needs reconnecting', 'mailbox'],
    ['mailbox moved to another user', 'mailbox'],
    ['mailbox replaced', 'sender'],
    ['mailbox replaced and the plan activated again', 'consent'],
    ['owner demoted', 'owner'],
    ['owner removed', 'owner'],
]);

it('asks for consent again on every sequence', function (): void {
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    [$this->auto, $this->manual] = [(string) Str::ulid(), (string) Str::ulid()];
    ($this->publish)();
    ($this->activate)();
    $version = DB::table('sequence_versions')->where('sequence_id', $this->sequence->id)->value('id');

    $dialog = livewire(EnrollRecords::class)
        ->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity'])
        ->call('chooseVersion', $version)
        ->call('recipient', $this->renewal->id, $this->person->id)
        ->set("rows.{$this->renewal->id}.address", 'lee@northwind.test');

    expect($dialog->viewData('previews')[$this->renewal->id]->reasons)->toBe([__('sequences::authority.consent')]);
});

it('ties a run started through a connection to that credential', function (string $surface, string $failure, string $reason): void {
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $elsewhere = User::factory()->withWorkspace()->create()->currentWorkspace;
    $elsewhere->users()->attach($this->owner, ['role' => WorkspaceRole::Admin->value]);
    $other = $this->owner->createToken('Another agent', ['read', 'create', 'update', 'email:send'])->accessToken->getKey();
    if (str_starts_with($failure, 'connector')) {
        auth()->forgetGuards();
        actAsOAuthClient($this->owner, [Registrar::OAUTH_SCOPE, 'read', 'create', 'update', 'email:send'], $this->workspace);
        $client = DB::table('oauth_access_tokens')->value('client_id');
        $bound = ['credential_user_id' => $this->owner->id, 'oauth_client_id' => $client, 'personal_access_token_id' => null];
    } else {
        $bound = ['credential_user_id' => $this->owner->id, 'oauth_client_id' => null, 'personal_access_token_id' => ($this->agent)()];
    }

    [$preview, $started] = ($this->start)($surface, $this->renewal);

    expect($preview['disposition'])->toBe('start')->and($started['disposition'])->toBe('started');
    $enrollment = Enrollment::withoutGlobalScopes()->sole();
    expect($enrollment->only(array_keys($bound)))->toBe($bound);
    auth()->forgetGuards();

    match ($failure) {
        'token deleted' => DB::table('personal_access_tokens')->where('id', $bound['personal_access_token_id'])->delete(),
        'token expired' => DB::table('personal_access_tokens')->where('id', $bound['personal_access_token_id'])->update(['expires_at' => now()->subMinute()]),
        'token without the send grant' => DB::table('personal_access_tokens')->where('id', $bound['personal_access_token_id'])->update(['abilities' => json_encode(['read', 'create', 'update'])]),
        'token pinned to another workspace' => DB::table('personal_access_tokens')->where('id', $bound['personal_access_token_id'])->update(['workspace_id' => $elsewhere->id]),
        'connector revoked' => DB::table('oauth_access_tokens')->update(['revoked' => true]),
        'connector expired' => DB::table('oauth_access_tokens')->update(['expires_at' => now()->subMinute()]),
        'connector without the send scope' => DB::table('oauth_access_tokens')->update(['scopes' => json_encode([Registrar::OAUTH_SCOPE, 'read', 'create', 'update'])]),
        'connector connected in another workspace' => DB::table('oauth_access_tokens')->update(['workspace_id' => $elsewhere->id]),
        'connector connected by another user' => DB::table('oauth_access_tokens')->update(['user_id' => User::factory()->create()->id]),
        'role without agent sending' => $this->workspace->forceFill(['user_id' => User::factory()->create()->id])->save()
            && $this->workspace->users()->attach($this->owner, ['role' => WorkspaceRole::Viewer->value]),
    };
    expect(DB::table('personal_access_tokens')->where('id', $other)->exists())->toBeTrue();
    ($this->due)();

    $state = DB::table('sequence_runs')->where('id', $enrollment->run_id)->value('state');
    $key = DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->where('reason', 'blocked')->value('event_key');
    expect([$state, Str::of($key)->explode(':')->slice(0, 3)->all()])->toBe(['failed', ['blocked', 'unattended', $reason]])
        ->and(($this->effects)())->toBe([0, 0, 0, 0]);
})->with(['rest', 'mcp'])->with([
    ['token deleted', 'connection_revoked'],
    ['token expired', 'connection_expired'],
    ['token without the send grant', 'grant'],
    ['token pinned to another workspace', 'connection_revoked'],
    ['connector revoked', 'connection_revoked'],
    ['connector expired', 'connection_expired'],
    ['connector without the send scope', 'grant'],
    ['connector connected in another workspace', 'connection_revoked'],
    ['connector connected by another user', 'connection_revoked'],
    ['role without agent sending', 'owner'],
]);

it('shows a record as not startable until the plan is approved, the sender consents and the connection may send', function (string $surface): void {
    ($this->publish)();
    $preview = function () use ($surface): array {
        if ($surface === 'panel') {
            ($this->as)($this->owner);
            $dialog = ($this->dialog)($this->renewal);
            $row = $dialog->viewData('previews')[$this->renewal->id];
            $dialog->call('start');

            return [$row->disposition(), $row->reasons];
        }
        [$row, $started] = ($this->start)($surface, $this->renewal);
        expect($started)->not->toHaveKey('id')->and($started['disposition'])->toBe($row['disposition']);

        return [$row['disposition'], $row['reasons']];
    };
    $surface === 'panel' ? null : ($this->agent)(['read', 'create', 'update']);
    $grant = $surface === 'panel' ? [] : [__('sequences::authority.start_grant')];

    expect($preview())->toBe(['review', [__('sequences::authority.plan'), __('sequences::authority.consent'), ...$grant]]);

    ($this->as)($this->owner);
    ($this->activate)();
    $surface === 'panel' ? null : ($this->agent)(['read', 'create', 'update']);
    expect($preview())->toBe(['review', [__('sequences::authority.consent'), ...$grant]]);

    ($this->as)($this->owner);
    ($this->consent)($this->account);
    $surface === 'panel' ? null : ($this->agent)(['read', 'create', 'update']);
    expect($preview())->toBe($surface === 'panel' ? ['start', []] : ['review', $grant]);

    expect(Enrollment::withoutGlobalScopes()->count())->toBe($surface === 'panel' ? 1 : 0);
})->with(['panel', 'rest', 'mcp']);

it('refuses a resume through a connection that may not send and ties an allowed one to the run', function (string $surface): void {
    $enrollment = ($this->ready)(($this->steps)(order: ['manual', 'auto']));
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])->set('reason', 'Customer is away')->call('apply', 'paused')->assertHasNoErrors();
    $resume = fn (string $request): array => ($this->call)($surface, 'UpdateSequenceRun', [
        'enrollment_id' => $enrollment->id, 'step_id' => $this->manual, 'revision' => DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->count(),
        'command' => 'resumed', 'at' => '2027-01-05T10:00:00+00:00', 'request_id' => $request,
    ]);

    ($this->agent)(['read', 'create', 'update']);
    expect($resume('resume-1'))->toHaveKey('error')
        ->and(DB::table('sequence_runs')->where('id', $enrollment->run_id)->value('state'))->toBe('paused');

    $token = ($this->agent)();
    expect($resume('resume-2'))->not->toHaveKey('error');
    $stored = DB::table('sequence_enrollments')->where('id', $enrollment->id)->first();
    expect([$stored->credential_user_id, $stored->personal_access_token_id, $stored->oauth_client_id])->toBe([$this->owner->id, $token, null])
        ->and(DB::table('sequence_runs')->where('id', $enrollment->run_id)->value('state'))->toBe('waiting');
})->with(['rest', 'mcp']);
