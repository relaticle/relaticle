<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Records\Presenters\RecordTabs;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Controllers\EmailController;
use Relaticle\EmailIntegration\Http\Controllers\RecordEmailController;
use Relaticle\EmailIntegration\Http\ViewModels\RecordEmailsViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\PreferredEmailCopyService;
use Relaticle\EmailIntegration\Services\PrivacyService;

mutates(
    PreferredEmailCopyService::class,
    PrivacyService::class,
    RecordEmailController::class,
    RecordEmailsViewModel::class,
    EmailController::class,
    EmailVisibilityService::class,
    RecordTabs::class,
);

/**
 * @return array{0: User, 1: ConnectedAccount}
 */
function createMailboxOwner(Workspace $team): array
{
    $user = User::factory()->create(['current_workspace_id' => $team->id]);
    $team->users()->attach($user, ['role' => 'member']);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));

    return [$user, $account];
}

/**
 * @return array{0: Email, 1: Email}
 */
function createSyncedCopies(
    Workspace $team,
    User $first,
    ConnectedAccount $firstAccount,
    User $second,
    ConnectedAccount $secondAccount,
    string $messageId,
    string $subject,
): array {
    $firstCopy = Email::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $first->id,
        'connected_account_id' => $firstAccount->getKey(),
        'rfc_message_id' => $messageId,
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'subject' => $subject,
        'sent_at' => now(),
        'is_internal' => false,
    ]);

    $secondCopy = Email::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $second->id,
        'connected_account_id' => $secondAccount->getKey(),
        'rfc_message_id' => $messageId,
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'subject' => $subject,
        'sent_at' => now()->subMinute(),
        'is_internal' => false,
    ]);

    return [$firstCopy, $secondCopy];
}

beforeEach(function (): void {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->ownerAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
    ]));

    [$this->workspacemate, $this->workspacemateAccount] = createMailboxOwner($this->workspace);

    $this->person = People::factory()->create([
        'workspace_id' => $this->workspace->id,
        'creator_id' => $this->owner->id,
    ]);

    [$this->ownerCopy, $this->workspacemateCopy] = createSyncedCopies(
        $this->workspace,
        $this->owner,
        $this->ownerAccount,
        $this->workspacemate,
        $this->workspacemateAccount,
        '<shared-thread@example.com>',
        'Acme renewal thread',
    );

    $this->person->emails()->attach([$this->ownerCopy->getKey(), $this->workspacemateCopy->getKey()]);
});

/**
 * @return list<array<string, mixed>>
 */
function personEmailRows(): array
{
    return test()->getJson(route('app.records.emails.index', ['workspace' => test()->workspace, 'records' => 'people', 'record' => test()->person]))->assertOk()->json('data');
}

function openPersonEmail(Email $email): TestResponse
{
    return test()->getJson(route('app.records.emails.show', ['workspace' => test()->workspace, 'records' => 'people', 'record' => test()->person, 'email' => $email]));
}

it('shows one row and offers no access request when two teammates synced the same message', function (): void {
    $this->actingAs($this->owner);

    $rows = personEmailRows();

    expect(array_column($rows, 'id'))->toBe([$this->ownerCopy->getKey()])
        ->and($rows[0]['subject'])->toBe('Acme renewal thread')
        ->and($rows[0]['canRead'])->toBeTrue()
        ->and($rows[0]['ask'])->toBeNull();
    openPersonEmail($this->ownerCopy)->assertOk()->assertJsonPath('id', $this->ownerCopy->getKey());
});

it('does not ask a teammate to request access when the message is already in their mailbox', function (): void {
    $this->actingAs($this->workspacemate);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    $rows = personEmailRows();

    expect(array_column($rows, 'id'))->toBe([$this->workspacemateCopy->getKey()])
        ->and($rows[0]['ask'])->toBeNull();
    openPersonEmail($this->workspacemateCopy)->assertOk()->assertJsonPath('id', $this->workspacemateCopy->getKey());
});

it('still asks a teammate without a mailbox copy to request access once', function (): void {
    $outsider = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($outsider, ['role' => 'member']);

    $this->actingAs($outsider);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    $rows = personEmailRows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['canRead'])->toBeFalse()
        ->and($rows[0]['ask']['owner'])->toBe($this->owner->name);
});

it('shows a teammate the copy shared with them over a more open copy of the same message', function (): void {
    $outsider = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($outsider, ['role' => 'member']);

    $this->workspacemateCopy->update(['privacy_tier' => EmailPrivacyTier::SUBJECT]);

    EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create([
        'workspace_id' => $this->workspace->id,
        'email_id' => $this->ownerCopy->getKey(),
        'shared_by' => $this->owner->id,
        'shared_with' => $outsider->id,
    ]);

    $this->actingAs($outsider);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    expect(array_column(personEmailRows(), 'id'))->toBe([$this->ownerCopy->getKey()]);
});

it('keeps distinct messages as separate record mailbox rows', function (): void {
    $other = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
        'connected_account_id' => $this->ownerAccount->getKey(),
        'rfc_message_id' => '<other-thread@example.com>',
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'subject' => 'Kickoff notes',
        'is_internal' => false,
    ]);

    $this->person->emails()->attach($other->getKey());

    $this->actingAs($this->owner);

    expect(collect(personEmailRows())->pluck('subject')->sort()->values()->all())->toBe(['Acme renewal thread', 'Kickoff notes']);
});

it('counts a duplicated synced message once on the emails tab badge', function (): void {
    $this->actingAs($this->owner);

    $this->get(route('app.people.view', ['workspace' => $this->workspace, 'record' => $this->person]))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->loadDeferredProps(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('lateBadges', fn (Collection $badges): bool => $badges->values()->all() === ['1'])));
});
