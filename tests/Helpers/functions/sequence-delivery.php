<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Livewire\Chat\ProposalCard;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Tools\Sequences\ListSequenceRunsTool;
use Relaticle\EmailIntegration\Actions\LinkEmailAction;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\DeliveryReport;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Data\MailBackfillPage;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Enums\MailboxImportPass;
use Relaticle\EmailIntegration\Jobs\InitialEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\EmailSendingService;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSuppression;

/** @return Closure(): void */
function sequenceDeliveryFixture(): Closure
{
    return function (): void {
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
        $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'email_address' => 'olivia@acme.test',
            'sync_cursor' => 'cursor', 'last_synced_at' => now(), 'inbound_covered_at' => now(),
        ])->refresh());
        $this->covered = fn () => $this->account->update(['last_synced_at' => now(), 'inbound_covered_at' => now()]);
        $this->email = (string) Str::ulid();
        $this->call = (string) Str::ulid();
        $this->settings = [];
        $this->steps = fn (string $mode = 'automatic', array $email = []): array => [
            ['id' => $this->email, 'kind' => 'email', 'title' => 'Send the offer', 'mode' => $mode, 'subject' => 'Your renewal offer', 'body' => '<p>Hello, the offer is attached.</p>', 'gap' => 0, ...$email],
            ['id' => $this->call, 'kind' => 'task', 'title' => 'Call about the offer', 'gap' => 2, 'unit' => 'business'],
        ];
        $this->editor = fn (): Testable => livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id]);
        $this->person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'custom_attributes' => ['emails' => ['lee@northwind.test']]]);
        $this->renewal = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $this->person->id]);
        $this->ready = function (string $mode = 'automatic', array $email = [], array $values = []): Enrollment {
            $this->renewal->update(['custom_attributes' => $values]);
            $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => ($this->steps)($mode, $email), ...$this->settings], 0);
            resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
            $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
            $editor = ($this->editor)();
            $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
            ($this->editor)()->call('consent', $this->account->id)->assertHasNoErrors();
            livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->renewal->id => 'opportunity'])
                ->call('recipient', $this->renewal->id, $this->person->id)->set("rows.{$this->renewal->id}.address", 'lee@northwind.test')
                ->call('start')->assertHasNoErrors();

            return Enrollment::query()->where('target_id', $this->renewal->id)->sole();
        };
        $this->due = fn () => $this->artisan('sequences:run-due')->assertSuccessful();
        $this->outbox = fn () => $this->artisan('email:dispatch-outbox')->assertSuccessful();
        $this->recipients = fn (Enrollment $row): Testable => livewire(Recipients::class, ['sequenceId' => $row->sequence_id, 'enrollment' => $row->id]);
        $this->run = function (Enrollment $row): array {
            ($this->as)($this->owner);

            return ($this->recipients)($row)->viewData('progress') + [
                'row' => DB::table('sequence_runs')->where('id', $row->run_id)->first(),
                'progress' => Enrollment::query()->with('run')->findOrFail($row->id)->progressState(),
            ];
        };
        $this->retry = fn (Enrollment $row): Testable => ($this->recipients)($row)
            ->call('retry', $row->id, DB::table('sequence_runs')->where('id', $row->run_id)->value('step_id'), DB::table('sequence_runs')->where('id', $row->run_id)->value('expected_event'));
        $this->list = function (Enrollment $row, string $surface): array {
            if ($surface === 'assistant') {
                return json_decode(resolve(ListSequenceRunsTool::class)->handle(new Request(['enrollment_id' => $row->id])), true, flags: JSON_THROW_ON_ERROR)['data'][0];
            }
            $this->withToken($this->owner->createToken('Desk agent', ['read'])->plainTextToken);
            auth()->forgetGuards();

            return $surface === 'rest'
                ? $this->getJson('/api/v1/sequences/runs?enrollment_id='.$row->id)->assertOk()->json('data.0')
                : $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                    'params' => ['name' => 'list-sequence-runs-tool', 'arguments' => ['enrollment_id' => $row->id]],
                ])->assertOk()->assertJsonMissingPath('error')->json('result.structuredContent.data.0');
        };
        $this->message = fn (Enrollment $row): ?array => ($this->run)($row)['message'];
        $this->approve = function (Enrollment $row, ?string $revision = null): Testable {
            $message = ($this->message)($row);

            return ($this->recipients)($row)->call('approve', $row->id, $message['id'], $revision ?? $message['revision']);
        };
        $this->mail = fn (): ?Email => Email::query()->where('workspace_id', $this->workspace->id)->where('creation_source', EmailCreationSource::SEQUENCE)->whereNot('status', EmailStatus::DRAFT)->first();
        $this->requests = [];
        $this->lookups = [];
        $this->provider = function (?Closure $send = null, ?Closure $find = null): void {
            $service = Mockery::mock(MailServiceInterface::class);
            $service->shouldReceive('sendMessage')->andReturnUsing(function (array $data) use ($send): array {
                $this->requests[] = $data;

                return $send instanceof Closure ? $send($data) : ['provider_message_id' => 'provider-'.count($this->requests), 'thread_id' => 'thread-offer', 'rfc_message_id' => $data['rfc_message_id']];
            });
            $service->shouldReceive('findSentMessage')->andReturnUsing(function (string $id) use ($find): ?array {
                $this->lookups[] = $id;

                return $find instanceof Closure ? $find($id) : null;
            });
            $factory = Mockery::mock(MailServiceFactoryInterface::class);
            $factory->shouldReceive('make')->andReturn($service);
            app()->instance(MailServiceFactoryInterface::class, $factory);
        };
        ($this->provider)();
        $this->claim = function (?Email $mail = null): Email {
            ($this->outbox)();

            return tap($mail?->refresh() ?? ($this->mail)(), fn (Email $email) => expect($email->status)->toBe(EmailStatus::SENDING));
        };
        $this->work = function (Email $email, bool $final = false): ?Throwable {
            $job = new SendEmailJob($email->id);
            try {
                $job->handle(resolve(EmailSendingService::class), resolve(LinkEmailAction::class));
            } catch (Throwable $error) {
                if ($final) {
                    $job->failed($error);
                }

                return $error;
            }

            return null;
        };
        $this->controls = fn (Enrollment $row): Testable => livewire(StepControls::class, ['enrollmentId' => $row->id, 'progress' => true]);
        $this->stop = fn (Enrollment $row): Testable => ($this->controls)($row)->set('reason', 'Changed plans')->call('apply', 'stopped')->assertHasNoErrors();
        $this->state = function (Enrollment $row): array {
            $run = ($this->run)($row);

            return [$run['progress'], $run['automation'], $run['message']['state'] ?? null];
        };
        $this->uncertain = function (): array {
            Bus::fake([SendEmailJob::class]);
            ($this->provider)(fn () => throw new RuntimeException('Connection reset by peer'));
            $enrollment = ($this->ready)();
            ($this->due)();
            $mail = ($this->claim)();
            expect(($this->work)($mail))->toBeInstanceOf(RuntimeException::class)
                ->and(($this->work)($mail))->toBeNull();

            return [$enrollment, $mail];
        };
        $this->settle = fn (Enrollment $row, string $choice, ?string $at = null): Testable => ($this->recipients)($row)
            ->call('settle', $row->id, ($this->message)($row)['id'], $choice, $at);
        $this->planned = fn (Enrollment $row, string $stepId): string => Date::parse(DB::table('sequence_step_runs')->where('run_id', $row->run_id)->where('step_id', $stepId)->value('planned_at'), 'UTC')->toDateString();
        $this->events = fn (Enrollment $row, string $reason): int => DB::table('sequence_run_events')->where('run_id', $row->run_id)->where('reason', $reason)->count();
        $this->stored = fn (Enrollment $row): object => DB::table('sequence_messages')->where('run_id', $row->run_id)->sole();
        $this->moveSender = function (): ConnectedAccount {
            $this->account->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]);
            $second = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
                'workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'email_address' => 'olivia.second@acme.test',
                'sync_cursor' => 'cursor', 'last_synced_at' => now(), 'inbound_covered_at' => now(),
            ])->refresh());
            $editor = ($this->editor)();
            $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
            ($this->editor)()->call('consent', $second->id)->assertHasNoErrors();

            return $second;
        };
        $this->refused = function (string $mode = 'automatic', array $email = [], array $values = [], int $status = 400): array {
            Bus::fake([SendEmailJob::class]);
            ($this->provider)(fn () => throw new GoogleServiceException('Refused by the provider', $status));
            $enrollment = ($this->ready)($mode, $email, $values);
            ($this->due)();
            if ($mode === 'draft') {
                ($this->approve)($enrollment)->assertHasNoErrors();
            }
            $mail = ($this->claim)();
            expect(($this->work)($mail, final: true))->toBeInstanceOf(GoogleServiceException::class)
                ->and(($this->state)($enrollment))->toBe(['automation_held', 'send_failed', 'failed']);
            ($this->provider)();

            return [$enrollment, $mail];
        };
        $this->handedOver = function (): array {
            Bus::fake([SendEmailJob::class]);
            ($this->provider)(fn () => throw new RuntimeException('Connection reset by peer'));
            $enrollment = ($this->ready)();
            ($this->due)();
            $mail = ($this->claim)();
            expect(($this->work)($mail))->toBeInstanceOf(RuntimeException::class)
                ->and([($this->stored)($enrollment)->state, $mail->refresh()->status])->toBe(['sending', EmailStatus::SENDING]);

            return [$enrollment, $mail];
        };
        $this->earlier = function (Enrollment $row): Closure {
            $thread = fn (EmailDirection $direction, string $id, ?string $automatic = null): Email => resolve(StoreEmailAction::class)->execute($this->account, new FetchedEmailData(
                providerMessageId: $id, rfcMessageId: "<$id@mail.test>", threadId: 'thread-earlier', inReplyTo: null, subject: 'Earlier note', snippet: 'Hello', sentAt: now(),
                direction: $direction, folder: $direction === EmailDirection::OUTBOUND ? EmailFolder::Sent : EmailFolder::Inbox, hasAttachments: false, isRead: false, bodyText: 'Hello', bodyHtml: null,
                participants: [
                    ['email_address' => $direction === EmailDirection::OUTBOUND ? 'olivia@acme.test' : 'lee@northwind.test', 'name' => null, 'role' => 'from'],
                    ['email_address' => $direction === EmailDirection::OUTBOUND ? 'lee@northwind.test' : 'olivia@acme.test', 'name' => null, 'role' => 'to'],
                ], attachments: [], automatic: $automatic,
            ));
            $this->travel(-1)->minutes();
            $sent = $thread(EmailDirection::OUTBOUND, 'earlier-1');
            $this->travel(1)->minutes();
            ($this->recipients)($row)->call('link', $row->id, $sent->id)->assertHasNoErrors();

            return fn (?string $automatic = null): Email => $thread(EmailDirection::INBOUND, 'reply-1', $automatic);
        };
    };
}

/** @return Closure(): void */
function sequenceDeliverySafetyFixture(): Closure
{
    return function (): void {
        $this->travelTo('2027-01-04 09:00:00');
        $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
        $this->workspace = $this->owner->currentWorkspace;
        $this->as = function (User $user): User {
            auth()->forgetGuards();
            $this->actingAs($user);
            Filament::setTenant($user->currentWorkspace);

            return $user;
        };
        ($this->as)($this->owner);
        $this->member = function (WorkspaceRole $role, string $name): User {
            $member = User::factory()->create(['name' => $name, 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
            $this->workspace->users()->attach($member, ['role' => $role->value]);

            return $member;
        };
        $this->mailbox = fn (User $user, array $state = []): ConnectedAccount => ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id, 'user_id' => $user->id, 'email_address' => Str::slug($user->name).'@acme.test',
            'sync_cursor' => 'old-cursor', 'last_synced_at' => now(), 'inbound_covered_at' => now(), ...$state,
        ])->refresh());
        $this->account = ($this->mailbox)($this->owner);
        $this->auto = (string) Str::ulid();
        $this->manual = (string) Str::ulid();
        $this->steps = fn (array $order = ['auto', 'manual'], array $auto = []): array => array_map(fn (string $key): array => [
            'auto' => ['id' => $this->auto, 'kind' => 'email', 'title' => 'Send the offer', 'mode' => 'automatic', 'subject' => 'Your renewal offer', 'body' => '<p>Hello, the offer is attached.</p>', ...$auto],
            'manual' => ['id' => $this->manual, 'kind' => 'email', 'title' => 'Write a personal note', 'subject' => 'A personal note', 'body' => '<p>Hello again.</p>'],
        ][$key] + ['gap' => $key === $order[0] ? 0 : 2], $order);
        $this->publish = function (?array $steps = null): Sequence {
            $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => $steps ?? ($this->steps)()], 0);
            resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);

            return $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
        };
        $this->editor = fn (): Testable => livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id]);
        $this->activate = function (): Testable {
            $editor = ($this->editor)();

            return $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
        };
        $this->consent = fn (ConnectedAccount $mailbox): Testable => ($this->editor)()->call('consent', $mailbox->id)->assertHasNoErrors();
        $this->person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'custom_attributes' => ['emails' => ['lee@northwind.test']]]);
        $this->renewal = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $this->person->id]);
        $this->expansion = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind expansion', 'contact_id' => $this->person->id]);
        $this->dialog = fn (Opportunity $opportunity): Testable => livewire(EnrollRecords::class)
            ->dispatch('preview-sequence', sources: [$opportunity->id => 'opportunity'])
            ->call('recipient', $opportunity->id, $this->person->id)->set("rows.$opportunity->id.address", 'lee@northwind.test');
        $this->preview = fn (Opportunity $opportunity): object => ($this->dialog)($opportunity)->viewData('previews')[$opportunity->id];
        $this->enroll = function (Opportunity $opportunity): Enrollment {
            ($this->dialog)($opportunity)->call('start')->assertHasNoErrors();
            $enrollment = Enrollment::query()->where('target_id', $opportunity->id)->sole();
            if ($enrollment->run->state === 'pending') {
                livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id])->call('resolve', $enrollment->id, true)->assertHasNoErrors();
            }

            return $enrollment->refresh();
        };
        $this->ready = function (?array $steps = null): Enrollment {
            ($this->publish)($steps);
            ($this->activate)();
            ($this->consent)($this->account);

            return ($this->enroll)($this->renewal);
        };
        $this->readyFrom = function (User $user, array $mailbox): array {
            $chosen = ($this->mailbox)($user, $mailbox);
            ($this->publish)();
            ($this->activate)();
            foreach ([$this->account, $chosen] as $allowed) {
                ($this->consent)($allowed);
            }
            ($this->dialog)($this->renewal)->set("rows.{$this->renewal->id}.mailboxId", $chosen->id)->call('start')->assertHasNoErrors();

            return [Enrollment::query()->where('target_id', $this->renewal->id)->sole(), $chosen];
        };
        $this->due = fn () => $this->artisan('sequences:run-due')->assertSuccessful();
        $this->recipients = fn (Enrollment $row): Testable => livewire(Recipients::class, ['sequenceId' => $row->sequence_id, 'enrollment' => $row->id]);
        $this->run = function (Enrollment $row): array {
            ($this->as)($this->owner);
            $this->withoutToken();

            return ($this->recipients)($row)->viewData('progress') + [
                'row' => DB::table('sequence_runs')->where('id', $row->run_id)->first(),
                'progress' => Enrollment::query()->with('run')->findOrFail($row->id)->progressState(),
            ];
        };
        $this->held = fn (Enrollment $row): ?string => ($this->run)($row)['automation'];
        $this->progress = fn (Enrollment $row): string => ($this->run)($row)['progress'];
        $this->retry = fn (Enrollment $row): Testable => ($this->recipients)($row)
            ->call('retry', $row->id, DB::table('sequence_runs')->where('id', $row->run_id)->value('step_id'), DB::table('sequence_runs')->where('id', $row->run_id)->value('expected_event'));
        $this->again = function (Enrollment $row): ?string {
            ($this->retry)($row)->assertHasNoErrors();
            ($this->due)();

            return ($this->held)($row);
        };
        $this->effects = fn (): array => [Task::query()->count(), DB::table('emails')->count(), DB::table('sequence_tasks')->count(), DB::table('sequence_run_events')->count()];
        $this->sync = function (ConnectedAccount $account, array $ids = []): void {
            $cursor = (string) $account->refresh()->sync_cursor;
            syncDeltaOf($account, $ids, $cursor, $ids === [] ? 'cursor-'.Str::random(6) : $cursor);
        };
        $this->mail = fn (string $thread, EmailDirection $direction, array $state = []): FetchedEmailData => new FetchedEmailData(
            providerMessageId: $state['id'] ?? (string) Str::ulid(), rfcMessageId: '<'.Str::ulid().'@mail.test>', threadId: $thread, inReplyTo: null,
            subject: $state['subject'] ?? 'Your renewal offer', snippet: 'Thanks, let us talk.', sentAt: $state['sent_at'] ?? now(), direction: $direction,
            folder: $direction === EmailDirection::OUTBOUND ? EmailFolder::Sent : EmailFolder::Inbox, hasAttachments: false, isRead: false,
            bodyText: 'Thanks, let us talk.', bodyHtml: null,
            participants: [
                ['email_address' => $state['from'] ?? ($direction === EmailDirection::OUTBOUND ? $this->account->email_address : 'Lee@Northwind.test'), 'name' => null, 'role' => 'from'],
                ['email_address' => $direction === EmailDirection::OUTBOUND ? ($state['to'] ?? 'lee@northwind.test') : $this->account->email_address, 'name' => null, 'role' => 'to'],
            ],
            attachments: [], automatic: $state['automatic'] ?? null, report: $state['report'] ?? null,
        );
        $this->store = fn (FetchedEmailData $data): Email => resolve(StoreEmailAction::class)->execute($this->account, $data);
        $this->linked = function (Enrollment $row, string $thread, array $state = []): Email {
            $sent = ($this->store)(($this->mail)($thread, EmailDirection::OUTBOUND, $state));
            ($this->recipients)($row)->call('link', $row->id, $sent->id)->assertHasNoErrors();

            return $sent;
        };
        $this->report = fn (string $thread, ?array $recipients): Email => ($this->store)(($this->mail)($thread, EmailDirection::INBOUND, [
            'from' => 'mailer-daemon@googlemail.com', 'subject' => 'Delivery Status Notification (Failure)',
            'automatic' => FetchedEmailData::AUTOMATIC_REPORT, 'report' => $recipients === null ? null : new DeliveryReport($recipients),
        ]));
        $this->suppress = fn (string $address = 'lee@northwind.test') => resolve(SuppressAddress::class)->execute($this->workspace, $address, SequenceSuppression::UNSUBSCRIBED, 'test:'.Str::ulid());
        $this->optOut = fn () => resolve(SuppressAddress::class)->execute($this->workspace, 'lee@northwind.test', SequenceSuppression::OPTED_OUT, 'member:'.Str::ulid());
        $this->suppressions = fn (): Collection => DB::table('sequence_suppressions')->where('workspace_id', $this->workspace->id)->get();
        $this->token = fn (string $address = 'lee@northwind.test'): string => Str::afterLast(UnsubscribeLink::for($this->workspace, $address), '/');
        $this->record = fn (Opportunity $opportunity): array => [
            'sequence_id' => $this->sequence->id, 'source_type' => 'opportunity', 'source_id' => $opportunity->id,
            'recipient_id' => $this->person->id, 'address' => 'lee@northwind.test',
        ];
        $this->command = fn (Enrollment $row, string $command, array $extra = []): array => [
            'enrollment_id' => $row->id, 'step_id' => DB::table('sequence_runs')->where('id', $row->run_id)->value('step_id'),
            'revision' => DB::table('sequence_run_events')->where('run_id', $row->run_id)->count(), 'command' => $command, ...$extra,
        ];
        $this->surface = function (string $surface, string $tool, array $record): array {
            if ($surface === 'assistant') {
                $result = json_decode(resolve("Relaticle\\Chat\\Tools\\Sequences\\{$tool}Tool")->handle(new Request(['records' => [$record]])), true, flags: JSON_THROW_ON_ERROR);
                if (! isset($result['pending_action_id'])) {
                    return $result['data'][0] ?? $result;
                }
                livewire(ProposalCard::class)->call('setActive', $result['pending_action_id'])->call('createCurrent')->assertHasNoErrors();

                return PendingAction::findOrFail($result['pending_action_id'])->result_data;
            }
            $this->withToken($this->owner->createToken('Desk agent', ['read', 'create', 'update', 'email:send'])->plainTextToken);
            auth()->forgetGuards();
            $record += $tool === 'PreviewEnrollment' ? [] : ['request_id' => (string) Str::ulid()];
            if ($surface === 'mcp') {
                return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                    'params' => ['name' => Str::kebab($tool).'-tool', 'arguments' => ['records' => [$record]]],
                ])->assertOk()->assertJsonMissingPath('error')->json('result.structuredContent.data.0');
            }
            [$method, $path] = match ($tool) {
                'PreviewEnrollment' => ['POST', '/preview'], 'EnrollRecords' => ['POST', '/enroll'], 'UpdateSequenceRun' => ['PATCH', '/runs'],
            };

            return $this->json($method, '/api/v1/sequences'.$path, ['records' => [$record]])->assertOk()->json('data.0');
        };
        $this->seen = fn (): ?string => collect(($this->editor)()->viewData('authority')['senders'])->firstWhere('mailbox_id', $this->account->id)['detection']['seen'];
        $this->confirm = fn (): Testable => ($this->editor)()->call('confirmMailbox', $this->account->id, ($this->seen)());
        $this->listing = function (?string $token, ?string $next, ?string $cursor, array $ids = [], MailboxImportPass $pass = MailboxImportPass::Full): void {
            $account = $this->account->refresh();
            $service = Mockery::mock(MailServiceInterface::class);
            $service->shouldReceive('initialBackfill')->once()->andReturn(new MailBackfillPage(messageIds: collect($ids), nextPageToken: $next, cursor: $cursor));
            $factory = Mockery::mock(MailServiceFactoryInterface::class);
            $factory->shouldReceive('make')->andReturn($service);
            $job = new InitialEmailSyncJob($account, $token, $token === null ? null : $account->sync_cursor, $account->history_import_batch_id);
            app()->call([$job->forPass($pass), 'handle'], ['mailFactory' => $factory]);
        };
        $this->list = function (Enrollment $row, string $surface): array {
            if ($surface === 'assistant') {
                ($this->as)($this->owner);

                return json_decode(resolve(ListSequenceRunsTool::class)->handle(new Request(['enrollment_id' => $row->id])), true, flags: JSON_THROW_ON_ERROR)['data'][0];
            }
            $this->withToken($this->owner->createToken('Desk agent', ['read'])->plainTextToken);
            auth()->forgetGuards();

            return $surface === 'rest'
                ? $this->getJson('/api/v1/sequences/runs?enrollment_id='.$row->id)->assertOk()->json('data.0')
                : $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                    'params' => ['name' => 'list-sequence-runs-tool', 'arguments' => ['enrollment_id' => $row->id]],
                ])->assertOk()->assertJsonMissingPath('error')->json('result.structuredContent.data.0');
        };
        $this->locks = function (Closure $run): array {
            $log = [];
            $listening = true;
            DB::listen(function (QueryExecuted $query) use (&$log, &$listening): void {
                if ($listening) {
                    $log[] = $query->sql.' '.implode(' ', array_map(strval(...), array_filter($query->bindings, is_scalar(...))));
                }
            });
            $run();
            $listening = false;
            $first = static fn (Closure $match): ?int => array_key_first(array_filter($log, $match));

            return [
                'key' => $first(fn (string $sql): bool => str_contains($sql, 'pg_advisory_xact_lock') && str_contains($sql, "outreach:{$this->workspace->id}:address:lee@northwind.test")),
                'rows' => $first(static fn (string $sql): bool => str_contains($sql, '"sequence_enrollments"') && str_contains($sql, 'for update')),
            ];
        };
        $this->queries = function (Closure $run): Collection {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $run();
            DB::disableQueryLog();

            return collect(DB::getQueryLog())->pluck('query');
        };
    };
}
