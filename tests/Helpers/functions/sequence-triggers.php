<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Filament\Resources\OpportunityResource\Pages\OpportunitiesBoard;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Livewire\Chat\ProposalCard;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\CalendarEventData;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\ContactCreationMode;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Jobs\StoreMeetingJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\Sequences\Actions\ProcessSignal;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\StageOptionsQuery;
use Tests\Helpers\ImportExecutionFixture;

/** @return Closure(): void */
function sequenceTriggerFixture(): Closure
{
    return function (): void {
        $this->travelTo('2027-01-04 14:00:00');
        $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
        $this->workspace = $this->owner->currentWorkspace;
        $this->actingAs($this->owner);
        Filament::setTenant($this->workspace);
        $this->stage = fn (string $name): string => (string) array_flip(resolve(StageOptionsQuery::class)->names($this->workspace))[$name];
        $this->publish = function (array $trigger, array $steps = [['kind' => 'email', 'title' => 'Send the proposal']], string $name = 'Proposal follow-up'): Sequence {
            $steps = array_map(static fn (array $step): array => ['id' => (string) Str::ulid(), ...$step], $steps);
            $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => $name, 'trigger' => $trigger, 'steps' => $steps], 0);
            resolve(PublishSequence::class)->execute($this->owner, $sequence, 1);

            return resolve(SetSequenceEnabled::class)->execute($this->owner, $sequence, 2, true);
        };
        $this->intoProposal = fn (array $more = []): array => ['entity' => 'opportunity', 'event' => 'changed', 'field' => 'stage', 'value' => ($this->stage)('Proposal/Price Quote'), ...$more];
        $this->editor = fn (Sequence $sequence): Testable => livewire(SequenceEditor::class, ['sequenceId' => $sequence->id]);
        $this->turnOn = function (Sequence $sequence, string $mode = 'review'): Sequence {
            CurrentSource::during(CreationSource::WEB, fn () => ($this->editor)($sequence)->call('switchTrigger', $sequence->refresh()->published_version_id, $mode)->assertHasNoErrors()->assertOk());

            return $sequence;
        };
        $this->move = fn (Opportunity $opportunity, string $stage): Testable => livewire(OpportunitiesBoard::class)->call('moveCard', $opportunity->id, ($this->stage)($stage));
        $this->counts = fn (): array => [
            DB::table('sequence_proposals')->where('state', 'open')->count(),
            Task::query()->count(),
            DB::table('sequence_messages')->count(),
        ];
        $this->person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'custom_attributes' => ['emails' => ['lee@northwind.test']]]);
        $this->deal = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $this->person->id]);
        $this->proposal = fn (): ?object => DB::table('sequence_proposals')->orderByDesc('id')->first();
        $this->detail = fn (): array => json_decode(($this->proposal)()->detail, true, flags: JSON_THROW_ON_ERROR);
        $this->sources = fn (): array => DB::table('sequence_signals')->orderBy('id')->pluck('source')->all();
        $this->outcomes = fn (): array => DB::table('sequence_signals')->orderBy('id')->pluck('outcomes')
            ->flatMap(static fn (?string $outcomes): array => array_values(json_decode($outcomes ?? '[]', true)))->all();
        $this->token = function (): static {
            auth()->forgetGuards();

            return $this->withToken($this->owner->createToken('Triggers', ['read', 'create', 'update'])->plainTextToken);
        };
        $this->mcp = fn (string $tool, array $arguments) => ($this->token)()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments]])->assertOk()->assertJsonPath('result.isError', false);
        $this->assistant = function (string $tool, array $records): void {
            DB::table('agent_conversations')->insert(['id' => '019df800-3333-7000-8000-000000000123', 'participant_type' => 'user', 'participant_id' => $this->owner->id,
                'workspace_id' => $this->workspace->id, 'title' => '', 'created_at' => now(), 'updated_at' => now()]);
            $tool = resolve($tool);
            $tool->setConversationId('019df800-3333-7000-8000-000000000123');
            $tool->handle(new Request(['records' => $records]));
            livewire(ProposalCard::class)->call('setActive', PendingAction::query()->orderByDesc('id')->firstOrFail()->id)->call('createCurrent')->assertHasNoErrors();
        };
        $this->importRows = function (ImportEntityType $type, array $headers, array $rows, array $mappings): void {
            $this->user = $this->owner;
            ImportExecutionFixture::readyStore($this, $headers, $rows, $mappings, $type);
            ImportExecutionFixture::run($this);
        };
        $this->held = function (Closure $change): array {
            Bus::fake([ProcessSignalJob::class]);
            $change();
            Bus::swap(Bus::getFacadeRoot()->dispatcher ?? app(Dispatcher::class));

            return DB::table('sequence_signals')->whereNull('processed_at')->orderBy('id')->pluck('id')->all();
        };
        $this->process = fn (array $signals) => array_map(fn (string $id) => resolve(ProcessSignal::class)->execute($this->workspace->id, $id), $signals);
        $this->mailbox = fn (User $user, string $address, array $state = []): ConnectedAccount => ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id, 'user_id' => $user->id, 'email_address' => $address, ...$state,
        ]));
        $this->mail = function (string $from, string $to = 'olivia@acme.test', ?CarbonImmutable $sentAt = null, ?ConnectedAccount $mailbox = null): Email {
            $this->workspace->update(['contact_creation_mode' => ContactCreationMode::All, 'auto_create_companies' => true]);
            $account = $mailbox ?? ConnectedAccount::query()->firstWhere('email_address', 'olivia@acme.test') ?? ($this->mailbox)($this->owner, 'olivia@acme.test');
            $outbound = $from === 'olivia@acme.test';

            return resolve(StoreEmailAction::class)->execute($account, new FetchedEmailData(
                providerMessageId: (string) Str::ulid(), rfcMessageId: '<'.Str::ulid().'@mail.test>', threadId: 'thread-1', inReplyTo: null, subject: 'Hello',
                snippet: 'Hello', sentAt: $sentAt ?? now(), direction: $outbound ? EmailDirection::OUTBOUND : EmailDirection::INBOUND,
                folder: $outbound ? EmailFolder::Sent : EmailFolder::Inbox, hasAttachments: false, isRead: false, bodyText: 'Hello', bodyHtml: null,
                participants: [['email_address' => $from, 'name' => $outbound ? null : 'Ada Wong', 'role' => 'from'], ['email_address' => $to, 'name' => null, 'role' => 'to']],
                attachments: [],
            ));
        };
        $this->newPeople = function (string $mode): Sequence {
            $account = ($this->mailbox)($this->owner, 'olivia@acme.test', ['sync_cursor' => 'cursor', 'last_synced_at' => now(), 'inbound_covered_at' => now()]);
            $sequence = ($this->publish)(['entity' => 'people', 'event' => 'created', 'mailbox' => true],
                [['kind' => 'email', 'title' => 'Say hello', 'mode' => 'automatic', 'subject' => 'Hello', 'body' => '<p>Hello</p>']], 'New people');
            $editor = ($this->editor)($sequence);
            $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
            ($this->editor)($sequence)->call('consent', $account->id)->assertHasNoErrors();

            return ($this->turnOn)(($this->turnOn)($sequence), $mode);
        };
        $this->entries = fn (): array => [Enrollment::query()->count(), DB::table('sequence_proposals')->where('state', 'open')->count()];
        $this->meet = function (ConnectedAccount $account, string $attendee, CarbonImmutable $startsAt): void {
            $this->workspace->update(['contact_creation_mode' => ContactCreationMode::All]);
            dispatch_sync(new StoreMeetingJob($account, new CalendarEventData(
                providerEventId: (string) Str::ulid(), providerRecurringEventId: null, iCalUid: null, title: 'Kickoff', description: null, startsAt: $startsAt, endsAt: $startsAt->addHour(),
                isAllDay: false, location: null, htmlLink: null, status: 'confirmed', visibility: 'default', organizerEmail: null, organizerName: null,
                attendees: [['email' => $attendee, 'name' => 'Ada Wong', 'response_status' => 'accepted', 'is_organizer' => false]],
            )));
        };
        $this->member = function (string $role, string $name): User {
            $member = User::factory()->create(['name' => $name, 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
            $this->workspace->users()->attach($member, ['role' => $role]);

            return $member;
        };
    };
}
