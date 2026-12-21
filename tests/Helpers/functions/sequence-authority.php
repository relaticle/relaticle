<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\AccessToken;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;

/** @return Closure(): void */
function sequenceAuthorityFixture(): Closure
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
        $this->member = function (WorkspaceRole $role, string $name): User {
            $member = User::factory()->create(['name' => $name, 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
            $this->workspace->users()->attach($member, ['role' => $role->value]);

            return $member;
        };
        $this->mailbox = fn (User $user, array $state = []): ConnectedAccount => ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id, 'user_id' => $user->id, 'email_address' => Str::slug($user->name).'@acme.test',
            'sync_cursor' => 'cursor', 'inbound_covered_at' => now(), ...$state,
        ]));
        $this->account = ($this->mailbox)($this->owner);
        $this->auto = (string) Str::ulid();
        $this->manual = (string) Str::ulid();
        $this->steps = fn (array $auto = [], array $order = ['auto', 'manual']): array => array_map(fn (string $key): array => [
            'auto' => ['id' => $this->auto, 'kind' => 'email', 'title' => 'Send the offer', 'mode' => 'automatic', 'subject' => 'Your renewal offer', 'body' => 'Hello, the offer is attached.', ...$auto],
            'manual' => ['id' => $this->manual, 'kind' => 'task', 'title' => 'Check the answer'],
        ][$key] + ['gap' => $key === $order[0] ? 0 : 2], $order);
        $this->publish = function (?array $steps = null, array $settings = []): Sequence {
            $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', ...$settings, 'steps' => $steps ?? ($this->steps)()], 0);
            resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);

            return $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
        };
        $this->republish = function (array $draft): void {
            $current = $this->sequence->refresh();
            $saved = resolve(SaveSequence::class)->execute($this->owner, $current, ['name' => $current->name, ...$draft], $current->revision);
            resolve(PublishSequence::class)->execute($this->owner, $saved, $saved->revision);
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
        $this->due = fn () => $this->artisan('sequences:run-due')->assertSuccessful();
        $this->run = function (Enrollment $row): array {
            ($this->as)($this->owner);
            $this->withoutToken();

            return livewire(Recipients::class, ['sequenceId' => $row->sequence_id, 'enrollment' => $row->id])->viewData('progress') + [
                'row' => DB::table('sequence_runs')->where('id', $row->run_id)->first(),
                'progress' => Enrollment::query()->with('run')->findOrFail($row->id)->progressState(),
                'sql' => Enrollment::query()->inProgressState('automation_held')->whereKey($row->id)->exists(),
            ];
        };
        $this->effects = fn (): array => [Task::query()->count(), DB::table('emails')->count(), DB::table('sequence_tasks')->count(), DB::table('sequence_run_messages')->count()];
        $this->approvals = fn (): int => DB::table('sequence_plan_approvals')->count();
        $this->agent = function (array $abilities = ['read', 'create', 'update', 'email:send'], ?User $user = null): int {
            auth()->forgetGuards();
            $token = ($user ?? $this->owner)->createToken('Desk agent', $abilities);
            $this->withToken($token->plainTextToken);

            return $token->accessToken->getKey();
        };
        $this->connector = function (array $scopes, ?string $clientId = null): string {
            auth()->forgetGuards();
            $this->withoutToken();
            if ($clientId === null) {
                actAsOAuthClient($this->owner, $scopes, $this->workspace);

                return (string) DB::table('oauth_access_tokens')->value('client_id');
            }
            $first = (array) DB::table('oauth_access_tokens')->where('client_id', $clientId)->first();
            DB::table('oauth_access_tokens')->insert([...$first, 'id' => $id = Str::random(80), 'scopes' => json_encode($scopes)]);
            $this->owner->withAccessToken(new AccessToken([
                'oauth_access_token_id' => $id, 'oauth_client_id' => $clientId, 'oauth_user_id' => $this->owner->id, 'oauth_scopes' => $scopes,
            ]));
            auth()->guard('api')->setUser($this->owner);
            auth()->shouldUse('api');

            return $clientId;
        };
        $this->queries = function (Closure $run): Collection {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $run();
            DB::disableQueryLog();

            return collect(DB::getQueryLog())->pluck('query');
        };
        $this->authorityQueries = fn (Collection $queries): int => $queries
            ->filter(fn (string $sql): bool => (bool) preg_match('/sequence_plan_approvals|sequence_mailbox_consents|connected_accounts|oauth_clients/', $sql))->count();
        $this->record = fn (Opportunity $opportunity): array => [
            'sequence_id' => $this->sequence->id, 'source_type' => 'opportunity', 'source_id' => $opportunity->id,
            'recipient_id' => $this->person->id, 'address' => 'lee@northwind.test',
        ];
        $this->call = function (string $surface, string $tool, array $record): array {
            if ($surface === 'mcp') {
                return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                    'params' => ['name' => Str::kebab($tool).'-tool', 'arguments' => ['records' => [$record]]],
                ])->assertOk()->assertJsonMissingPath('error')->json('result.structuredContent.data.0');
            }
            [$method, $path] = match ($tool) {
                'SaveSequence' => ['POST', ''], 'PublishSequence' => ['POST', '/publish'], 'PreviewEnrollment' => ['POST', '/preview'],
                'EnrollRecords' => ['POST', '/enroll'], 'UpdateSequenceRun' => ['PATCH', '/runs'],
            };

            return $this->json($method, '/api/v1/sequences'.$path, ['records' => [$record]])->assertOk()->json('data.0');
        };
        $this->update = fn (string $surface, Enrollment $row, string $command, array $extra = []): array => ($this->call)($surface, 'UpdateSequenceRun', [
            'enrollment_id' => $row->id, 'step_id' => DB::table('sequence_runs')->where('id', $row->run_id)->value('step_id'),
            'revision' => DB::table('sequence_run_events')->where('run_id', $row->run_id)->count(),
            'command' => $command, 'request_id' => $command.'-'.Str::random(8), ...$extra,
        ]);
        $this->credential = fn (Enrollment $row): array => array_values((array) DB::table('sequence_enrollments')->where('id', $row->id)
            ->first(['credential_user_id', 'oauth_client_id', 'personal_access_token_id']));
        $this->pause = fn (Enrollment $row): Testable => livewire(StepControls::class, ['enrollmentId' => $row->id])
            ->set('reason', 'Customer is away')->call('apply', 'paused')->assertHasNoErrors();
        $this->retry = fn (Enrollment $row): Testable => livewire(Recipients::class, ['sequenceId' => $row->sequence_id, 'enrollment' => $row->id])
            ->call('retry', $row->id, $this->auto, DB::table('sequence_runs')->where('id', $row->run_id)->value('expected_event'));
        $this->start = function (string $surface, Opportunity $opportunity): array {
            $preview = ($this->call)($surface, 'PreviewEnrollment', ($this->record)($opportunity));

            return [$preview, ($this->call)($surface, 'EnrollRecords', $preview['record'] + ['request_id' => 'enroll-'.$opportunity->id])];
        };
    };
}
