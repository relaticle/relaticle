<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Actions\CancelQueuedEmails;
use Relaticle\EmailIntegration\Actions\UpdateEmailTemplate;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Filament\Pages\EmailInboxPage;
use Relaticle\EmailIntegration\Http\Controllers\ComposerTemplateController;
use Relaticle\EmailIntegration\Http\Controllers\EmailDraftController;
use Relaticle\EmailIntegration\Http\Controllers\EmailPageController;
use Relaticle\EmailIntegration\Http\Controllers\OutboxController;
use Relaticle\EmailIntegration\Http\Controllers\OutboxRetryController;
use Relaticle\EmailIntegration\Http\Presenters\EmailListRows;
use Relaticle\EmailIntegration\Http\Requests\EmailPageRequest;
use Relaticle\EmailIntegration\Http\ViewModels\EmailPageViewModel;
use Relaticle\EmailIntegration\Http\ViewModels\EmailTemplateFormViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Queries\ComposedEmailsQuery;
use Relaticle\EmailIntegration\Queries\EmailTemplatesQuery;
use Relaticle\EmailIntegration\Services\MailboxLinks;

mutates(EmailPageController::class, EmailDraftController::class, OutboxController::class, OutboxRetryController::class, ComposerTemplateController::class, EmailPageRequest::class, EmailPageViewModel::class, EmailTemplateFormViewModel::class, EmailListRows::class, ComposedEmailsQuery::class, EmailTemplatesQuery::class, CancelQueuedEmails::class, UpdateEmailTemplate::class, MailboxLinks::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');

    $this->user = User::factory()->withWorkspace()->create(['name' => 'Dana Reed', 'timezone' => 'America/New_York']);
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->url = EmailInboxPage::getUrl(tenant: $this->workspace);
    $this->frame = Str::beforeLast($this->url, '/').'/frame';
    $this->mailbox = emailPageMailbox($this->user, $this->workspace);

    $this->member = function (WorkspaceRole $role = WorkspaceRole::Member): User {
        $member = User::factory()->create(['timezone' => 'UTC']);
        $this->workspace->users()->attach($member, ['role' => $role->value]);
        $member->switchWorkspace($this->workspace);

        return $member;
    };
});

function emailPageMailbox(User $user, Workspace $workspace, array $values = []): ConnectedAccount
{
    return ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['user_id' => $user->getKey(), 'workspace_id' => $workspace->getKey(), ...$values]));
}

function writtenEmail(ConnectedAccount $mailbox, EmailStatus $status, string $subject, array $values = [], array $to = []): Email
{
    $email = Email::withoutEvents(fn (): Email => Email::query()->create([
        'workspace_id' => $mailbox->workspace_id,
        'user_id' => $mailbox->user_id,
        'connected_account_id' => $mailbox->getKey(),
        'subject' => $subject,
        'direction' => EmailDirection::OUTBOUND,
        'status' => $status,
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'creation_source' => EmailCreationSource::COMPOSE,
        ...$values,
    ]));

    foreach ($to as $address => $name) {
        $email->participants()->create(['email_address' => $address, 'name' => $name, 'role' => EmailParticipantRole::TO]);
    }

    return $email;
}

function templateOf(?User $creator, Workspace $workspace, string $name, array $values = []): EmailTemplate
{
    return EmailTemplate::factory()->create(['workspace_id' => $workspace->getKey(), 'created_by' => $creator?->getKey(), 'name' => $name, ...$values]);
}

it('lists the drafts of the member, the last one edited first', function (): void {
    writtenEmail($this->mailbox, EmailStatus::DRAFT, 'Older', ['updated_at' => now()->subDays(2)]);
    writtenEmail($this->mailbox, EmailStatus::DRAFT, 'Newer', ['updated_at' => now()->subHour(), 'snippet' => "Thanks &amp; talk\n soon"], ['ada@example.com' => 'Ada', 'bob@example.com' => null]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Emails/Index')
        ->where('connect', null)
        ->where('list.data', fn (Collection $rows): bool => $rows->pluck('subject')->all() === ['Newer', 'Older'])
        ->where('list.data.0.text', 'Thanks & talk soon')
        ->where('list.data.0.to', 'Ada, bob@example.com')
        ->where('list.data.0.edited', ['text' => '1 hour ago', 'phone' => '1h ago', 'full' => 'Nov 13, 2026 04:00'])
        ->where('tabs', fn (Collection $tabs): bool => $tabs->pluck('count', 'name')->all() === ['drafts' => '2', 'outbox' => '0', 'templates' => '0'])
        ->missing('ids'));
});

it('shows nothing of what a teammate or another workspace writes', function (string $address): void {
    $elsewhere = User::factory()->withWorkspace()->create();
    $mate = ($this->member)();

    foreach ([emailPageMailbox($mate, $this->workspace), emailPageMailbox($elsewhere, $elsewhere->currentWorkspace), emailPageMailbox($this->user, $elsewhere->currentWorkspace)] as $mailbox) {
        foreach ([EmailStatus::DRAFT, EmailStatus::QUEUED, EmailStatus::FAILED] as $status) {
            writtenEmail($mailbox, $status, 'Secret plan', ['snippet' => 'Secret text', 'last_error' => 'Secret error', 'privacy_tier' => EmailPrivacyTier::FULL], ['secret@example.com' => 'Secret name']);
        }
    }

    templateOf($mate, $this->workspace, 'Secret plan', ['subject' => 'Secret offer']);
    templateOf($elsewhere, $elsewhere->currentWorkspace, 'Secret plan of others', ['is_shared' => true]);

    $response = $this->get("{$this->url}?{$address}")
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('list.total', 0)
            ->where('tabs', fn (Collection $tabs): bool => $tabs->pluck('count')->unique()->all() === ['0'])
            ->reloadOnly('ids', fn (AssertableInertia $reload): AssertableInertia => $reload->where('ids', [])))
        ->assertOk();

    expect(Str::contains($response->getContent(), 'secret', ignoreCase: true))->toBeFalse();
})->with(['tab=drafts', 'tab=outbox', 'tab=failed', 'tab=templates', 'tab=drafts&search=plan', 'tab=templates&search=plan']);

it('changes nothing that is not the member\'s own', function (): void {
    $elsewhere = User::factory()->withWorkspace()->create();
    $mate = ($this->member)();
    $mailbox = emailPageMailbox($mate, $this->workspace);
    [$draft, $queued, $failed] = array_map(fn (EmailStatus $status): Email => writtenEmail($mailbox, $status, 'Secret subject'), [EmailStatus::DRAFT, EmailStatus::QUEUED, EmailStatus::FAILED]);
    $private = templateOf($mate, $this->workspace, 'Secret template');
    $shared = templateOf($mate, $this->workspace, 'Shared by a teammate', ['is_shared' => true]);
    $foreign = templateOf($elsewhere, $elsewhere->currentWorkspace, 'Secret template of others', ['is_shared' => true]);
    $change = ['name' => 'Taken', 'subject' => 'Taken', 'body_html' => '<p>Taken</p>', 'is_shared' => true];

    $this->deleteJson("{$this->frame}/email-drafts", ['ids' => [$draft->getKey()]])->assertOk();
    $this->deleteJson("{$this->frame}/outbox", ['ids' => [$queued->getKey()]])->assertOk();
    $this->putJson("{$this->frame}/outbox/{$queued->getKey()}", ['scheduled_for' => '2026-12-01T09:00'])->assertNotFound();
    $this->postJson("{$this->frame}/outbox/{$failed->getKey()}/retry")->assertNotFound();
    $this->postJson("{$this->frame}/composer", ['draft' => json_encode(['draftId' => $draft->getKey()])])->assertOk()->assertDontSee('Secret');

    foreach ([$private, $foreign] as $template) {
        $this->getJson("{$this->frame}/composer/templates/{$template->getKey()}")->assertNotFound()->assertDontSee('Secret');
        $this->putJson("{$this->frame}/composer/templates/{$template->getKey()}", $change)->assertNotFound();
    }

    $this->getJson("{$this->frame}/composer/templates/{$shared->getKey()}")->assertForbidden();
    $this->putJson("{$this->frame}/composer/templates/{$shared->getKey()}", $change)->assertForbidden();
    $this->deleteJson("{$this->frame}/composer/templates", ['ids' => [$private->getKey(), $shared->getKey(), $foreign->getKey()]])
        ->assertOk()
        ->assertJsonPath('status', 'danger')
        ->assertDontSee('Secret');

    expect(DB::table('emails')->orderBy('id')->pluck('status', 'id')->all())->toBe([$draft->getKey() => 'draft', $queued->getKey() => 'queued', $failed->getKey() => 'failed'])
        ->and(DB::table('emails')->whereNotNull('scheduled_for')->count())->toBe(0)
        ->and(DB::table('email_templates')->whereNull('deleted_at')->where('name', '!=', 'Taken')->count())->toBe(3);
});

it('shows the outbox by status, with what can be done to each email', function (string $address, array $subjects, array $can, ?string $error): void {
    writtenEmail($this->mailbox, EmailStatus::QUEUED, 'Now', ['scheduled_for' => now()], ['ada@example.com' => 'Ada']);
    writtenEmail($this->mailbox, EmailStatus::QUEUED, 'Later', ['scheduled_for' => now()->addDay()]);
    writtenEmail($this->mailbox, EmailStatus::SENDING, 'Going');
    writtenEmail($this->mailbox, EmailStatus::FAILED, 'Broken', ['last_error' => 'No answer']);
    writtenEmail($this->mailbox, EmailStatus::DRAFT, 'Draft');

    $this->get("{$this->url}?{$address}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('asked.tab', 'outbox')
        ->where('list.data', fn (Collection $rows): bool => $rows->pluck('subject')->all() === $subjects)
        ->where('list.data.0.can', $can)
        ->where('list.data.0.error', $error));
})->with([
    'queued' => ['tab=outbox', ['Now'], ['cancel' => true, 'reschedule' => true, 'retry' => false], null],
    'scheduled' => ['tab=outbox&tableFilters[status_tab][value]=scheduled', ['Later'], ['cancel' => true, 'reschedule' => true, 'retry' => false], null],
    'sending' => ['tab=outbox&tableFilters[status_tab][value]=sending', ['Going'], ['cancel' => false, 'reschedule' => false, 'retry' => false], null],
    'failed' => ['tab=outbox&tableFilters[status_tab][value]=failed', ['Broken'], ['cancel' => false, 'reschedule' => false, 'retry' => true], 'No answer'],
    'the failed tab of old links' => ['tab=failed', ['Broken'], ['cancel' => false, 'reschedule' => false, 'retry' => true], 'No answer'],
]);

it('names the recipients of an outbox email and the time of the member', function (): void {
    writtenEmail($this->mailbox, EmailStatus::QUEUED, 'Later', ['scheduled_for' => '2026-11-15 02:30:00'], ['ada@example.com' => 'Ada', 'bob@example.com' => null])
        ->participants()->create(['email_address' => 'boss@example.com', 'role' => EmailParticipantRole::BCC]);

    $this->get("{$this->url}?tab=outbox&tableFilters[status_tab][value]=scheduled")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.data.0.recipients', 'ada@example.com, bob@example.com')
        ->where('list.data.0.scheduled', ['text' => 'Nov 14, 2026 21:30', 'phone' => 'Nov 14', 'value' => '2026-11-14T21:30']));
});

it('finds, sorts and turns the pages of a list', function (): void {
    foreach (range(1, 30) as $number) {
        templateOf($this->user, $this->workspace, sprintf('Offer %02d', $number), ['created_at' => now()->subDays($number)]);
    }

    templateOf($this->user, $this->workspace, '50% off');
    $names = fn (string $address): array => array_column($this->get("{$this->url}?tab=templates&{$address}")->inertiaProps('list.data'), 'name');

    expect($names('sort=name:desc'))->toHaveCount(25)
        ->and($names('sort=name:desc')[0])->toBe('Offer 30')
        ->and($names('sort=name:desc&page=2'))->toBe(['Offer 05', 'Offer 04', 'Offer 03', 'Offer 02', 'Offer 01', '50% off'])
        ->and($names('sort=created_at:asc')[0])->toBe('Offer 30')
        ->and($names('search=offer+2&sort=name:asc'))->toBe(['Offer 02', 'Offer 12', 'Offer 20', 'Offer 21', 'Offer 22', 'Offer 23', 'Offer 24', 'Offer 25', 'Offer 26', 'Offer 27', 'Offer 28', 'Offer 29'])
        ->and($names('search=%25'))->toBe(['50% off'])
        ->and($names('page=99999999999999999999'))->toBe([])
        ->and($names('perPage=50'))->toHaveCount(31)
        ->and($names(''))->toHaveCount(31);

    $this->get("{$this->url}?tab=templates&perPage=25")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.overview', 'Showing 1 to 25 of 31 results')
        ->reloadOnly('ids', fn (AssertableInertia $reload): AssertableInertia => $reload->has('ids', 31)));
});

it('opens the first list for an address that makes no sense', function (string $address): void {
    writtenEmail($this->mailbox, EmailStatus::DRAFT, 'Mine');

    $this->get("{$this->url}?{$address}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('asked', ['tab' => 'drafts', 'search' => '', 'sort' => null, 'status' => 'queued', 'perPage' => 25])
        ->has('list.data', 1));
})->with(['tab=nope&sort=body_html:asc&page=-4&perPage=9999', 'tab[]=outbox&search[]=x&sort[]=y&page[]=1&tableFilters[status_tab][value][]=failed', 'tableFilters=x&sort=updated_at:sideways']);

it('reads a list of many rows with as many queries as a list of one', function (string $tab): void {
    $row = fn (int $number): Email|EmailTemplate => $tab === 'templates'
        ? templateOf($number % 2 === 0 ? $this->user : User::factory()->create(), $this->workspace, "Template {$number}", ['is_shared' => true])
        : writtenEmail($this->mailbox, $tab === 'drafts' ? EmailStatus::DRAFT : EmailStatus::QUEUED, "Email {$number}", to: ["ada{$number}@example.com" => 'Ada']);
    $read = function () use ($tab): int {
        DB::flushQueryLog();
        $this->get("{$this->url}?tab={$tab}")->assertOk();

        return count(DB::getQueryLog());
    };
    $row(1);
    DB::enableQueryLog();
    $read();
    $one = $read();
    array_map($row, range(2, 20));

    expect($read())->toBe($one);
})->with(['drafts', 'outbox', 'templates']);

it('deletes drafts with their files', function (): void {
    Storage::fake(EmailAttachment::disk());
    $drafts = [writtenEmail($this->mailbox, EmailStatus::DRAFT, 'One'), writtenEmail($this->mailbox, EmailStatus::DRAFT, 'Two')];
    $queued = writtenEmail($this->mailbox, EmailStatus::QUEUED, 'On its way');
    Storage::disk(EmailAttachment::disk())->put('email-attachments/plan.pdf', 'plan');
    EmailAttachment::query()->create(['email_id' => $drafts[0]->getKey(), 'filename' => 'plan.pdf', 'mime_type' => 'application/pdf', 'size' => 4, 'storage_path' => 'email-attachments/plan.pdf']);

    $this->deleteJson("{$this->frame}/email-drafts", ['ids' => [...array_map(fn (Email $draft): string => $draft->getKey(), $drafts), $queued->getKey()]])
        ->assertOk()
        ->assertJsonPath('status', 'success');

    expect(DB::table('emails')->pluck('subject')->all())->toBe(['On its way']);
    Storage::disk(EmailAttachment::disk())->assertMissing('email-attachments/plan.pdf');
});

it('cancels what still waits and says what was too late', function (): void {
    $waiting = writtenEmail($this->mailbox, EmailStatus::QUEUED, 'Waiting');
    $going = writtenEmail($this->mailbox, EmailStatus::SENDING, 'Going');

    $this->deleteJson("{$this->frame}/outbox", ['ids' => [$waiting->getKey()]])->assertOk()->assertJson(['status' => 'success', 'title' => 'Cancelled 1 email']);
    $other = writtenEmail($this->mailbox, EmailStatus::QUEUED, 'Waiting too');
    $this->deleteJson("{$this->frame}/outbox", ['ids' => [$going->getKey(), $other->getKey()]])->assertOk()->assertJsonPath('status', 'warning');

    expect([$waiting->refresh()->status, $going->refresh()->status, $other->refresh()->status])->toBe([EmailStatus::CANCELLED, EmailStatus::SENDING, EmailStatus::CANCELLED]);
});

it('moves an email to a later time in the zone of the member', function (): void {
    $email = writtenEmail($this->mailbox, EmailStatus::QUEUED, 'Waiting', ['scheduled_for' => now()]);
    $url = "{$this->frame}/outbox/{$email->getKey()}";

    $this->putJson($url, ['scheduled_for' => null])->assertJsonValidationErrorFor('scheduled_for');
    $this->putJson($url, ['scheduled_for' => '2026-11-13T04:59'])->assertJsonValidationErrorFor('scheduled_for');
    $this->putJson($url, ['scheduled_for' => '2026-11-13T05:30'])->assertOk()->assertJsonPath('status', 'success');

    expect($email->refresh()->scheduled_for->toDateTimeString())->toBe('2026-11-13 10:30:00');
});

it('tries a failed email again', function (): void {
    $email = writtenEmail($this->mailbox, EmailStatus::FAILED, 'Broken', ['last_error' => 'No answer', 'attempts' => 3]);

    $this->postJson("{$this->frame}/outbox/{$email->getKey()}/retry")->assertOk()->assertJsonPath('status', 'success');

    expect($email->refresh()->status)->toBe(EmailStatus::QUEUED);
});

it('warns when an email changed since the member saw it', function (): void {
    $sent = writtenEmail($this->mailbox, EmailStatus::SENT, 'Gone', ['sent_at' => now()]);

    $this->putJson("{$this->frame}/outbox/{$sent->getKey()}", ['scheduled_for' => '2026-12-01T09:00'])->assertOk()->assertJsonPath('status', 'warning');
    $this->postJson("{$this->frame}/outbox/{$sent->getKey()}/retry")->assertOk()->assertJsonPath('status', 'warning');

    expect($sent->refresh())->status->toBe(EmailStatus::SENT)->scheduled_for->toBeNull();
});

it('lets a member write, change and delete a template', function (): void {
    $this->postJson("{$this->frame}/composer/templates", ['name' => '', 'subject' => '', 'body_html' => ''])->assertJsonValidationErrors(['name', 'subject', 'body_html']);
    $this->postJson("{$this->frame}/composer/templates", ['name' => 'Welcome', 'subject' => 'Hello', 'body_html' => '<p>Hi <span data-type="mergeTag" data-id="name">name</span></p>', 'is_shared' => false])->assertCreated();
    $template = EmailTemplate::query()->sole();
    $url = "{$this->frame}/composer/templates/{$template->getKey()}";

    $this->getJson($url)->assertOk()
        ->assertJson(['name' => 'Welcome', 'subject' => 'Hello', 'isShared' => false, 'canShare' => true])
        ->assertJsonPath('text', fn (string $text): bool => str_contains($text, 'data-id="name"'));
    $this->putJson($url, ['name' => 'Welcome back', 'subject' => 'Hello again', 'body_html' => '<p>Hi<script>alert(1)</script></p>', 'is_shared' => true])->assertOk()->assertJsonPath('status', 'success');

    expect($template->refresh())->name->toBe('Welcome back')->subject->toBe('Hello again')->is_shared->toBeTrue()->body_html->not->toContain('<script')
        ->workspace_id->toBe($this->workspace->getKey())->created_by->toBe($this->user->getKey());

    $this->deleteJson("{$this->frame}/composer/templates", ['ids' => [$template->getKey()]])->assertOk()->assertJsonPath('status', 'success');
    expect(EmailTemplate::query()->count())->toBe(0);
});

it('keeps the template of a former member shared, and leaves it to those who manage email', function (): void {
    $orphan = templateOf(null, $this->workspace, 'Left behind', ['is_shared' => true]);
    $url = "{$this->frame}/composer/templates/{$orphan->getKey()}";
    $change = ['name' => 'Still here', 'subject' => 'Hello', 'body_html' => '<p>Hi</p>', 'is_shared' => false];

    $this->getJson($url)->assertOk()->assertJsonPath('canShare', false);
    $this->putJson($url, $change)->assertOk();
    expect($orphan->refresh())->name->toBe('Still here')->is_shared->toBeTrue();

    $this->actingAs(($this->member)());
    $this->putJson($url, [...$change, 'name' => 'Taken'])->assertForbidden();
    $this->deleteJson("{$this->frame}/composer/templates", ['ids' => [$orphan->getKey()]])->assertJsonPath('status', 'danger');
    expect($orphan->refresh()->name)->toBe('Still here');
});

it('offers a member only what they may do to a template', function (): void {
    $viewer = ($this->member)(WorkspaceRole::Viewer);
    emailPageMailbox($viewer, $this->workspace);
    templateOf($this->user, $this->workspace, 'Of Dana', ['is_shared' => true]);
    templateOf($viewer, $this->workspace, 'Of the viewer');

    $this->actingAs($viewer)->get("{$this->url}?tab=templates&sort=name:asc")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.data', fn (Collection $rows): bool => $rows->pluck('can', 'name')->all() === ['Of Dana' => ['update' => false, 'delete' => false], 'Of the viewer' => ['update' => true, 'delete' => true]])
        ->where('list.data.0.creator', 'Dana Reed'));
});

it('opens a saved draft in the composer', function (): void {
    $draft = writtenEmail($this->mailbox, EmailStatus::DRAFT, 'Half done', to: ['ada@example.com' => 'Ada']);

    $this->postJson("{$this->frame}/composer", ['draft' => json_encode(['draftId' => $draft->getKey()])])
        ->assertOk()
        ->assertJsonPath('draft.draftId', $draft->getKey())
        ->assertJsonPath('draft.subject', 'Half done')
        ->assertJsonPath('draft.to', ['ada@example.com']);
});

it('offers to connect a mailbox while the member has none of their own', function (): void {
    config()->set('services.gmail', ['client_id' => 'gmail', 'client_secret' => 'secret', 'redirect' => 'https://example.com']);
    config()->set('services.azure', ['client_id' => null, 'client_secret' => null]);

    $this->actingAs(($this->member)())->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('connect', 1)
        ->where('connect.0.provider', 'gmail')
        ->where('connect.0.url', fn (string $url): bool => str_contains($url, 'email-accounts/redirect'))
        ->missing('list')
        ->missing('tabs'));
});

it('keeps the lists while a mailbox has a problem, and not once it is gone', function (EmailAccountStatus $status, bool $hasLists): void {
    ConnectedAccount::withoutEvents(fn (): bool => $this->mailbox->update(['status' => $status]));

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('connect', fn (mixed $connect): bool => ($connect === null) === $hasLists));
})->with([
    'it lost its access' => [EmailAccountStatus::REAUTH_REQUIRED, true],
    'it could not sync' => [EmailAccountStatus::ERROR, true],
    'it was disconnected' => [EmailAccountStatus::DISCONNECTED, false],
]);

it('answers nobody while email is off or the workspace has no React pages', function (): void {
    config()->set('relaticle.features.react_pages', []);
    $this->get($this->url)->assertOk()->assertSeeLivewire(EmailInboxPage::class);
    $this->deleteJson("{$this->frame}/outbox", ['ids' => ['x']])->assertNotFound();

    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    Feature::define(EmailIntegration::class, false);
    Feature::flushCache();
    Feature::purge(EmailIntegration::class);
    $this->get($this->url)->assertForbidden();
    $this->deleteJson("{$this->frame}/email-drafts", ['ids' => ['x']])->assertClientError();
});
