<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Http\Controllers\EmailPageController;
use Relaticle\EmailIntegration\Http\Presenters\EmailListRows;
use Relaticle\EmailIntegration\Http\ViewModels\EmailPageViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Services\MailboxLinks;

mutates(EmailPageController::class, EmailPageViewModel::class, EmailListRows::class, MailboxLinks::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->url = route('app.email', $this->workspace);

    $this->account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'status' => 'active',
    ]));
});

function makeDraft(User $user, ConnectedAccount $account, array $overrides = []): Email
{
    return Email::query()->create(array_merge([
        'workspace_id' => $account->workspace_id,
        'user_id' => $user->id,
        'connected_account_id' => $account->id,
        'subject' => 'Half-written pitch',
        'direction' => EmailDirection::OUTBOUND,
        'status' => EmailStatus::DRAFT,
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'creation_source' => EmailCreationSource::COMPOSE,
    ], $overrides));
}

it('counts the drafts, the email still waiting to go out and the templates the member may use', function (): void {
    makeDraft($this->user, $this->account);
    makeDraft($this->user, $this->account, ['subject' => 'Second draft']);
    makeDraft($this->user, $this->account, ['subject' => 'Waiting to go out', 'status' => EmailStatus::QUEUED]);
    makeDraft($this->user, $this->account, ['subject' => 'Could not be delivered', 'status' => EmailStatus::FAILED]);

    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    EmailTemplate::factory()->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->user->id, 'is_shared' => false]);
    EmailTemplate::factory()->create(['workspace_id' => $this->workspace->id, 'created_by' => $teammate->id, 'is_shared' => true]);
    EmailTemplate::factory()->create(['workspace_id' => $this->workspace->id, 'created_by' => $teammate->id, 'is_shared' => false]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('tabs', fn (Collection $tabs): bool => $tabs->pluck('count', 'name')->all() === ['drafts' => '2', 'outbox' => '1', 'templates' => '2']));
});

it('offers a microsoft mailbox beside gmail once its client is configured', function (): void {
    config()->set('services.gmail', ['client_id' => 'gmail', 'client_secret' => 'secret', 'redirect' => 'https://example.com']);
    config()->set('services.azure.client_id', 'azure-client');
    $this->account->forceDelete();

    $connect = $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('connect', fn (Collection $links): bool => $links->pluck('provider')->all() === ['gmail', 'azure']))
        ->inertiaProps('connect');

    assertMailboxOAuthRedirectUrl($connect[0]['url'], 'gmail', $this->workspace);
    assertMailboxOAuthRedirectUrl($connect[1]['url'], 'azure', $this->workspace);
});

it('lists the drafts of a mailbox that may only read', function (): void {
    $this->account->update(['capabilities' => ['email' => true, 'send' => false, 'calendar' => false]]);
    makeDraft($this->user, $this->account);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('connect', null)
        ->where('list.data.0.subject', 'Half-written pitch'));
});

it('names who a draft without a subject is for', function (): void {
    makeDraft($this->user, $this->account, ['subject' => null])
        ->participants()->create(['email_address' => 'dana@halden.test', 'role' => EmailParticipantRole::TO]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.data.0.subject', '')
        ->where('list.data.0.to', 'dana@halden.test'));
});
