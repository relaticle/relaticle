<?php

declare(strict_types=1);

use App\Actions\Onboarding\DismissActivationChecklist;
use App\Actions\Onboarding\RemoveSampleData;
use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\WorkspaceActivationFacts;
use App\Support\CurrentWorkspace;
use App\Web\Onboarding\Controllers\GuideController;
use App\Web\Onboarding\Controllers\SampleDataController;
use App\Web\Onboarding\Presenters\ActivationGuide;
use App\Web\Onboarding\Presenters\SidebarGuide;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\MessageOrigin;
use Relaticle\EmailIntegration\Actions\AutoCreatePersonAction;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\MailboxHistoryImportService;
use Relaticle\EmailIntegration\Services\MailboxSyncTracker;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(DismissActivationChecklist::class, RemoveSampleData::class, WorkspaceActivationFacts::class, ActivationGuide::class, SidebarGuide::class, GuideController::class, SampleDataController::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;

    $this->actingAs($this->owner);
});

function guideOf(): ?array
{
    return test()->get(route('app.companies.index', test()->workspace))->assertOk()->inertiaProps('guide');
}

/**
 * @return array<string, bool>
 */
function guideSteps(): array
{
    return collect(guideOf()['steps'] ?? [])->pluck('isDone', 'key')->all();
}

/**
 * @return array<string, mixed>
 */
function guideStep(string $key): array
{
    return collect(guideOf()['steps'])->firstWhere('key', $key) ?? [];
}

/**
 * @return list<string>
 */
function guideQueries(): array
{
    $page = route('app.companies.index', test()->workspace);
    $first = test()->get($page)->assertOk()->inertiaPage();
    resolve(WorkspaceActivationFacts::class)->forget(test()->workspace);
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->get($page, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $first['version'],
        'X-Inertia-Partial-Component' => $first['component'],
        'X-Inertia-Partial-Data' => 'guide',
    ])->assertOk();
    DB::disableQueryLog();

    return array_map(fn (array $entry): string => (string) $entry['query'], DB::getQueryLog());
}

function composePromptUrl(string $key = 'prompt_empty'): string
{
    return route('app.chats', ['prompt' => __("filament/pages/dashboard.activation.steps.ask_rela.{$key}")]);
}

function seedSampleRecords(Workspace $workspace, User $owner): void
{
    foreach ([Company::class, People::class, Opportunity::class, Task::class, Note::class] as $model) {
        $model::factory()->create([
            'workspace_id' => $workspace->getKey(),
            'creator_id' => $owner->getKey(),
            'creation_source' => CreationSource::SAMPLE,
        ]);
    }
}

function removeSampleDataFrom(?string $referer = null): TestResponse
{
    $url = route('app.frame.sample-data.destroy', test()->workspace);

    return $referer === null ? test()->delete($url) : test()->from($referer)->delete($url, headers: ['X-Inertia' => 'true']);
}

function expectSampleRecordsIntact(Workspace $workspace): void
{
    foreach ([Company::class, People::class, Opportunity::class, Task::class, Note::class] as $model) {
        expect($model::query()->where('workspace_id', $workspace->getKey())->where('creation_source', CreationSource::SAMPLE)->exists())->toBeTrue();
    }
}

it('counts what the workspace made towards its steps', function (array $records, array $done): void {
    foreach ($records as $source) {
        People::factory()->create(['workspace_id' => $this->workspace->getKey(), 'creator_id' => $this->owner->getKey(), 'creation_source' => $source]);
    }

    expect(guideSteps())->toBe(['first_record' => false, 'sync_email' => false, 'ask_rela' => false, 'import' => false, 'invite' => false, ...$done]);
})->with([
    'a fresh workspace' => [[], []],
    'a record the workspace made' => [[CreationSource::WEB], ['first_record' => true]],
    'only seeded demo records' => [[CreationSource::SAMPLE], []],
    'only mailbox-synced records' => [[CreationSource::MAILBOX], []],
    'an imported record' => [[CreationSource::IMPORT], ['first_record' => true, 'import' => true]],
]);

it('hides the sync email step when email integration is disabled', function (): void {
    config()->set('relaticle.features.email_integration', false);
    Feature::flushCache();

    expect(array_keys(guideSteps()))->toBe(['first_record', 'ask_rela', 'import', 'invite']);
});

it('links each step where it is done, and seeds the composer for the assistant step', function (): void {
    expect(collect(guideOf()['steps'])->pluck('url', 'key')->all())->toBe([
        'first_record' => route('app.people.index', $this->workspace),
        'sync_email' => route('app.workspace.email', $this->workspace),
        'ask_rela' => composePromptUrl(),
        'import' => route('app.people.import', $this->workspace),
        'invite' => route('app.workspace.members', $this->workspace),
    ]);
});

it('shows a syncing row without a percent while the mailbox is still being listed', function (): void {
    ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->owner->getKey(),
        'sync_cursor' => null,
        'initial_sync_imported' => 12,
        'initial_sync_estimated' => 100,
    ]);

    expect(guideOf())
        ->sync->toBe(['percent' => null])
        ->and(guideSteps()['sync_email'])->toBeTrue();
});

it('shows the highest import percent when another mailbox is still at zero', function (): void {
    foreach (['starting@acme.example' => 10, 'halfway@acme.example' => 11] as $address => $pendingJobs) {
        $account = ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->getKey(),
            'user_id' => $this->owner->getKey(),
            'email_address' => $address,
            'sync_cursor' => 'history-done',
        ]);
        setHistoryImportBatchProgress(attachHistoryImportBatch($account), $address === 'starting@acme.example' ? 10 : 20, $pendingJobs);
    }

    expect(guideOf()['sync'])->toBe(['percent' => 45]);
});

it('does not show import progress on the checklist when store jobs failed', function (): void {
    $account = ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->owner->getKey(),
        'sync_cursor' => 'history-done',
    ]);
    $batchId = resolve(MailboxHistoryImportService::class)->startBatch($account)->id;
    $account->update(['history_import_batch_id' => $batchId]);
    DB::table('job_batches')->where('id', $batchId)->update([
        'total_jobs' => 100,
        'pending_jobs' => 0,
        'failed_jobs' => 1,
        'failed_job_ids' => json_encode(['failed-1']),
        'finished_at' => now()->getTimestamp(),
    ]);

    expect(guideOf()['sync'])->toBeNull()
        ->and(guideStep('sync_email')['url'])->toBe(route('app.workspace.email', $this->workspace));
});

it('keeps mailbox sync percent on the checklist while store jobs run after listing finishes', function (): void {
    $account = ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->owner->getKey(),
        'sync_cursor' => 'history-done',
        'initial_sync_imported' => 220,
        'initial_sync_estimated' => 224,
    ]);
    $batchId = resolve(MailboxHistoryImportService::class)->startBatch($account)->id;
    $account->update(['history_import_batch_id' => $batchId]);
    DB::table('job_batches')->where('id', $batchId)->update([
        'total_jobs' => 224,
        'pending_jobs' => 3,
        'failed_jobs' => 0,
        'finished_at' => null,
    ]);

    expect(guideOf()['sync'])->toBe(['percent' => 99])
        ->and(guideSteps()['sync_email'])->toBeTrue();
});

it('does not treat background incremental sync as an in-flight mailbox import', function (): void {
    $account = ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->owner->getKey(),
        'sync_cursor' => 'done',
        'last_synced_at' => now(),
    ]);
    MailboxSyncTracker::markEmailStarted($account);

    expect(guideOf()['sync'])->toBeNull()
        ->and(guideSteps()['sync_email'])->toBeTrue();
});

it('completes the invite step while an invitation is pending', function (): void {
    WorkspaceInvitation::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'email' => 'teammate@example.com',
        'role' => WorkspaceRole::Member->value,
    ]);

    expect(guideSteps()['invite'])->toBeTrue();
});

it('completes the assistant step only for a message the member typed', function (MessageOrigin $origin, bool $isDone): void {
    $conversationId = (string) Str::ulid();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'workspace_id' => $this->workspace->getKey(),
        'participant_type' => $this->owner->getMorphClass(),
        'participant_id' => $this->owner->getKey(),
        'title' => 'Pipeline check',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => $this->owner->getMorphClass(),
        'participant_id' => (string) $this->owner->getKey(),
        'role' => 'user',
        'content' => $origin === MessageOrigin::Typed ? 'hi' : MessageOrigin::Greeting->opener(),
        'agent' => 'crm',
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'origin' => $origin->value,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(guideSteps()['ask_rela'])->toBe($isDone);
})->with([
    'a typed message' => [MessageOrigin::Typed, true],
    'a prompt the member never typed' => [MessageOrigin::Greeting, false],
]);

it('ignores records and conversations belonging to another workspace', function (): void {
    $otherWorkspace = Workspace::factory()->create();
    People::factory()->create(['workspace_id' => $otherWorkspace->getKey(), 'creation_source' => CreationSource::WEB]);
    DB::table('agent_conversations')->insert([
        'id' => (string) Str::ulid(),
        'workspace_id' => $otherWorkspace->getKey(),
        'participant_type' => $this->owner->getMorphClass(),
        'participant_id' => $this->owner->getKey(),
        'title' => 'Elsewhere',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(guideSteps())->toMatchArray(['first_record' => false, 'ask_rela' => false]);
});

it('disappears for good once every step is done', function (): void {
    People::factory()->create(['workspace_id' => $this->workspace->getKey(), 'creation_source' => CreationSource::IMPORT]);
    WorkspaceInvitation::query()->create(['workspace_id' => $this->workspace->getKey(), 'email' => 'teammate@example.com', 'role' => WorkspaceRole::Member->value]);
    $conversationId = (string) Str::ulid();
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'workspace_id' => $this->workspace->getKey(),
        'participant_type' => $this->owner->getMorphClass(),
        'participant_id' => $this->owner->getKey(),
        'title' => 'Pipeline check',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => $this->owner->getMorphClass(),
        'participant_id' => (string) $this->owner->getKey(),
        'role' => 'user',
        'content' => 'hi',
        'agent' => 'crm',
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $this->owner->getKey(), 'sync_cursor' => 'history-complete']);

    expect(guideOf())->toBeNull()
        ->and($this->workspace->refresh()->activation_checklist_dismissed_at)->not->toBeNull()
        ->and(array_filter(guideQueries(), fn (string $sql): bool => str_contains($sql, 'creation_source')))->toBeEmpty();
});

it('stays hidden for a member who cannot manage the workspace and for an admin who does not own it', function (WorkspaceRole $role): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);

    expect(guideOf())->toBeNull();
})->with([WorkspaceRole::Member, WorkspaceRole::Admin]);

it('mentions sample data only while seeded records remain', function (): void {
    expect(guideOf()['hasSampleData'])->toBeFalse();

    People::factory()->create(['workspace_id' => $this->workspace->getKey(), 'creation_source' => CreationSource::SAMPLE]);
    resolve(WorkspaceActivationFacts::class)->forget($this->workspace);

    expect(guideOf()['hasSampleData'])->toBeTrue();
});

it('answers all five steps without repeating a query', function (): void {
    $log = collect(guideQueries());

    expect($log->filter(fn (string $sql): bool => str_contains($sql, 'creation_source')))->toHaveCount(1)
        ->and($log->filter(fn (string $sql): bool => str_contains($sql, 'agent_conversations')))->toHaveCount(1)
        ->and($log->filter(fn (string $sql): bool => str_contains($sql, 'workspace_invitations')))->toHaveCount(1);
});

it('shows the guide on every page of the workspace, not just home', function (string $page): void {
    expect($this->get(route($page, $this->workspace))->assertOk()->inertiaProps('guide.steps'))->toHaveCount(5);
})->with(['app.home', 'app.people.index']);

it('asks the assistant about the pipeline only once the workspace holds records, seeded ones included', function (?CreationSource $source, string $prompt, string $label): void {
    if ($source instanceof CreationSource) {
        People::factory()->create(['workspace_id' => $this->workspace->getKey(), 'creation_source' => $source]);
        resolve(WorkspaceActivationFacts::class)->forget($this->workspace);
    }

    expect(guideStep('ask_rela'))
        ->url->toBe(composePromptUrl($prompt))
        ->label->toBe(__("filament/pages/dashboard.activation.steps.ask_rela.{$label}"));
})->with([
    'no records' => [null, 'prompt_empty', 'label_empty'],
    'seeded records' => [CreationSource::SAMPLE, 'prompt', 'label'],
]);

it('offers to remove sample data only once the workspace holds a record that is not a sample', function (?CreationSource $source, bool $canRemove): void {
    seedSampleRecords($this->workspace, $this->owner);
    if ($source instanceof CreationSource) {
        People::factory()->create(['workspace_id' => $this->workspace->getKey(), 'creator_id' => null, 'creation_source' => $source]);
    }

    expect(guideOf()['canRemoveSampleData'])->toBe($canRemove);
})->with([
    'only samples' => [null, false],
    'a record of its own' => [CreationSource::WEB, true],
    'a record a mailbox sync brought' => [CreationSource::MAILBOX, true],
]);

it('removes every sample record and keeps the workspace\'s own and the mailbox-synced ones', function (): void {
    seedSampleRecords($this->workspace, $this->owner);
    $own = People::factory()->create(['workspace_id' => $this->workspace->getKey(), 'creator_id' => $this->owner->getKey(), 'creation_source' => CreationSource::WEB]);
    $synced = resolve(AutoCreatePersonAction::class)->execute('Dana Reyes', 'dana@northwind.io', $this->workspace->getKey(), $this->workspace);
    resolve(WorkspaceActivationFacts::class)->forget($this->workspace);
    expect(resolve(WorkspaceActivationFacts::class)->sampleRecordCount($this->workspace))->toBe(5);

    removeSampleDataFrom('https://evil.example/x')->assertHeader('X-Inertia-Location', route('app.home'));

    foreach ([Company::class, People::class, Opportunity::class, Task::class, Note::class] as $model) {
        expect($model::query()->where('workspace_id', $this->workspace->getKey())->where('creation_source', CreationSource::SAMPLE)->exists())->toBeFalse();
    }
    expect(People::query()->whereKey($own->getKey())->exists())->toBeTrue()
        ->and(People::query()->whereKey($synced->getKey())->exists())->toBeTrue()
        ->and(guideOf()['hasSampleData'])->toBeFalse()
        ->and(guideOf()['canRemoveSampleData'])->toBeFalse();
});

it('returns to the app page the member came from', function (): void {
    seedSampleRecords($this->workspace, $this->owner);
    People::factory()->create(['workspace_id' => $this->workspace->getKey(), 'creator_id' => $this->owner->getKey()]);
    $referer = route('app.people.index', $this->workspace);

    removeSampleDataFrom($referer)->assertRedirect($referer);
});

it('removes the sample data of the workspace it is given when no workspace is bound', function (): void {
    seedSampleRecords($this->workspace, $this->owner);
    People::factory()->create(['workspace_id' => $this->workspace->getKey(), 'creator_id' => $this->owner->getKey(), 'creation_source' => CreationSource::WEB]);
    resolve(CurrentWorkspace::class)->forget();

    $removed = resolve(RemoveSampleData::class)->execute($this->owner, $this->workspace);

    expect($removed)->toBeGreaterThan(0)
        ->and($this->workspace->people()->where('creation_source', CreationSource::SAMPLE)->exists())->toBeFalse();
});

it('refuses removal while the workspace holds nothing but sample records', function (): void {
    seedSampleRecords($this->workspace, $this->owner);

    removeSampleDataFrom()->assertUnprocessable();

    expectSampleRecordsIntact($this->workspace);
});

it('refuses removal from a member and an admin who do not own the workspace', function (WorkspaceRole $role): void {
    seedSampleRecords($this->workspace, $this->owner);
    People::factory()->create(['workspace_id' => $this->workspace->getKey(), 'creator_id' => $this->owner->getKey(), 'creation_source' => CreationSource::WEB]);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);

    removeSampleDataFrom()->assertForbidden();

    expectSampleRecordsIntact($this->workspace);
})->with([WorkspaceRole::Member, WorkspaceRole::Admin]);

it('refuses removal from the owner of a different workspace', function (): void {
    seedSampleRecords($this->workspace, $this->owner);
    $intruder = User::factory()->withPersonalWorkspace()->create();

    expect(fn (): int => resolve(RemoveSampleData::class)->execute($intruder, $this->workspace))
        ->toThrow(fn (HttpException $exception) => expect($exception->getStatusCode())->toBe(403));

    expectSampleRecordsIntact($this->workspace);
});
