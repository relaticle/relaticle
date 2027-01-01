<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use App\Support\Locales;
use App\Web\Records\Presenters\RecordPageProps;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Actions\RequestEmailAccessAction;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\EmailController;
use Relaticle\EmailIntegration\Http\Controllers\EmailSharingController;
use Relaticle\EmailIntegration\Http\Controllers\RecordEmailController;
use Relaticle\EmailIntegration\Http\ViewModels\RecordEmailsViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailRead;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Services\EmailPresenter;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

mutates(
    RecordEmailController::class,
    RecordEmailsViewModel::class,
    EmailController::class,
    EmailAccessRequestController::class,
    EmailSharingController::class,
    EmailPresenter::class,
    EmailVisibilityService::class,
    Email::class,
    RequestEmailAccessAction::class,
    RecordPageProps::class,
);

beforeEach(function (): void {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;

    $this->viewer = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($this->viewer, ['role' => 'member']);

    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
    ]));

    $this->person = People::factory()->create([
        'workspace_id' => $this->workspace->id,
        'creator_id' => $this->owner->id,
    ]);

    $this->url = route('app.people.view', ['workspace' => $this->workspace, 'record' => $this->person]).'/emails';

    $this->email = function (array $attributes = []): Email {
        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->owner->id,
            'connected_account_id' => $this->account->getKey(),
            'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
            ...$attributes,
        ]);
        $this->person->emails()->attach($email->getKey());

        return $email;
    };

    $this->rows = fn (string $query = ''): array => $this->getJson("{$this->url}?{$query}")->assertOk()->json('data');

    $this->actingAs($this->owner);
});

function assertPersonEmailBadge(TestResponse $page, ?string $badge): void
{
    $page->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia->loadDeferredProps('badges', fn (AssertableInertia $loaded): AssertableInertia => $loaded
        ->where('lateBadges', fn (Collection $badges): bool => $badges->count() === 1 && $badges->first() === $badge)));
}

it('identifies the message and explains personal access without exposing hidden content', function (): void {
    $this->viewer->forceFill(['timezone' => 'UTC'])->save();
    $this->actingAs($this->viewer);

    $email = Email::factory()->inbound()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
        'connected_account_id' => $this->account->getKey(),
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'sent_at' => '2025-10-08 15:30:00',
    ]);
    EmailParticipant::factory()->from()->create(['email_id' => $email->getKey(), 'name' => 'Lena Ortiz', 'email_address' => 'lena@northwind.test']);
    EmailParticipant::factory()->bcc()->create(['email_id' => $email->getKey(), 'name' => 'Daniel Klein']);
    $this->person->emails()->attach($email->getKey());

    $response = $this->getJson($this->url)->assertOk();
    $ask = $response->json('data.0.ask');

    expect($ask['owner'])->toBe($this->owner->name)
        ->and($ask['subject'])->toBeNull()
        ->and($ask['context'])->toContain('Lena Ortiz')->toContain('Oct 8, 2025 at 3:30 PM')
        ->and(array_column($ask['levels'], 'value'))->toBe(['subject', 'full'])
        ->and(array_column($ask['levels'], 'description'))->toBe([
            __('filament/pages/record-emails.fields.tier_requested.descriptions.subject'),
            __('filament/pages/record-emails.fields.tier_requested.descriptions.full'),
        ])
        ->and($ask['request'])->toBeNull();

    $response->assertDontSee('Daniel Klein')->assertDontSee($email->subject)->assertDontSee($email->snippet);
});

it('asks only for the full email when a personal share already reveals the subject', function (): void {
    $this->actingAs($this->viewer);
    $email = ($this->email)();
    EmailShare::factory()->tier(EmailPrivacyTier::SUBJECT)->create([
        'email_id' => $email->getKey(),
        'shared_by' => $this->owner->id,
        'shared_with' => $this->viewer->id,
    ]);

    $ask = ($this->rows)()[0]['ask'];

    expect($ask['subject'])->toBe($email->subject)
        ->and(array_column($ask['levels'], 'value'))->toBe(['full']);

    $this->postJson("{$this->url}/{$email->getKey()}/requests", ['tier' => 'subject'])->assertForbidden();

    expect($email->accessRequests()->exists())->toBeFalse();
});

it('cancels only a request of the viewer on an email of this record', function (): void {
    $this->actingAs($this->viewer);
    [$email, $unlinked] = [($this->email)(), Email::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'connected_account_id' => $this->account->getKey(), 'privacy_tier' => EmailPrivacyTier::METADATA_ONLY])];
    $requests = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->state([
        'requester_id' => $this->viewer->id,
        'owner_id' => $this->owner->id,
        'email_id' => $email->getKey(),
    ]);
    $other = $requests->create(['requester_id' => User::factory()]);
    $elsewhere = $requests->create(['email_id' => $unlinked->getKey()]);

    $this->deleteJson("{$this->url}/{$email->getKey()}/requests/{$other->getKey()}")->assertOk()->assertJsonPath('status', 'warning');
    $this->deleteJson("{$this->url}/{$email->getKey()}/requests/{$elsewhere->getKey()}")->assertOk()->assertJsonPath('status', 'warning');
    $this->deleteJson("{$this->url}/{$unlinked->getKey()}/requests/{$elsewhere->getKey()}")->assertNotFound();

    expect($other->refresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
        ->and($elsewhere->refresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
});

it('offers the request form only to a member who cannot read the email and has nothing pending', function (string $case, bool $isOffered): void {
    $email = ($this->email)();
    $this->actingAs($this->viewer);

    match ($case) {
        'overdue request' => EmailAccessRequest::factory()->overdue()->create(['email_id' => $email->getKey(), 'requester_id' => $this->viewer->id, 'owner_id' => $this->owner->id]),
        'full share' => EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create(['email_id' => $email->getKey(), 'shared_by' => $this->owner->id, 'shared_with' => $this->viewer->id]),
        'owner' => $this->actingAs($this->owner),
    };

    $row = ($this->rows)()[0];

    expect($row['ask'] !== null)->toBe($isOffered)
        ->and($row['ask']['request'] ?? null)->toBeNull();
})->with([
    'once the previous request is overdue' => ['overdue request', true],
    'not with full access through a share' => ['full share', false],
    'not to the owner' => ['owner', false],
]);

it("clears the owner's previous shares when saved with an empty shares list", function (): void {
    $email = ($this->email)();
    EmailShare::factory()->create([
        'email_id' => $email->getKey(),
        'shared_by' => $this->owner->id,
        'shared_with' => $this->viewer->id,
        'tier' => EmailPrivacyTier::SUBJECT->value,
    ]);

    $this->putJson("{$this->url}/{$email->getKey()}/sharing", ['tier' => 'metadata_only', 'shares' => []])->assertOk();

    $this->assertDatabaseMissing('email_shares', ['email_id' => $email->getKey(), 'shared_with' => $this->viewer->id]);
});

it('keeps the read state of each reader to the reader, and shows the opening of the message to a full reader', function (): void {
    Notification::fake();
    [$newer, $older] = collect([now(), now()->subHour()])
        ->map(fn (CarbonImmutable $sentAt): Email => ($this->email)(['direction' => 'inbound', 'privacy_tier' => EmailPrivacyTier::FULL, 'sent_at' => $sentAt, 'snippet' => 'The discount is forty percent']))
        ->all();

    $this->actingAs($this->viewer);
    $this->getJson($this->url)->assertOk();
    expect(EmailRead::query()->exists())->toBeFalse();

    $this->getJson("{$this->url}/{$older->getKey()}")->assertOk()->assertJsonPath('snippet', 'The discount is forty percent');
    expect(EmailRead::query()->where('user_id', $this->viewer->id)->pluck('email_id')->all())->toBe([$older->getKey()]);

    $this->getJson("{$this->url}/{$newer->getKey()}")->assertOk();
    $this->actingAs($this->owner)->getJson($this->url)->assertOk();

    expect(EmailRead::query()->where('user_id', $this->viewer->id)->pluck('email_id')->all())->toEqualCanonicalizing([$older->getKey(), $newer->getKey()])
        ->and(EmailRead::query()->where('user_id', $this->owner->id)->exists())->toBeFalse();
});

it('names the sender and the recipients of each email in the list', function (): void {
    $email = ($this->email)(['direction' => 'inbound', 'privacy_tier' => EmailPrivacyTier::FULL]);
    EmailParticipant::factory()->from()->create(['email_id' => $email->getKey(), 'name' => 'Alex Sender', 'email_address' => 'alex@example.test']);
    EmailParticipant::factory()->to()->create(['email_id' => $email->getKey(), 'name' => 'Taylor Recipient', 'email_address' => 'taylor@example.test']);

    expect(($this->rows)()[0]['people'])->toBe('Alex Sender, Taylor Recipient');
});

it('lists a message two members synced once, as its most open copy', function (): void {
    $this->actingAs($this->viewer);

    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($teammate, ['role' => 'member']);
    $teammateAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));

    $open = ($this->email)([
        'rfc_message_id' => '<renewal-thread@example.com>',
        'subject' => 'Renewal terms',
        'sent_at' => CarbonImmutable::parse('2026-10-01 09:00:00'),
        'privacy_tier' => EmailPrivacyTier::FULL,
    ]);
    ($this->email)([
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateAccount->getKey(),
        'rfc_message_id' => '<renewal-thread@example.com>',
        'subject' => 'Renewal terms',
        'sent_at' => CarbonImmutable::parse('2026-10-02 09:00:00'),
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
    ]);

    expect(array_map(fn (array $row): array => [$row['id'], $row['subject']], ($this->rows)()))->toBe([[$open->getKey(), 'Renewal terms']]);
});

it('keeps an email the workspace hides from teammates off the record even when the owner shares it', function (): void {
    WorkspaceEmailBlocklist::factory()->protected()->email('vip@acme.test')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->owner->id,
    ]);

    $ownerEmail = function (bool $internal, string $sender): Email {
        $email = ($this->email)(['is_internal' => $internal]);
        EmailParticipant::factory()->from()->create(['email_id' => $email->getKey(), 'email_address' => $sender]);

        return $email;
    };

    $listed = $ownerEmail(false, 'client@acme.test');
    $internal = $ownerEmail(true, 'client@acme.test');
    $protected = $ownerEmail(false, 'vip@acme.test');

    foreach ([$internal, $protected] as $hidden) {
        EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create([
            'workspace_id' => $this->workspace->id,
            'email_id' => $hidden->getKey(),
            'shared_by' => $this->owner->id,
            'shared_with' => $this->viewer->id,
        ]);
    }

    $this->actingAs($this->viewer);

    expect(array_column(($this->rows)(), 'id'))->toBe([$listed->getKey()]);
    assertPersonEmailBadge($this->get(route('app.people.view', ['workspace' => $this->workspace, 'record' => $this->person])), '1');

    foreach ([$internal, $protected] as $hidden) {
        $this->getJson("{$this->url}/{$hidden->getKey()}")->assertNotFound();
    }
});

it('badges the emails tab with the count of emails the member may see', function (int $visible, int $private, string $as, ?string $badge): void {
    $this->person->forceFill(['email_count' => 2])->save();
    $make = fn (int $count, array $values): array => Email::factory()->count($count)->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'connected_account_id' => $this->account->getKey(), ...$values])->modelKeys();
    $this->person->emails()->attach([...$make($visible, []), ...$make($private, ['privacy_tier' => EmailPrivacyTier::PRIVATE])]);

    $this->actingAs($as === 'owner' ? $this->owner : $this->viewer);

    assertPersonEmailBadge($this->get(route('app.people.view', ['workspace' => $this->workspace, 'record' => $this->person])), $badge);
})->with([
    'the visible count, not the stored one' => [2, 0, 'owner', '2'],
    'at most 99+' => [100, 0, 'owner', '99+'],
    'nothing when the member sees none of the linked mail' => [0, 1, 'viewer', null],
]);

it('shows the avatar of the member who sent an email, and none for an outsider', function (string $direction, string $sender, string $avatar): void {
    $email = Email::factory()->{$direction}()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
        'connected_account_id' => $this->account->getKey(),
    ]);
    $address = $sender === 'colleague' ? mb_strtoupper($this->viewer->email) : $sender;
    EmailParticipant::factory()->from()->create(['email_id' => $email->getKey(), 'email_address' => $address, 'name' => 'Sender']);
    $this->person->emails()->attach($email->getKey());

    $expected = match ($avatar) {
        'none' => null,
        'owner' => $this->owner->profile_photo_url,
        'viewer' => $this->viewer->profile_photo_url,
    };

    expect(($this->rows)()[0]['sender']['image'])->toBe($expected);
})->with([
    'from outside the workspace' => ['inbound', 'lena@northwind.test', 'none'],
    'sent by the workspace from an alias' => ['outbound', 'sales@owner-alias.test', 'owner'],
    'sent to the mailbox by a member' => ['inbound', 'colleague', 'viewer'],
]);

it('writes the row timestamp in the language of the viewer', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00:00', 'UTC'));
    $this->owner->forceFill(['locale' => 'fr', 'timezone' => 'UTC'])->save();
    ($this->email)(['privacy_tier' => EmailPrivacyTier::FULL, 'sent_at' => CarbonImmutable::parse('2026-11-02 12:00:00', 'UTC')]);

    Locales::apply('fr');

    expect(($this->rows)()[0]['time'])->toBe('2 nov.');
});
