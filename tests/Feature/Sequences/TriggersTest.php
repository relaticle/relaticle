<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\Jetstream\RemoveWorkspaceMember;
use App\Actions\Jetstream\UpdateWorkspaceMemberRole;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Events\CustomAttributeValuesChanged;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\CompanyResource\RelationManagers\PeopleRelationManager;
use App\Filament\Resources\OpportunityResource\Pages\ListOpportunities;
use App\Filament\Resources\OpportunityResource\Pages\OpportunitiesBoard;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityLog\CurrentImport;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Livewire\Chat\ProposalCard;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Tools\Company\CreateCompanyTool;
use Relaticle\Chat\Tools\Opportunity\UpdateOpportunityTool;
use Relaticle\Chat\Tools\Sequences\GetSequenceTool;
use Relaticle\EmailIntegration\Actions\ConnectAccountAction;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\CalendarEventData;
use Relaticle\EmailIntegration\Data\ConnectAccountData;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\ContactCreationMode;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Jobs\RelinkMailboxHistoryJob;
use Relaticle\EmailIntegration\Jobs\StoreMeetingJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\Sequences\Actions\EnrollRecord;
use Relaticle\Sequences\Actions\EvaluateTrigger;
use Relaticle\Sequences\Actions\ProcessSignal;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\ResolveProposal;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\StopRun;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Actions\SwitchTrigger;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Listeners\CaptureEntryListener;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSuppression;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\SequencesQuery;
use Relaticle\Sequences\Queries\StageOptionsQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Helpers\ImportExecutionFixture;

mutates(EvaluateTrigger::class, SwitchTrigger::class, ResolveProposal::class, CaptureEntryListener::class);

beforeEach(function (): void {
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
    $this->token = fn (): static => $this->withToken($this->owner->createToken('Triggers', ['read', 'create', 'update'])->plainTextToken);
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
});

it('matches entry into Proposal once', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)()));
    $events = [];
    Event::listen(CustomAttributeValuesChanged::class, function (CustomAttributeValuesChanged $event) use (&$events): void {
        $events[] = $event;
    });

    ($this->move)($this->deal, 'Proposal/Price Quote');
    resolve(UpdateOpportunity::class)->execute($this->owner, $this->deal->refresh(), ['custom_attributes' => ['amount' => 42000]]);
    $captured = $events;
    foreach ($captured as $event) {
        event($event);
    }
    foreach (DB::table('sequence_signals')->get() as $signal) {
        DB::table('sequence_signals')->where('id', $signal->id)->update(['processed_at' => null]);
        dispatch(new ProcessSignalJob($signal->workspace_id, $signal->id));
        dispatch(new ProcessSignalJob($signal->workspace_id, $signal->id));
    }

    [$reviews, $tasks, $messages] = ($this->counts)();
    expect([$reviews, $tasks, $messages])->toBe([1, 0, 0])
        ->and(DB::table('sequence_enrollments')->count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(0)
        ->and(DB::table('sequence_proposals')->value('target_id'))->toBe($this->deal->id);
});

it('stores no signal when the value it watches is saved again unchanged', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)(), [['kind' => 'task', 'title' => 'Send the proposal']]));
    ($this->move)($this->deal, 'Proposal/Price Quote');
    livewire(Recipients::class, ['sequenceId' => Sequence::query()->sole()->id])->call('dismiss', ($this->proposal)()->id)->assertHasNoErrors();

    ($this->move)($this->deal->refresh(), 'Proposal/Price Quote');
    resolve(UpdateOpportunity::class)->execute($this->owner, $this->deal->refresh(), ['name' => 'Northwind renewal 2027', 'custom_attributes' => ['stage' => ($this->stage)('Proposal/Price Quote')]]);

    expect(DB::table('sequence_signals')->count())->toBe(1)->and(DB::table('sequence_proposals')->pluck('state')->all())->toBe(['dismissed']);
});

it('creates no signal and no proposal when a trigger is turned on over records that already match', function (): void {
    ($this->move)($this->deal, 'Proposal/Price Quote');
    Opportunity::factory()->for($this->workspace)->count(3)->create(['custom_attributes' => ['stage' => ($this->stage)('Proposal/Price Quote')]]);

    ($this->turnOn)(($this->publish)(($this->intoProposal)()));
    ($this->turnOn)(($this->publish)(['entity' => 'opportunity', 'event' => 'created'], name: 'New opportunity'));

    expect(DB::table('sequence_signals')->count())->toBe(0)->and(($this->counts)())->toBe([0, 0, 0]);
});

it('proposes the opportunity when :dataset moves it into Proposal', function (Closure $change, string $source): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)(['imports' => true])));

    $change->call($this, $this->deal, ($this->stage)('Proposal/Price Quote'));

    expect(($this->counts)())->toBe([1, 0, 0])
        ->and(($this->sources)())->toBe([$source])
        ->and(($this->detail)())->toMatchArray(['event' => 'changed', 'field' => 'stage', 'to' => ($this->stage)('Proposal/Price Quote'), 'source' => $source])
        ->and(($this->proposal)()->recipient_id)->toBe($this->person->id);
})->with([
    'the record form' => [fn (Opportunity $deal, string $stage) => livewire(ViewOpportunity::class, ['record' => $deal->id])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: ['custom_attributes' => ['stage' => $stage]])->assertHasNoActionErrors(), 'web'],
    'the board' => [fn (Opportunity $deal) => ($this->move)($deal, 'Proposal/Price Quote'), 'web'],
    'the REST API' => [fn (Opportunity $deal) => ($this->token)()->putJson("/api/v1/opportunities/$deal->id", ['custom_attributes' => ['stage' => 'Proposal/Price Quote']])->assertOk(), 'api'],
    'MCP' => [fn (Opportunity $deal) => ($this->mcp)('update-opportunity-tool', ['id' => $deal->id, 'custom_attributes' => ['stage' => 'Proposal/Price Quote']]), 'mcp'],
    'the assistant' => [fn (Opportunity $deal) => ($this->assistant)(UpdateOpportunityTool::class, [['id' => $deal->id, 'custom_attributes' => ['stage' => 'Proposal/Price Quote']]]), 'chat'],
    'an import' => [fn (Opportunity $deal) => ($this->importRows)(ImportEntityType::Opportunity, ['ID', 'Stage'], [
        ImportExecutionFixture::row(2, ['ID' => $deal->id, 'Stage' => 'Proposal/Price Quote'], ['match_action' => RowMatchAction::Update->value, 'matched_id' => $deal->id]),
    ], [ColumnData::toField(source: 'ID', target: 'id'), ColumnData::toField(source: 'Stage', target: 'custom_attributes_stage')]), 'import'],
]);

it('proposes a new :dataset', function (string $entity, Closure $create, string $source): void {
    ($this->turnOn)(($this->publish)(['entity' => $entity, 'event' => 'created', 'imports' => true, 'mailbox' => true], [['kind' => 'task', 'title' => 'Say hello']]));

    $create->call($this);

    $record = DB::table(['company' => 'companies', 'people' => 'people', 'opportunity' => 'opportunities'][$entity])->orderByDesc('id')->first();
    expect(($this->counts)())->toBe([1, 0, 0])
        ->and(($this->sources)())->toBe([$source])
        ->and(($this->proposal)()->target_id)->toBe($record->id)
        ->and(($this->detail)())->toMatchArray(['event' => 'created', 'source' => $source]);
})->with([
    'company from the record form' => ['company', fn () => livewire(ListCompanies::class)->callAction('create', data: ['name' => 'Contoso'])->assertHasNoActionErrors(), 'web'],
    'person from a relationship form' => ['people', fn () => livewire(PeopleRelationManager::class, ['ownerRecord' => Company::factory()->for($this->workspace)->create(), 'pageClass' => ViewCompany::class])
        ->callAction(TestAction::make('create')->table(), data: ['name' => 'Ada Wong'])->assertHasNoActionErrors(), 'web'],
    'opportunity from the record form' => ['opportunity', function (): void {
        openOpportunitiesOnTheList($this->owner, $this->workspace);
        livewire(ListOpportunities::class)->callAction('create', data: ['name' => 'Contoso pilot'])->assertHasNoActionErrors();
    }, 'web'],
    'company from the REST API' => ['company', fn () => ($this->token)()->postJson('/api/v1/companies', ['name' => 'Contoso'])->assertCreated(), 'api'],
    'person from MCP' => ['people', fn () => ($this->mcp)('create-people-tool', ['name' => 'Ada Wong']), 'mcp'],
    'company from the assistant' => ['company', fn () => ($this->assistant)(CreateCompanyTool::class, [['name' => 'Contoso']]), 'chat'],
    'person from an import' => ['people', fn () => ($this->importRows)(ImportEntityType::People, ['Name'], [
        ImportExecutionFixture::row(2, ['Name' => 'Ada Wong'], ['match_action' => RowMatchAction::Create->value]),
    ], [ColumnData::toField(source: 'Name', target: 'name')]), 'import'],
    'person from the mailbox sync' => ['people', fn () => ($this->mail)('ada@contoso.test'), 'mailbox'],
    'company from the mailbox sync' => ['company', fn () => ($this->mail)('ada@contoso.test'), 'mailbox'],
]);

it('counts a change from :dataset', function (CreationSource $source, array $switches, int $proposals): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)($switches)));

    CurrentSource::during($source, fn () => $this->deal->update(['custom_attributes' => ['stage' => ($this->stage)('Proposal/Price Quote')]]));

    expect(($this->counts)())->toBe([$proposals, 0, 0])->and(DB::table('sequence_signals')->count())->toBe($proposals);
})->with([
    'the app' => [CreationSource::WEB, [], 1],
    'the API' => [CreationSource::API, [], 1],
    'MCP' => [CreationSource::MCP, [], 1],
    'the assistant' => [CreationSource::CHAT, [], 1],
    'an import only with its switch (off)' => [CreationSource::IMPORT, ['mailbox' => true], 0],
    'an import only with its switch (on)' => [CreationSource::IMPORT, ['imports' => true], 1],
    'the mailbox sync only with its switch (off)' => [CreationSource::MAILBOX, ['imports' => true], 0],
    'the mailbox sync only with its switch (on)' => [CreationSource::MAILBOX, ['mailbox' => true], 1],
    'sample data never' => [CreationSource::SAMPLE, ['imports' => true, 'mailbox' => true], 0],
    'the system never' => [CreationSource::SYSTEM, ['imports' => true, 'mailbox' => true], 0],
    'a sequence never' => [CreationSource::SEQUENCE, ['imports' => true, 'mailbox' => true], 0],
]);

it('counts nobody from the history of a mailbox a teammate connects, only from mail that arrives after: :dataset', function (string $mode, array $counted): void {
    ($this->newPeople)($mode);
    $this->travelTo('2027-06-01 09:00:00');
    $mailbox = ($this->mailbox)(($this->member)('member', 'Tom Teammate'), 'tom@acme.test');

    ($this->mail)('older@contoso.test', 'tom@acme.test', now()->subYears(2), $mailbox);
    ($this->mail)('between@fabrikam.test', 'tom@acme.test', now()->subMonths(3), $mailbox);

    expect(People::query()->where('creation_source', CreationSource::MAILBOX)->count())->toBe(2)
        ->and(($this->entries)())->toBe([0, 0])
        ->and(DB::table('sequence_signals')->count())->toBe(0);

    $this->travel(1)->hours();
    ($this->mail)('fresh@tailspin.test', 'tom@acme.test', now()->subMinutes(5), $mailbox);

    expect(($this->entries)())->toBe($counted)
        ->and(($this->proposal)()->target_id)->toBe(People::query()->latest('id')->value('id'))
        ->and(DB::table('sequence_signals')->value('occurred_at'))->toBe('2027-06-01 09:55:00');
})->with(['starts by itself' => ['automatic', [1, 0]], 'proposes' => ['review', [0, 1]]]);

it('does not count a person found in mail sent before the trigger went live', function (): void {
    $mailbox = ($this->mailbox)(($this->member)('member', 'Tom Teammate'), 'tom@acme.test');
    $this->travel(2)->hours();
    ($this->newPeople)('automatic');

    ($this->mail)('late@contoso.test', 'tom@acme.test', now()->subHour(), $mailbox);

    expect(($this->entries)())->toBe([0, 0])->and(($this->outcomes)())->toBe(['dropped:early']);
});

it('treats mail and meetings from the time a mailbox was disconnected as history once it is connected again', function (): void {
    ($this->newPeople)('automatic');
    $member = ($this->member)('member', 'Tom Teammate');
    $mailbox = ($this->mailbox)($member, 'tom@acme.test', ['sync_cursor' => 'cursor', 'calendar_sync_cursor' => 'cursor', 'last_calendar_synced_at' => now()]);
    $mailbox->delete();
    $this->travelTo('2027-06-01 09:00:00');
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    $mailbox = resolve(ConnectAccountAction::class)->execute(new ConnectAccountData(
        userId: $member->id, workspaceId: $this->workspace->id, provider: $mailbox->provider->value, providerAccountId: $mailbox->provider_account_id, emailAddress: 'tom@acme.test',
        displayName: null, accessToken: 'access', refreshToken: 'refresh', tokenExpiresAt: null, hasSend: true, hasCalendar: false,
    ))->refresh();
    DB::table('job_batches')->where('id', $mailbox->history_import_batch_id)->update(['created_at' => now()->getTimestamp()]);
    Queue::swap($queue);

    ($this->mail)('gap@contoso.test', 'tom@acme.test', now()->subMonth(), $mailbox);
    ($this->meet)($mailbox, 'meeting@fabrikam.test', now()->addWeek());
    expect(People::query()->where('creation_source', CreationSource::MAILBOX)->count())->toBe(2)
        ->and(DB::table('sequence_signals')->count())->toBe(0);

    $this->travel(1)->hours();
    ($this->mail)('fresh@tailspin.test', 'tom@acme.test', now(), $mailbox);
    expect(($this->entries)())->toBe([1, 0])->and(($this->outcomes)())->toBe(['started']);
});

it('counts nobody when stored mail is linked again', function (): void {
    ($this->newPeople)('review');
    $mailbox = ($this->mailbox)(($this->member)('member', 'Tom Teammate'), 'tom@acme.test');
    ($this->mail)('ada@contoso.test', 'tom@acme.test', now(), $mailbox);
    People::query()->where('creation_source', CreationSource::MAILBOX)->sole()->forceDelete();
    DB::table('sequence_proposals')->delete();
    DB::table('sequence_signals')->delete();

    dispatch_sync(new RelinkMailboxHistoryJob($mailbox));

    expect(People::query()->where('creation_source', CreationSource::MAILBOX)->count())->toBe(1)
        ->and(DB::table('sequence_signals')->count())->toBe(0)
        ->and(($this->entries)())->toBe([0, 0]);
});

it('counts nobody from a calendar event when :dataset', function (array $calendar, string $startsAt): void {
    ($this->newPeople)('automatic');
    $this->travelTo('2027-06-01 09:00:00');
    $mailbox = ($this->mailbox)(($this->member)('member', 'Tom Teammate'), 'tom@acme.test', $calendar);
    $this->travel(1)->hours();

    ($this->meet)($mailbox, 'ada@contoso.test', now()->modify($startsAt));

    expect(People::query()->where('creation_source', CreationSource::MAILBOX)->count())->toBe(1)
        ->and(($this->entries)())->toBe([0, 0]);
})->with([
    'the calendar is still importing' => [['calendar_sync_cursor' => null], '+1 day'],
    'the meeting took place before the mailbox was connected' => [['calendar_sync_cursor' => 'cursor', 'last_calendar_synced_at' => '2027-06-01 09:55:00'], '-1 month'],
    'no calendar sync has finished since the mailbox was connected' => [['calendar_sync_cursor' => 'cursor', 'last_calendar_synced_at' => '2027-02-01 09:00:00'], '+1 day'],
]);

it('counts a person from a meeting added after the last calendar sync, dated no later than now', function (): void {
    ($this->newPeople)('automatic');
    $mailbox = ($this->mailbox)(($this->member)('member', 'Tom Teammate'), 'tom@acme.test', ['calendar_sync_cursor' => 'cursor']);
    $this->travel(1)->hours();
    $mailbox->update(['last_calendar_synced_at' => now()->subMinutes(5)]);

    ($this->meet)($mailbox, 'ada@contoso.test', now()->addWeek());

    expect(($this->entries)())->toBe([1, 0])
        ->and(DB::table('sequence_signals')->value('occurred_at'))->toBe('2027-01-04 14:55:00');
});

it('dates a write by its own source and not by the mail it happens inside of', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)(['mailbox' => true])));
    $enter = fn (string $stage) => $this->deal->refresh()->update(['custom_attributes' => ['stage' => ($this->stage)($stage)]]);

    CurrentSource::during(CreationSource::MAILBOX, function () use ($enter): void {
        $enter('Proposal/Price Quote');
        $enter('Negotiation/Review');
        CurrentSource::during(CreationSource::WEB, fn () => $enter('Proposal/Price Quote'));
    }, happenedAt: now()->subYear(), history: true);

    expect(DB::table('sequence_signals')->pluck('occurred_at', 'source')->all())->toBe(['web' => '2027-01-04 14:00:00'])
        ->and(($this->counts)())->toBe([1, 0, 0]);
});

it('leaves no signal when the change rolls back', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)()));
    ($this->turnOn)(($this->publish)(['entity' => 'opportunity', 'event' => 'created'], name: 'New opportunity'));

    try {
        DB::transaction(function (): void {
            $this->deal->update(['custom_attributes' => ['stage' => ($this->stage)('Proposal/Price Quote')]]);
            Opportunity::factory()->for($this->workspace)->create();

            throw new RuntimeException('Rolled back after the change');
        });
    } catch (RuntimeException) {
    }

    expect(DB::table('sequence_signals')->count())->toBe(0)->and(($this->counts)())->toBe([0, 0, 0]);
});

it('drops an event from before the trigger went live when it is processed late', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)()));
    $signals = ($this->held)(fn () => ($this->move)($this->deal, 'Proposal/Price Quote'));

    $this->travel(5)->minutes();
    $later = ($this->turnOn)(($this->publish)(($this->intoProposal)(), name: 'Turned on later'));
    ($this->process)($signals);

    expect(DB::table('sequence_proposals')->pluck('sequence_id')->all())->not->toContain($later->id)->toHaveCount(1)
        ->and(($this->outcomes)())->toEqualCanonicalizing(['proposed', 'dropped:early']);
});

it('counts only changes made after a paused sequence takes starts again', function (): void {
    $other = ($this->turnOn)(($this->publish)(($this->intoProposal)(), name: 'Always on'));
    $sequence = ($this->turnOn)(($this->publish)(($this->intoProposal)()));
    resolve(SetSequenceEnabled::class)->execute($this->owner, $sequence, $sequence->refresh()->revision, false);
    $signals = ($this->held)(fn () => ($this->move)($this->deal, 'Proposal/Price Quote'));

    $this->travel(5)->minutes();
    resolve(SetSequenceEnabled::class)->execute($this->owner, $sequence, $sequence->refresh()->revision, true);
    ($this->process)($signals);

    expect(DB::table('sequence_proposals')->pluck('sequence_id')->all())->toBe([$other->id]);
});

it('proposes once when the same import runs twice', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)(['imports' => true])));
    ($this->turnOn)(($this->publish)(['entity' => 'opportunity', 'event' => 'created', 'imports' => true], [['kind' => 'task', 'title' => 'Say hello']], 'New opportunity'));
    $rows = [
        ImportExecutionFixture::row(2, ['ID' => $this->deal->id, 'Name' => 'Northwind renewal', 'Stage' => 'Proposal/Price Quote'], ['match_action' => RowMatchAction::Update->value, 'matched_id' => $this->deal->id]),
        ImportExecutionFixture::row(3, ['ID' => '', 'Name' => 'Contoso pilot', 'Stage' => 'Proposal/Price Quote'], ['match_action' => RowMatchAction::Create->value]),
    ];
    $mappings = [ColumnData::toField(source: 'ID', target: 'id'), ColumnData::toField(source: 'Name', target: 'name'), ColumnData::toField(source: 'Stage', target: 'custom_attributes_stage')];

    ($this->importRows)(ImportEntityType::Opportunity, ['ID', 'Name', 'Stage'], $rows, $mappings);
    ImportExecutionFixture::run($this);
    $pilot = Opportunity::query()->where('name', 'Contoso pilot')->sole();
    ImportStore::delete($this->import->id);
    $rows[1] = ImportExecutionFixture::row(3, ['ID' => $pilot->id, 'Name' => 'Contoso pilot', 'Stage' => 'Proposal/Price Quote'], ['match_action' => RowMatchAction::Update->value, 'matched_id' => $pilot->id]);
    ($this->importRows)(ImportEntityType::Opportunity, ['ID', 'Name', 'Stage'], $rows, $mappings);

    expect(DB::table('sequence_proposals')->where('state', 'open')->orderBy('target_id')->pluck('target_id')->countBy()->all())
        ->toEqual([$this->deal->id => 1, $pilot->id => 2])
        ->and(DB::table('sequence_signals')->count())->toBe(3)
        ->and(Opportunity::query()->where('name', 'Contoso pilot')->count())->toBe(1);
});

it('treats a stage that was cleared and entered again as a new event, once per open proposal', function (): void {
    $sequence = ($this->turnOn)(($this->publish)(($this->intoProposal)()));
    $enter = fn () => $this->deal->refresh()->update(['custom_attributes' => ['stage' => ($this->stage)('Proposal/Price Quote')]]);
    $clear = fn () => $this->deal->refresh()->update(['custom_attributes' => ['stage' => null]]);

    $enter();
    $clear();
    $enter();
    expect(($this->counts)())->toBe([1, 0, 0])->and(($this->outcomes)())->toBe(['proposed', 'dropped:proposed']);

    livewire(Recipients::class, ['sequenceId' => $sequence->id])->call('dismiss', ($this->proposal)()->id)->assertHasNoErrors();
    $clear();
    $enter();

    expect(($this->counts)())->toBe([1, 0, 0])
        ->and(DB::table('sequence_proposals')->orderBy('id')->pluck('state')->all())->toBe(['dismissed', 'open'])
        ->and(($this->detail)()['from'])->toBeNull();
});

it('handles a retried job and a replayed signal once', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)()));
    ($this->turnOn)(($this->publish)(($this->intoProposal)(), name: 'Second sequence'));
    $signals = ($this->held)(fn () => ($this->move)($this->deal, 'Proposal/Price Quote'));

    ($this->process)([...$signals, ...$signals]);
    DB::table('sequence_signals')->update(['processed_at' => null]);
    ($this->process)($signals);
    DB::table('sequence_proposals')->where('state', 'open')->limit(1)->update(['state' => 'dismissed']);
    DB::table('sequence_signals')->update(['processed_at' => null]);
    ($this->process)($signals);

    expect(DB::table('sequence_proposals')->count())->toBe(2)->and(DB::table('sequence_signals')->count())->toBe(1)
        ->and(DB::table('sequence_enrollments')->count())->toBe(0);
});

it('leaves a held import signal to its import until the import job has run out of time', function (): void {
    ($this->turnOn)(($this->publish)(['entity' => 'company', 'event' => 'created', 'imports' => true], [['kind' => 'task', 'title' => 'Say hello']]));
    Bus::fake([ProcessSignalJob::class]);
    Company::factory()->for($this->workspace)->create(['name' => 'Typed Ltd']);
    resolve(CurrentImport::class)->set((string) Str::ulid(), 'companies.csv');
    CurrentSource::during(CreationSource::IMPORT, fn () => Company::factory()->for($this->workspace)->create(['name' => 'Imported Ltd']));
    resolve(CurrentImport::class)->clear();
    [$typed, $imported] = DB::table('sequence_signals')->orderBy('id')->pluck('id')->all();
    $pushes = fn (): array => Bus::dispatched(ProcessSignalJob::class)->pluck('signalId')->all();
    expect(DB::table('sequence_signals')->orderBy('id')->pluck('source')->all())->toBe(['web', 'import'])->and($pushes())->toBe([$typed]);

    $this->travel(2)->minutes();
    $this->artisan('sequences:run-due')->assertSuccessful();

    expect($pushes())->toBe([$typed])->and(DB::table('sequence_signals')->where('id', $imported)->value('processed_at'))->toBeNull();

    $this->travel(ExecuteImportJob::TIMEOUT_SECONDS)->seconds();
    $this->artisan('sequences:run-due')->assertSuccessful();

    expect($pushes())->toBe([$typed, $imported])
        ->and(Bus::dispatched(ProcessSignalJob::class)->pluck('queue')->all())->toBe([null, 'imports']);
});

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
    $sequence = ($this->turnOn)(($this->turnOn)(($this->publish)(($this->intoProposal)())), 'automatic');
    ($this->move)($this->deal, 'Proposal/Price Quote');
    $run = Enrollment::query()->sole();
    $sent = ($this->mail)('olivia@acme.test', 'lee@northwind.test');
    livewire(Recipients::class, ['sequenceId' => $sequence->id, 'enrollment' => $run->id])->call('link', $run->id, $sent->id)->assertHasNoErrors();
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
        ->and(($this->editor)($sequence)->assertSee(['On, proposes nothing', 'turns it on again to run it as themselves'])->assertSeeHtml(['data-entry="blocked"', 'data-entry-on'])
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
    livewire(Recipients::class, ['sequenceId' => $sequence->id])->assertDontSee('Accept and start')->call('selectProposal', $first)->call('accept', $first)->assertForbidden();
    $member = ($this->member)('member', 'Tom Teammate');
    $this->actingAs($member);

    $panel = livewire(Recipients::class, ['sequenceId' => $sequence->id])
        ->assertSee(['Northwind renewal', 'Contoso pilot', 'Fabrikam trial', 'Stage changed to Proposal/Price Quote', 'From Web Interface, by Olivia Owner'])
        ->assertSeeHtml('data-total="decision"')->assertSee('3 need a decision')->assertViewHas('report', fn (array $report): bool => $report['proposals'] === 3 && $report['runs'] === 0)
        ->call('selectProposal', $middle)->assertSet('proposal', $middle)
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

it('queues a waiting signal once however often the due command runs, and again ten minutes later when no worker took it', function (): void {
    ($this->turnOn)(($this->publish)(($this->intoProposal)()));
    Queue::fake();
    ($this->move)($this->deal, 'Proposal/Price Quote');
    Queue::assertPushed(ProcessSignalJob::class, 1);

    foreach ([1, 1, 9] as $minutes) {
        Queue::assertPushed(ProcessSignalJob::class, 1);
        $this->travel($minutes)->minutes();
        $this->artisan('sequences:run-due')->assertSuccessful();
    }

    Queue::assertPushed(ProcessSignalJob::class, 2);
});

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

it('stores no entry signal for the note and the task a run writes', function (): void {
    foreach (['company', 'people', 'opportunity'] as $entity) {
        ($this->turnOn)(($this->publish)(['entity' => $entity, 'event' => 'created'], [['kind' => 'task', 'title' => 'Say hello']], "New $entity"));
    }
    $sequence = ($this->turnOn)(($this->publish)(($this->intoProposal)(), [
        ['kind' => 'note', 'title' => 'Log the follow-up', 'body' => 'Proposal sent.'],
        ['kind' => 'task', 'title' => 'Send the proposal'],
    ]));
    $editor = ($this->editor)($sequence);
    $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->deal->id => 'opportunity'], versionId: $sequence->published_version_id)->call('start')->assertHasNoErrors();

    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->artisan('sequences:run-due')->assertSuccessful();

    expect([Note::query()->count(), Task::query()->count()])->toBe([1, 1])
        ->and(DB::table('sequence_signals')->where('kind', 'entry')->count())->toBe(0)
        ->and(DB::table('sequence_proposals')->count())->toBe(0);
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

it('edits the rule in settings and tells the four states apart in words', function (): void {
    $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Proposal follow-up', 'steps' => [['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Send the proposal']]], 0);
    $editor = ($this->editor)($sequence)->assertSee(['No trigger', 'Records enter only when someone enrolls them.'])->assertSeeHtml('data-entry="none"');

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
        ->call('removeTrigger')->assertSet('settings.trigger', null)->assertSee('differs from the published one');
});

it('describes the trigger and lists its proposals the same way outside the app, where accepting is an enrollment', function (string $surface): void {
    $call = sequenceSurface($this, $this->owner, $surface);
    $saved = $call('SaveSequence', ['records' => [['revision' => 0, 'name' => 'Proposal follow-up', 'trigger' => ($this->intoProposal)(),
        'steps' => [['kind' => 'task', 'title' => 'Send the proposal']]]]], ['Proposal follow-up', 'Stage changes into Proposal/Price Quote', 'It stays off until an owner or admin turns it on in the app.']);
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

    expect($card())->toContain('Stage changes into Proposal/Price Quote')->toContain('turns it on in the app');

    ($this->turnOn)($sequence);

    expect($card())->toContain('Stage changes into Proposal/Price Quote')->toContain('is on and proposes each match for review')->not->toContain('It stays off');

    ($this->turnOn)($sequence, 'automatic');

    expect($card())->toContain('starts clear matches by itself as Olivia Owner')->not->toContain('It stays off');
});

it('adds at most one query to an ordinary save and none per row to a table page or an import', function (): void {
    $stage = ($this->stage)('Qualification');
    $added = function (Closure $work): array {
        resolve(CaptureEntryListener::class)->forget();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        DB::disableQueryLog();
        $ours = array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $sql): bool => Str::contains($sql, ['sequence_trigger_switches', 'sequence_signals', 'sequence_proposals']));

        return ['all' => count(DB::getQueryLog()), 'lookups' => count(array_filter($ours, static fn (string $sql): bool => str_starts_with($sql, 'select'))), 'writes' => count(array_filter($ours, static fn (string $sql): bool => ! str_starts_with($sql, 'select')))];
    };
    $save = fn (): array => $added(fn () => $this->deal->refresh()->update(['name' => Str::random(8), 'custom_attributes' => ['stage' => $stage, 'amount' => random_int(1, 9999)]]));
    $create = fn (): array => $added(fn () => Opportunity::factory()->for($this->workspace)->create(['custom_attributes' => ['stage' => $stage]]));
    $page = fn (): array => $added(fn () => livewire(ListOpportunities::class)->assertOk());
    $import = fn (int $rows, string $prefix): array => $added(fn () => ($this->importRows)(ImportEntityType::Opportunity, ['Name', 'Stage'], array_map(
        static fn (int $row): array => ImportExecutionFixture::row($row + 1, ['Name' => "$prefix $row", 'Stage' => 'Qualification'], ['match_action' => RowMatchAction::Create->value]),
        range(1, $rows),
    ), [ColumnData::toField(source: 'Name', target: 'name'), ColumnData::toField(source: 'Stage', target: 'custom_attributes_stage')]));
    openOpportunitiesOnTheList($this->owner, $this->workspace);
    $this->deal->update(['custom_attributes' => ['stage' => ($this->stage)('Prospecting')]]);
    Opportunity::factory()->for($this->workspace)->count(5)->create();

    $idle = ['save' => $save(), 'create' => $create(), 'table page of 6 rows' => $page(), 'import of 2 rows' => $import(2, 'Idle small'), 'import of 6 rows' => $import(6, 'Idle large')];
    ($this->turnOn)(($this->publish)(($this->intoProposal)(['imports' => true])));
    ($this->turnOn)(($this->publish)(['entity' => 'company', 'event' => 'created', 'imports' => true], [['kind' => 'task', 'title' => 'Say hello']], 'New company'));
    $live = ['save' => $save(), 'create' => $create(), 'table page of 14 rows' => $page(), 'import of 2 rows' => $import(2, 'Live small'), 'import of 6 rows' => $import(6, 'Live large')];

    expect(array_column($idle, 'writes'))->toBe([0, 0, 0, 0, 0])
        ->and(array_column($idle, 'lookups'))->toBe([1, 1, 0, 1, 1])
        ->and(array_column($live, 'writes'))->toBe([0, 0, 0, 0, 0])
        ->and(array_column($live, 'lookups'))->toBe([1, 1, 0, 1, 1])
        ->and($live['import of 6 rows']['all'] - $live['import of 2 rows']['all'])->toBe($idle['import of 6 rows']['all'] - $idle['import of 2 rows']['all']);
});
