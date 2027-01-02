<?php

declare(strict_types=1);

use App\Livewire\App\AppDatabaseNotifications;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Tools\Sequences\UpdateSequenceRunTool;
use Relaticle\EmailIntegration\Actions\SendAgentEmailDraft;
use Relaticle\EmailIntegration\Actions\SendAssistantEmailDraft;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Livewire\DraftsTable;
use Relaticle\EmailIntegration\Livewire\EmailComposer;
use Relaticle\EmailIntegration\Livewire\OutboxTable;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\InboundCoverage;
use Relaticle\Sequences\Actions\ApproveMessage;
use Relaticle\Sequences\Actions\CancelRunMail;
use Relaticle\Sequences\Actions\DeliverStep;
use Relaticle\Sequences\Actions\HandOffMessage;
use Relaticle\Sequences\Actions\QueueMessage;
use Relaticle\Sequences\Actions\RecordDelivery;
use Relaticle\Sequences\Actions\RefreshDecisionAlert;
use Relaticle\Sequences\Actions\SettleMessage;
use Relaticle\Sequences\Delivery\SequenceMail;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Notifications\DecisionNeededNotification;

mutates(DeliverStep::class, QueueMessage::class, ApproveMessage::class, RecordDelivery::class, HandOffMessage::class, CancelRunMail::class, SettleMessage::class, SequenceMail::class, DecisionNeededNotification::class, RefreshDecisionAlert::class);

beforeEach(sequenceDeliveryFixture());

it('completes the history of a message that left while the run was stopped and opens nothing', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    ($this->provider)(function (array $data) use ($enrollment): array {
        ($this->stop)($enrollment);

        return ['provider_message_id' => 'provider-late', 'thread_id' => 'thread-offer', 'rfc_message_id' => $data['rfc_message_id']];
    });

    ($this->work)(($this->claim)());
    ($this->due)();

    $run = ($this->run)($enrollment);
    $mail = ($this->mail)();
    expect($this->requests)->toHaveCount(1)
        ->and($mail->status)->toBe(EmailStatus::SENT)
        ->and([$run['row']->state, $run['row']->step_id])->toBe(['stopped', $this->email])
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1)
        ->and(DB::table('sequence_run_messages')->where('run_id', $enrollment->run_id)->where('email_id', $mail->id)->count())->toBe(1)
        ->and(DB::table('sequence_tasks')->count())->toBe(0);
    ($this->recipients)($enrollment)->assertSee(__('sequences::progress.message_sent'));
});

it('keeps the draft of a waiting message in its review, whoever tries to send, change or delete it', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->due)();
    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    $review = EditSequence::getUrl(['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id, 'tab' => 'recipients']);
    expect([$draft->user_id, $draft->subject, $draft->creation_source])->toBe([$this->owner->id, 'Your renewal offer', EmailCreationSource::SEQUENCE])
        ->and($draft->participants()->where('role', 'to')->pluck('email_address')->all())->toBe(['lee@northwind.test'])
        ->and($draft->body->body_html)->toContain('data-sequence-unsubscribe');

    livewire(EmailComposer::class)->dispatch('composer:open', draftId: $draft->id)->assertRedirect($review)->assertSet('draftId', null);
    livewire(EmailComposer::class)->set('draftId', $draft->id)->set('accountId', $this->account->id)->set('to', ['lee@northwind.test'])
        ->set('subject', 'Changed')->set('bodyHtml', '<p>Changed</p>')->call('send')->assertRedirect($review);
    livewire(DraftsTable::class)->callAction(TestAction::make('deleteDraft')->table($draft))->assertNotified(__('filament/emails/composer.linked.title'));
    expect(fn () => resolve(SendAssistantEmailDraft::class)->execute($this->owner, ['draft_id' => $draft->id]))->toThrow(ValidationException::class)
        ->and(fn () => resolve(SendAgentEmailDraft::class)->execute($this->owner, $draft->id, null, new AgentConnection('Desk agent')))->toThrow(ValidationException::class);

    expect($draft->refresh()->subject)->toBe('Your renewal offer')
        ->and(Email::query()->count())->toBe(1)
        ->and(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and($this->requests)->toBe([]);

    ($this->approve)($enrollment)->assertHasNoErrors();

    expect(Email::query()->where('status', EmailStatus::DRAFT)->count())->toBe(0)
        ->and(Email::query()->where('status', EmailStatus::QUEUED)->count())->toBe(1)
        ->and(DB::table('sequence_messages')->sole()->draft_id)->toBeNull();
});

it('shows a member the message without the unsubscribe address of its recipient', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    $body = Enrollment::query()->findOrFail($enrollment->id)->prepared[$this->email]['body'];

    expect(preg_match('/unsubscribe><a href="([^"]+)"/', $body, $link))->toBe(1);
    ($this->recipients)($enrollment)->assertSeeHtml('data-approve-message')->assertSee('Unsubscribe from these emails')->assertDontSeeHtml($link[1]);
});

it('says when a message leaves, with a time only while that time is ahead', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->recipients)($enrollment)->assertSee('Soon after you approve')->assertDontSeeHtml('data-run-next');

    $this->travelTo('2027-01-04 20:00:00');
    ($this->recipients)($enrollment)->assertSee('After you approve, on or after Tue Jan 5, 2027 09:00 (UTC)');

    ($this->covered)();
    ($this->approve)($enrollment)->assertHasNoErrors();
    ($this->recipients)($enrollment)->assertSeeHtml('data-delivery-wait="pace"')->assertDontSeeHtml('data-run-next');

    $this->travelTo('2027-01-05 09:00:00');
    ($this->covered)();
    ($this->due)();
    ($this->recipients)($enrollment)->assertSee('Soon, with the next send of the mailbox');
});

it('approves only for the sender and only the revision that was shown', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($teammate, ['role' => 'admin']);
    $message = ($this->message)($enrollment);

    ($this->as)($teammate);
    ($this->recipients)($enrollment)->assertDontSeeHtml('data-approve-message')->assertDontSeeHtml('data-message-schedule')->assertSee(__('sequences::delivery.review_owner', ['name' => 'Olivia Owner']))
        ->call('approve', $enrollment->id, $message['id'], $message['revision'])->assertForbidden();
    ($this->as)($this->owner);
    ($this->approve)($enrollment, str_repeat('0', 64))->assertHasErrors('message');

    expect(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(0)
        ->and(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and(DB::table('sequence_messages')->sole()->approved_at)->toBeNull();
});

it('takes back an approved message that may no longer be sent when the worker hands it over', function (string $change): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();
    $mail = ($this->claim)();

    match ($change) {
        'plan revoked' => ($this->editor)()->call('revokePlan', DB::table('sequence_plan_approvals')->value('id'))->assertHasNoErrors(),
        'consent revoked' => ($this->editor)()->call('revokeConsent', DB::table('sequence_mailbox_consents')->value('id'))->assertHasNoErrors(),
        'reply detection lost' => $this->account->update(['inbound_gap_reason' => InboundCoverage::HISTORY_EXPIRED, 'inbound_gap_at' => now()]),
    };
    ($this->work)($mail);

    expect($this->requests)->toBe([])->and($mail->refresh()->status)->toBe(EmailStatus::CANCELLED);
})->with(['plan revoked', 'consent revoked', 'reply detection lost']);

it('forgets a refused approval, so the same text needs a fresh approval after a value changed and changed back', function (): void {
    $enrollment = ($this->ready)('draft', ['body' => '<p>Your quote is {{opportunity.amount}}.</p>'], ['amount' => 100]);
    ($this->due)();
    $shown = ($this->message)($enrollment);
    $this->renewal->update(['custom_attributes' => ['amount' => 120]]);

    ($this->approve)($enrollment, $shown['revision'])->assertHasErrors('message');

    $stored = DB::table('sequence_messages')->sole();
    expect([$stored->state, $stored->approved_at, $stored->approved_by])->toBe(['review', null, null])
        ->and(($this->state)($enrollment)[0])->toBe('review_needed');
    ($this->recipients)($enrollment)->assertSeeHtml('data-held-step')->assertDontSeeHtml('data-approve-message')->assertDontSeeHtml('data-approve-owner')
        ->assertSee(__('sequences::delivery.held_hint'));

    $this->renewal->update(['custom_attributes' => ['amount' => 100]]);
    $hold = Enrollment::query()->with('run')->findOrFail($enrollment->id)->heldStep();
    ($this->recipients)($enrollment)->call('review', $enrollment->id, $this->email, $hold->hold());
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and(($this->message)($enrollment)['revision'])->toBe($shown['revision'])
        ->and(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(0);
});

it('keeps the binding when the queued email is rescheduled in the outbox', function (): void {
    $enrollment = ($this->ready)();
    ($this->due)();
    $queued = ($this->mail)();

    livewire(OutboxTable::class)->assertActionVisible(TestAction::make('review')->table($queued))
        ->callAction(TestAction::make('reschedule')->table($queued), data: ['scheduled_for' => '2027-01-05 10:00:00']);
    ($this->outbox)();
    expect($this->requests)->toBe([])
        ->and(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(DB::table('sequence_messages')->sole()->email_id)->toBe($queued->id);

    $this->travelTo('2027-01-05 10:00:00');
    ($this->covered)();
    ($this->outbox)();

    expect($this->requests)->toHaveCount(1)
        ->and(($this->planned)($enrollment, $this->call))->toBe('2027-01-07');
});

it('waits and checks again while the outbox of the sender is full', function (): void {
    config(['email-integration.outbox.max_queued_per_user' => 0]);
    $enrollment = ($this->ready)();

    ($this->due)();

    $run = ($this->run)($enrollment);
    expect([$run['progress'], $run['automation'], $run['wait']])->toBe(['waiting', null, 'outbox_full'])
        ->and($run['row']->wake_at)->toBe('2027-01-04 09:01:00')
        ->and(Email::query()->count())->toBe(0);
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.wait_outbox_full'));

    config(['email-integration.outbox.max_queued_per_user' => 100]);
    $this->travel(1)->minutes();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(DB::table('sequence_messages')->count())->toBe(1);
});

it('tells the assistant what the message of a run needs, and proposes a pause only where the run takes one', function (string $state, string $tells, bool $pauses): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = match ($state) {
        'approval_needed' => tap(($this->ready)('draft'), fn () => ($this->due)()),
        'queued' => tap(($this->ready)(), fn () => ($this->due)()),
        'uncertain' => ($this->uncertain)()[0],
        'send_failed' => (function (): Enrollment {
            ($this->provider)(fn () => throw new GoogleServiceException('Invalid To header', 400));
            $enrollment = tap(($this->ready)(), fn () => ($this->due)());
            ($this->work)(($this->claim)(), final: true);

            return $enrollment;
        })(),
    };
    $run = ($this->list)($enrollment, 'assistant');
    $update = fn (array $change): ?string => json_decode(resolve(UpdateSequenceRunTool::class)->setTurnId((string) Str::ulid())->handle(new Request(['records' => [[
        'enrollment_id' => $enrollment->id, 'step_id' => $run['step_id'], 'revision' => $run['revision'], ...$change,
    ]]])), true)['error'] ?? null;

    expect([$run['automation_hold']['reason'] ?? $run['state']])->toBe([$state])
        ->and($update(['command' => 'sent', 'at' => '2027-01-04T10:00:00+00:00']))
        ->toContain($tells, 'Recipients tab')->not->toContain('Settings tab', 'task is created', 'approval_needed', 'send_failed', 'automation_held')
        ->and($update(['command' => 'paused', 'reason' => 'Away']) === null)->toBe($pauses)
        ->and($update(['command' => 'stopped', 'reason' => 'Changed plans']))->toBeNull();
})->with([
    'a message waiting for approval' => ['approval_needed', 'No tool can edit or approve it', true],
    'a queued message' => ['queued', 'moves on once the email is recorded as sent', true],
    'a failed send' => ['send_failed', 'checks again', false],
    'an uncertain send' => ['uncertain', 'marks it as sent', false],
]);

it('names the state of the message on the record panel, with a link to the run', function (string $mode, string $state): void {
    $enrollment = ($this->ready)($mode);
    ($this->due)();

    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])
        ->assertSeeInOrder([__("sequences::progress.$state"), 'Send the offer'])
        ->assertDontSee(__('sequences::progress.waiting'))
        ->assertSeeHtml(EditSequence::getUrl(['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id]));
})->with([['draft', 'approval_needed'], ['automatic', 'queued']]);

it('shows the message and its state on every surface, and none of them can approve it', function (string $surface): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();

    $run = ($this->list)($enrollment, $surface);

    expect($run['state'])->toBe('approval_needed')
        ->and($run['delivery'])->toBe(['state' => 'review', 'sender' => 'olivia@acme.test', 'recipient' => 'lee@northwind.test', 'error' => null])
        ->and($run['message']['subject'])->toBe('Your renewal offer')
        ->and($run['outcomes'])->toBe(['skipped']);
    ($this->as)($this->owner);
    $this->withToken($this->owner->createToken('Desk agent', ['read', 'create', 'update', 'email:send'])->plainTextToken);
    auth()->forgetGuards();
    $this->patchJson('/api/v1/sequences/runs', ['records' => [[
        'enrollment_id' => $enrollment->id, 'step_id' => $this->email, 'revision' => $run['revision'], 'command' => 'approved', 'request_id' => 'approve-1',
    ]]])->assertJsonMissingPath('data.0.id');
    expect(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(0);
})->with(['rest', 'mcp', 'assistant']);

it('sends the text that is current after a refusal and a changed value', function (string $mode): void {
    [$enrollment, $mail] = ($this->refused)($mode, ['body' => '<p>Your quote is {{opportunity.amount}}.</p>'], ['amount' => 100]);
    $this->renewal->update(['custom_attributes' => ['amount' => 120]]);

    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    $hold = Enrollment::query()->with('run')->findOrFail($enrollment->id)->heldStep();
    ($this->recipients)($enrollment)->call('review', $enrollment->id, $this->email, $hold->hold())->assertHasNoErrors();
    ($this->due)();
    $current = Enrollment::query()->findOrFail($enrollment->id)->prepared[$this->email]['body'];
    if ($mode === 'draft') {
        expect(($this->message)($enrollment)['body'])->toContain('Your quote is $120.00.')->toBe(preg_replace('/ href="[^"]*unsubscribe[^"]*"/', '', $current));
        ($this->approve)($enrollment)->assertHasNoErrors();
    }
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(2)
        ->and($this->requests[1]['body_html'])->toBe($current)->not->toBe($this->requests[0]['body_html'])
        ->and($this->requests[1]['rfc_message_id'])->toBe($this->requests[0]['rfc_message_id'])
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(Email::query()->count())->toBe(1)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
})->with(['draft', 'automatic']);

it('makes no provider call when the stored email is not the prepared message', function (string $part): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $mail = ($this->mail)();
    $current = Enrollment::query()->findOrFail($enrollment->id)->prepared[$this->email]['body'];
    match ($part) {
        'body' => $mail->body()->update(['body_html' => '<p>Another text.</p>']),
        'subject' => $mail->forceFill(['subject' => 'Another subject'])->save(),
        'recipient' => $mail->participants()->where('role', 'to')->update(['email_address' => 'someone@elsewhere.test']),
        'copy' => $mail->participants()->create(['email_address' => 'someone@elsewhere.test', 'role' => 'cc']),
    };

    expect(($this->work)(($this->claim)()))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($mail->refresh()->status)->toBe(EmailStatus::CANCELLED);
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(Email::query()->count())->toBe(1);
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->toMatchArray(['subject' => 'Your renewal offer', 'body_html' => $current, 'to' => [['email' => 'lee@northwind.test', 'name' => null]], 'cc' => [], 'bcc' => []]);
})->with(['body', 'subject', 'recipient', 'copy']);

it('sends a message whose body holds an image', function (): void {
    $enrollment = ($this->ready)('automatic', ['body' => '<p>Hello<br>see <img src="https://northwind.test/offer.png" alt="Offer"></p>']);
    ($this->due)();

    ($this->outbox)();

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['body_html'])->toContain('https://northwind.test/offer.png')
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('cancels the email a changed sender leaves behind, and never sends it', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $old = ($this->mail)();
    $second = ($this->moveSender)();
    ($this->outbox)();
    expect(($this->state)($enrollment))->toBe(['automation_held', 'send_failed', 'failed'])
        ->and(($this->stored)($enrollment)->handed_at)->toBeNull();

    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued']);
    $new = Email::query()->where('connected_account_id', $second->id)->sole();
    expect(($this->stored)($enrollment)->email_id)->toBe($new->id)
        ->and($old->refresh()->status)->toBe(EmailStatus::CANCELLED);
    ($this->work)(($this->claim)($new));
    expect($this->requests)->toHaveCount(1)
        ->and($new->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);

    $this->account->update(['status' => EmailAccountStatus::ACTIVE]);
    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->assertCanNotSeeTableRecords([$old]);
    DB::table('emails')->where('id', $old->id)->update(['status' => EmailStatus::FAILED->value]);
    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->callAction([['name' => 'retry', 'context' => ['table' => true, 'recordKey' => $old->id]]])
        ->assertNotified(Notification::make()->danger()->title(__('filament/pages/email-outbox.notifications.refused'))->body(__('sequences::delivery.orphan_refused')));
    expect($old->refresh()->status)->toBe(EmailStatus::FAILED);

    DB::table('emails')->where('id', $old->id)->update(['status' => EmailStatus::QUEUED->value, 'scheduled_for' => null]);
    expect(($this->work)(($this->claim)($old)))->toBeNull()
        ->and($this->requests)->toHaveCount(1)
        ->and($this->lookups)->toBe([])
        ->and($old->refresh()->status)->toBe(EmailStatus::CANCELLED);
});

it('moves a refused message to the new sender, and only looks it up once that send is in doubt', function (bool $accepted): void {
    [$enrollment, $old] = ($this->refused)();
    $second = ($this->moveSender)();
    if (! $accepted) {
        ($this->provider)(fn () => throw new RuntimeException('Connection reset by peer'));
    }

    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued']);
    $new = Email::query()->where('connected_account_id', $second->id)->sole();
    expect($old->refresh()->status)->toBe(EmailStatus::CANCELLED);
    $claimed = ($this->claim)($new);
    ($this->work)($claimed);
    ($this->work)($claimed);
    ($this->work)($claimed);

    expect($this->requests)->toHaveCount(2)
        ->and($this->requests[1]['rfc_message_id'])->toBe($new->rfc_message_id)
        ->and($this->lookups)->toBe($accepted ? [] : [$new->rfc_message_id])
        ->and($new->refresh()->status)->toBe($accepted ? EmailStatus::SENT : EmailStatus::FAILED);
    $accepted
        ? expect(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
        : expect(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);
})->with(['the new sender is accepted' => true, 'the new sender times out' => false]);

it('refuses to cancel in the outbox a message that may already have left', function (): void {
    [$enrollment, $mail] = ($this->handedOver)();
    Email::query()->whereKey($mail->id)->update(['status' => EmailStatus::QUEUED]);

    livewire(OutboxTable::class)->callAction(TestAction::make('cancel')->table($mail))
        ->assertNotified(Notification::make()->danger()->title(__('filament/pages/email-outbox.notifications.refused'))->body(__('sequences::delivery.cancel_refused')));

    expect($mail->refresh()->status)->toBe(EmailStatus::QUEUED)
        ->and(($this->stored)($enrollment)->state)->toBe('sending');
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->lookups)->toBe([$mail->rfc_message_id])
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);
});

it('keeps a message in review when its failed email is retried in the outbox', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)('draft', ['body' => '<p>Your quote is {{opportunity.amount}}.</p>'], ['amount' => 100]);
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();
    $mail = ($this->mail)();
    $this->account->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]);
    ($this->outbox)();
    $this->account->update(['status' => EmailAccountStatus::ACTIVE]);
    $this->renewal->update(['custom_attributes' => ['amount' => 120]]);
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    $hold = Enrollment::query()->with('run')->findOrFail($enrollment->id)->heldStep();
    ($this->recipients)($enrollment)->call('review', $enrollment->id, $this->email, $hold->hold())->assertHasNoErrors();
    ($this->due)();
    expect(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and($mail->refresh()->status)->toBe(EmailStatus::FAILED);

    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->callAction([['name' => 'retry', 'context' => ['table' => true, 'recordKey' => $mail->id]]])
        ->assertNotified(Notification::make()->danger()->title(__('filament/pages/email-outbox.notifications.refused'))->body(__('sequences::delivery.retry_refused')));
    expect($mail->refresh()->status)->toBe(EmailStatus::FAILED);

    DB::table('emails')->where('id', $mail->id)->update(['status' => EmailStatus::QUEUED->value, 'scheduled_for' => null]);
    expect(($this->work)(($this->claim)()))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($mail->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and(($this->message)($enrollment)['canApprove'])->toBeTrue();

    ($this->approve)($enrollment)->assertHasNoErrors();
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['body_html'])->toBe(Enrollment::query()->findOrFail($enrollment->id)->prepared[$this->email]['body'])
        ->and(Email::query()->count())->toBe(1);
});

it('queues the message again when the run resumes after a doubtful reply arrived between the claim and the worker', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $reply = ($this->earlier)();
    $claimed = ($this->claim)();
    $reply(FetchedEmailData::AUTOMATIC_REPLY);
    expect(($this->state)($enrollment)[0])->toBe('match_needed')
        ->and(($this->work)($claimed))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::CANCELLED);

    ($this->recipients)($enrollment)->call('declineMatch', $enrollment->id, (string) $enrollment->refresh()->pendingSignal())->assertHasNoErrors();
    ($this->covered)();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::QUEUED);
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('writes nothing when it looks again at a queued message that is in order', function (): void {
    $enrollment = ($this->ready)();
    ($this->due)();
    $mail = ($this->mail)();
    $rows = fn (): array => [
        DB::table('sequence_run_events')->count(), DB::table('sequence_messages')->count(), Email::query()->count(),
        ($this->stored)($enrollment)->updated_at, $mail->refresh()->updated_at->toDateTimeString(), $mail->status,
    ];
    $before = $rows();
    expect(($this->run)($enrollment)['row']->wake_at)->toBe('2027-01-04 09:15:00');

    $this->travel(15)->minutes();
    ($this->covered)();
    ($this->due)();

    expect($rows())->toBe($before)
        ->and(($this->run)($enrollment)['row']->wake_at)->toBe('2027-01-04 09:30:00')
        ->and(($this->state)($enrollment))->toBe(['queued', null, 'queued']);
});

it('refuses the approval of an outdated revision while the mailbox is behind', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    $this->travel(30)->minutes();

    ($this->approve)($enrollment, str_repeat('0', 64))->assertHasErrors(['message' => __('sequences::work.approval_changed')]);

    expect(($this->stored)($enrollment)->approved_at)->toBeNull()
        ->and(($this->events)($enrollment, 'message_approved'))->toBe(0);
});

it('sends an approved message once after a look at its run failed for a moment', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();
    $fails = true;
    SequenceMessage::retrieved(function () use (&$fails): void {
        if ($fails) {
            $fails = false;
            throw new RuntimeException('The database connection was lost.');
        }
    });

    $this->travel(15)->minutes();
    ($this->covered)();
    ($this->due)();

    expect($fails)->toBeFalse()
        ->and(($this->events)($enrollment, 'retrying'))->toBe(1)
        ->and(($this->state)($enrollment))->toBe(['queued', null, 'queued']);
    ($this->work)(($this->claim)());
    $this->travel(1)->minutes();
    ($this->due)();

    expect($this->requests)->toHaveCount(1)
        ->and(($this->stored)($enrollment)->state)->toBe('sent')
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
        ->and(($this->events)($enrollment, 'message_approved'))->toBe(1);
});

it('keeps an approved message queued when a look finds the mailbox behind', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();

    $this->travel(15)->minutes();
    ($this->due)();

    expect(($this->run)($enrollment)['wait'])->toBe('outbox');
    ($this->covered)();
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and(($this->stored)($enrollment)->state)->toBe('sent')
        ->and(($this->events)($enrollment, 'message_approved'))->toBe(1);
});

it('alerts only the owner of a run when :dataset', function (Closure $stuck, string $title): void {
    $this->workspace->users()->attach(User::factory()->create(['current_workspace_id' => $this->workspace->id]), ['role' => 'admin']);
    $enrollment = $stuck->call($this);

    $row = DB::table('notifications')->sole();
    expect([$row->notifiable_id, $row->workspace_id, $row->reason])->toBe([$this->owner->id, $this->workspace->id, 'requested']);
    livewire(AppDatabaseNotifications::class)->assertSee($title)->assertSee('Renewal follow-up')
        ->assertSeeHtml('enrollment='.$enrollment->id);
})->with([
    'an email waits for approval' => [function (): Enrollment {
        $enrollment = ($this->ready)('draft');
        ($this->due)();

        return $enrollment;
    }, 'Approve the email for Northwind renewal'],
    'the provider refuses an email' => [fn (): Enrollment => ($this->refused)()[0], 'A step for Northwind renewal is on hold'],
    'a reply may be automatic' => [function (): Enrollment {
        $enrollment = ($this->ready)('draft');
        $reply = ($this->earlier)();
        $this->travel(1)->hours();
        $reply(FetchedEmailData::AUTOMATIC_REPLY);

        return $enrollment;
    }, 'Answer a question about Northwind renewal'],
]);

it('keeps one alert for a sequence and counts the recipients that wait', function (): void {
    ($this->ready)('draft');
    $kim = People::factory()->for($this->workspace)->create(['name' => 'Kim Ito', 'custom_attributes' => ['emails' => ['kim@northwind.test']]]);
    $second = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind upsell', 'contact_id' => $kim->id]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$second->id => 'opportunity'])
        ->call('recipient', $second->id, $kim->id)->call('start')->assertHasNoErrors();
    expect(Enrollment::query()->count())->toBe(2);

    ($this->due)();

    expect(DB::table('notifications')->count())->toBe(1);
    livewire(AppDatabaseNotifications::class)->assertSee('2 recipients need a decision')->assertSeeHtml('status=decision');

    ($this->stop)(Enrollment::query()->where('target_id', $second->id)->sole());

    livewire(AppDatabaseNotifications::class)->assertDontSee('2 recipients need a decision')->assertSee('Approve the email for Northwind renewal');
});

it('takes an alert out of the Inbox once its owner has :dataset', function (Closure $decide): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    livewire(AppDatabaseNotifications::class)->assertSee('Approve the email for Northwind renewal');

    $decide->call($this, $enrollment);

    livewire(AppDatabaseNotifications::class)->assertDontSee('Approve the email for Northwind renewal');
    expect(DB::table('notifications')->sole()->archived_at)->not->toBeNull();
})->with([
    'approved the email' => [fn (Enrollment $row) => ($this->approve)($row)->assertHasNoErrors()],
    'stopped the run' => [fn (Enrollment $row) => ($this->stop)($row)],
    'paused the run' => [fn (Enrollment $row) => ($this->controls)($row)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors()],
]);

it('brings a read alert back as unread when another recipient needs a decision', function (): void {
    ($this->ready)('draft');
    ($this->due)();
    $this->owner->notifications()->update(['read_at' => now()]);

    $this->owner->notify(new DecisionNeededNotification($this->sequence, $this->owner->id, DecisionNeededNotification::RUNS));

    expect(DB::table('notifications')->sole()->read_at)->toBeNull();
});

it('sends no alert about a run that was decided before the queue reached it', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    DB::table('notifications')->delete();
    ($this->stop)($enrollment);

    $this->owner->notify(new DecisionNeededNotification($this->sequence, $this->owner->id, DecisionNeededNotification::RUNS));

    expect(DB::table('notifications')->count())->toBe(0);
});
