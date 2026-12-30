<?php

declare(strict_types=1);

use App\Actions\Opportunity\UpdateOpportunity;
use App\Enums\CreationSource;
use App\Events\CustomAttributeValuesChanged;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\CompanyResource\RelationManagers\PeopleRelationManager;
use App\Filament\Resources\OpportunityResource\Pages\ListOpportunities;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Support\ActivityLog\CurrentImport;
use App\Support\CurrentSource;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Relaticle\Chat\Tools\Company\CreateCompanyTool;
use Relaticle\Chat\Tools\Opportunity\UpdateOpportunityTool;
use Relaticle\EmailIntegration\Actions\ConnectAccountAction;
use Relaticle\EmailIntegration\Data\ConnectAccountData;
use Relaticle\EmailIntegration\Jobs\RelinkMailboxHistoryJob;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\Sequences\Actions\EvaluateTrigger;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Listeners\CaptureEntryListener;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Sequence;
use Tests\Helpers\ImportExecutionFixture;

mutates(EvaluateTrigger::class, CaptureEntryListener::class);

beforeEach(sequenceTriggerFixture());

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
        ->and(DB::table('notifications')->count())->toBe(1)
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

it('counts a person from a meeting found while an expired calendar cursor rebuilds', function (): void {
    ($this->newPeople)('automatic');
    $mailbox = ($this->mailbox)(($this->member)('member', 'Tom Teammate'), 'tom@acme.test', ['calendar_sync_cursor' => null]);
    $this->travel(1)->hours();
    $mailbox->update(['last_calendar_synced_at' => now()->subMinutes(5)]);

    ($this->meet)($mailbox, 'ada@contoso.test', now()->addWeek());

    expect(($this->entries)())->toBe([1, 0]);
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
        DB::transaction(function (): never {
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
