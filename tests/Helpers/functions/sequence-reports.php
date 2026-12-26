<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\DeliveryReport;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Relaticle\Sequences\Queries\SequencesQuery;

/** @return Closure(): void */
function sequenceReportFixture(): Closure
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
        $this->member = function (string $name = 'Tom Teammate', WorkspaceRole $role = WorkspaceRole::Member): User {
            $member = User::factory()->create(['name' => $name, 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
            $this->workspace->users()->attach($member, ['role' => $role->value]);

            return $member;
        };
        $this->addresses = [];
        $this->first = (string) Str::ulid();
        $this->second = (string) Str::ulid();
        $this->publish = function (?array $steps = null): Sequence {
            $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => $steps ?? [
                ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the offer', 'policy' => 'ask'],
                ['id' => $this->second, 'kind' => 'task', 'title' => 'Call about the offer', 'gap' => 2],
            ]], 0);
            resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);

            return $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
        };
        $this->record = function (string $name, ?string $address = null): Opportunity {
            $person = $address === null ? null : People::factory()->for($this->workspace)->create(['name' => "Contact of $name", 'custom_attributes' => ['emails' => [$address]]]);

            $record = Opportunity::factory()->for($this->workspace)->create(['name' => $name, 'contact_id' => $person?->id]);
            $this->addresses[$record->id] = $address;

            return $record;
        };
        $this->enroll = function (Opportunity ...$records): array {
            $rows = array_map(static fn (Opportunity $record): array => [
                'sequence_id' => test()->sequence->id, 'source_type' => 'opportunity', 'source_id' => $record->id,
                ...($record->contact_id === null ? [] : ['recipient_id' => $record->contact_id, 'address' => test()->addresses[$record->id]]),
            ], $records);
            $ids = [];
            foreach (array_chunk($rows, SequenceOperation::MAX_RECORDS) as $chunk) {
                $previews = resolve(SequencesQuery::class)->read($this->owner, SequenceOperation::PREVIEW, ['records' => $chunk])['data'];
                $started = resolve(HandleSequence::class)->execute($this->owner, SequenceOperation::ENROLL, [
                    'records' => array_map(static fn (array $preview): array => [...$preview['record'], 'request_id' => (string) Str::ulid()], $previews),
                ])['data'];
                expect(array_column($started, 'error'))->toBe([]);
                $ids = [...$ids, ...array_column($started, 'id')];
            }

            return array_map(static fn (string $id): Enrollment => Enrollment::query()->findOrFail($id), $ids);
        };
        $this->change = fn (Enrollment $row, array $change): array => [
            'enrollment_id' => $row->id, 'step_id' => $row->run()->value('step_id'), 'revision' => DB::table('sequence_run_events')->where('run_id', $row->run_id)->count(),
            'request_id' => (string) Str::ulid(), ...$change,
        ];
        $this->send = function (array $record): array {
            $result = resolve(HandleSequence::class)->execute($this->owner, SequenceOperation::COMMAND, ['records' => [$record]])['data'][0];
            expect($result)->not->toHaveKey('error');

            return $record;
        };
        $this->command = fn (Enrollment $row, array $change): array => ($this->send)(($this->change)($row, $change));
        $this->due = fn () => $this->artisan('sequences:run-due')->assertSuccessful();
        $this->report = fn (array $filters = [], ?User $user = null): array => resolve(SequenceReportQuery::class)->forUser($user ?? $this->owner, $this->sequence, $filters);
        $this->runs = fn (array $report, string $group): array => array_column($report[$group], 'runs', 'key');
        $this->events = fn (array $report): array => array_map(static fn (array $total): array => [$total['events'], $total['runs']], array_column($report['events'], null, 'key'));
        $this->list = fn (array $query = [], ?User $user = null): Testable => Livewire::actingAs($user ?? $this->owner)->withQueryParams($query)->test(Recipients::class, ['sequenceId' => $this->sequence->id]);
        $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'email_address' => 'olivia@acme.test',
            'sync_cursor' => 'cursor', 'last_synced_at' => now(), 'inbound_covered_at' => now(),
        ])->refresh());
        $this->mail = fn (string $thread, EmailDirection $direction, string $other, ?DeliveryReport $report = null): FetchedEmailData => new FetchedEmailData(
            providerMessageId: (string) Str::ulid(), rfcMessageId: '<'.Str::ulid().'@mail.test>', threadId: $thread, inReplyTo: null,
            subject: 'Your renewal offer', snippet: 'Thanks, let us talk.', sentAt: now(), direction: $direction,
            folder: $direction === EmailDirection::OUTBOUND ? EmailFolder::Sent : EmailFolder::Inbox, hasAttachments: false, isRead: false,
            bodyText: 'Thanks, let us talk.', bodyHtml: null,
            participants: [
                ['email_address' => $direction === EmailDirection::OUTBOUND ? $this->account->email_address : $other, 'name' => null, 'role' => 'from'],
                ['email_address' => $direction === EmailDirection::OUTBOUND ? $other : $this->account->email_address, 'name' => null, 'role' => 'to'],
            ],
            attachments: [], automatic: $report instanceof DeliveryReport ? FetchedEmailData::AUTOMATIC_REPORT : null, report: $report,
        );
        $this->store = fn (FetchedEmailData $data): Email => resolve(StoreEmailAction::class)->execute($this->account, $data);
        $this->unsubscribe = function (string $link): void {
            auth()->forgetGuards();
            resolve(CurrentWorkspace::class)->forget();
            $this->post($link)->assertOk();
            ($this->as)($this->owner);
        };
        $this->history = function (Enrollment $row, string $reason): void {
            $row->run->events()->create(['workspace_id' => $this->workspace->id, 'step_id' => $this->first, 'event_key' => "history:$reason", 'source' => 'system', 'reason' => $reason, 'occurred_at' => now()]);
        };
        $this->snapshot = fn (): array => DB::table('sequence_runs')->orderBy('id')->get(['id', 'state', 'step_id', 'expected_event', 'wake_at', 'attempts', 'suspended'])->map(static fn (object $run): array => (array) $run)->all();
        $this->states = function (array $states): void {
            foreach ($states as $id => $state) {
                DB::table('sequence_runs')->where('id', Enrollment::query()->findOrFail($id)->run_id)->update(['state' => $state, 'expected_event' => null]);
            }
        };
    };
}
