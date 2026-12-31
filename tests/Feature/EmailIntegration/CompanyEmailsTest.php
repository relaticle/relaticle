<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\CompanyResource;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Exceptions\AiException;
use Relaticle\EmailIntegration\Agents\ThreadSummarizer;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\EmailController;
use Relaticle\EmailIntegration\Http\Controllers\EmailSharingController;
use Relaticle\EmailIntegration\Http\Controllers\EmailSummaryController;
use Relaticle\EmailIntegration\Http\Controllers\InboxEmailController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxImportRetryController;
use Relaticle\EmailIntegration\Http\Controllers\RecordEmailController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailBody;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailRead;
use Relaticle\EmailIntegration\Models\EmailThread;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Notifications\EmailAccessRequestedNotification;
use Relaticle\EmailIntegration\Notifications\EmailSharedNotification;
use Relaticle\EmailIntegration\Queries\OpenedEmailQuery;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;
use Relaticle\EmailIntegration\Services\EmailPresenter;

mutates(EmailController::class, OpenedEmailQuery::class, InboxEmailController::class, MailboxImportRetryController::class, RecordEmailController::class, EmailSharingController::class, EmailSummaryController::class, EmailAccessRequestController::class, EmailPresenter::class, RecordEmailsQuery::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-10 10:00:00');
    Notification::fake();
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Marcus Reid']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->teammate = User::factory()->create(['name' => 'Sofia Alvarez']);
    $this->workspace->users()->attach($this->teammate, ['role' => WorkspaceRole::Member->value]);
    $this->teammate->switchWorkspace($this->workspace);
    $this->actingAs($this->owner);
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $this->owner->getKey()]));
    $this->company = Company::factory()->for($this->workspace)->create();
    $this->email = function (array $attributes = [], string $body = '<p>Two redlines</p>'): Email {
        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->getKey(), 'user_id' => $this->owner->getKey(), 'connected_account_id' => $this->account->getKey(),
            'subject' => 'Data processing terms', 'snippet' => 'Legal finished', ...$attributes,
        ]);
        EmailParticipant::factory()->from()->create(['email_id' => $email->getKey(), 'name' => 'Hannah Brooks', 'email_address' => 'hannah@figma.test']);
        EmailBody::factory()->create(['email_id' => $email->getKey(), 'body_html' => $body]);
        $this->company->emails()->attach($email->getKey());

        return $email;
    };
    $this->page = CompanyResource::getUrl(panel: 'app', tenant: $this->workspace)."/{$this->company->getKey()}";
    $this->url = "{$this->page}/emails";
});

it('lists the emails of the company, newest first, in pages, and searches them', function (): void {
    ($this->email)(['subject' => 'Renewal 100% agreed', 'sent_at' => now()->subDay()]);
    ($this->email)(['subject' => 'Kickoff', 'sent_at' => now()->subHour()]);
    Email::factory()->full()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $this->owner->getKey(), 'connected_account_id' => $this->account->getKey(), 'subject' => 'Another company']);
    $subjects = fn (string $query): array => $this->getJson("{$this->url}?{$query}")->assertOk()->json('data.*.subject');

    expect($subjects(''))->toBe(['Kickoff', 'Renewal 100% agreed'])
        ->and($subjects('search=renewal'))->toBe(['Renewal 100% agreed'])
        ->and($subjects('search=nothing'))->toBe([]);

    foreach (range(1, RecordEmailsQuery::PER_PAGE - 1) as $day) {
        ($this->email)(['subject' => "Older {$day}", 'sent_at' => now()->subDays($day + 1)]);
    }

    expect($subjects('page=1'))->toHaveCount(RecordEmailsQuery::PER_PAGE)
        ->and($subjects('page=2'))->toBe(['Older 19']);
});

it('opens an email without its scripts and marks it as read for the reader only', function (): void {
    $email = ($this->email)(['privacy_tier' => EmailPrivacyTier::FULL], '<p>Two redlines</p><script>alert(1)</script>');

    $html = $this->getJson("{$this->url}/{$email->getKey()}")
        ->assertOk()
        ->assertJsonPath('subject', 'Data processing terms')
        ->assertJsonPath('sender.name', 'Hannah Brooks')
        ->assertJsonPath('canShare', true)
        ->assertJsonPath('requests', null)
        ->json('html');

    expect($html)->toContain('Two redlines')->not->toContain('alert(1)')
        ->and(EmailRead::query()->pluck('user_id')->all())->toBe([$this->owner->getKey()]);
});

it('shows a teammate no more of an email than its level allows', function (EmailPrivacyTier $tier, ?string $subject, array $levels): void {
    $email = ($this->email)(['privacy_tier' => $tier]);
    $this->actingAs($this->teammate);

    $row = $this->getJson($this->url)->assertOk()->assertJsonCount(1, 'data')->json('data.0');

    expect($row['subject'])->toBe($subject ?? __('filament/pages/email-inbox.subject.hidden'))
        ->and($row['snippet'])->toBe('')
        ->and($row['canRead'])->toBeFalse()
        ->and($row['ask']['subject'])->toBe($subject)
        ->and(array_column($row['ask']['levels'], 'value'))->toBe($levels)
        ->and($this->getJson("{$this->url}?search=processing")->json('data'))->toHaveCount($subject === null ? 0 : 1);

    $this->getJson("{$this->url}/{$email->getKey()}")->assertForbidden();
    $this->postJson("{$this->url}/{$email->getKey()}/summary")->assertForbidden();
    expect(EmailRead::query()->count())->toBe(0);
})->with([
    'participants only' => [EmailPrivacyTier::METADATA_ONLY, null, ['subject', 'full']],
    'subject line' => [EmailPrivacyTier::SUBJECT, 'Data processing terms', ['full']],
]);

it('answers 404 for an email that is private, on another company or in another workspace', function (): void {
    $private = ($this->email)(['privacy_tier' => EmailPrivacyTier::PRIVATE]);
    $elsewhere = Email::factory()->full()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $this->owner->getKey(), 'connected_account_id' => $this->account->getKey()]);
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $this->getJson("{$this->url}/{$elsewhere->getKey()}")->assertNotFound();
    $this->putJson("{$this->url}/{$elsewhere->getKey()}/sharing", ['tier' => 'full'])->assertNotFound();
    $this->getJson(str_replace($this->company->getKey(), $foreign->getKey(), $this->url))->assertNotFound();

    $this->actingAs($this->teammate);
    $this->getJson($this->url)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("{$this->url}/{$private->getKey()}")->assertNotFound();
    $this->postJson("{$this->url}/{$private->getKey()}/requests", ['tier' => 'full'])->assertNotFound();
});

it('lets only the owner change who sees an email', function (): void {
    $email = ($this->email)();
    $sharing = "{$this->url}/{$email->getKey()}/sharing";
    $shares = [['tier' => 'full', 'shared_with' => [$this->teammate->getKey()]]];

    $this->putJson($sharing, ['tier' => 'subject', 'shares' => $shares])->assertOk()->assertJsonPath('status', 'success');
    $this->getJson($sharing)
        ->assertJsonPath('tier', 'subject')
        ->assertJsonPath('shares', $shares)
        ->assertJsonPath('teammates', [['id' => $this->teammate->getKey(), 'label' => 'Sofia Alvarez']]);
    Notification::assertSentTo($this->teammate, EmailSharedNotification::class);

    $stranger = User::factory()->withWorkspace()->create();
    $this->putJson($sharing, ['tier' => 'subject', 'shares' => [['tier' => 'full', 'shared_with' => [$stranger->getKey()]]]])->assertJsonValidationErrorFor('shares.0.shared_with.0');
    $this->putJson($sharing, ['tier' => 'everything'])->assertJsonValidationErrorFor('tier');

    $this->actingAs($this->teammate);
    $this->getJson("{$this->url}/{$email->getKey()}")->assertOk()->assertJsonPath('canShare', false);
    $this->getJson($sharing)->assertForbidden();
    $this->putJson($sharing, ['tier' => 'full'])->assertForbidden();
    expect($email->refresh()->privacy_tier)->toBe(EmailPrivacyTier::SUBJECT);
});

it('keeps the sharing of an email working after a member it was shared with left', function (): void {
    $email = ($this->email)();
    $sharing = "{$this->url}/{$email->getKey()}/sharing";
    $stays = User::factory()->create(['name' => 'Theo Lang']);
    $this->workspace->users()->attach($stays, ['role' => WorkspaceRole::Member->value]);
    $this->putJson($sharing, ['tier' => 'subject', 'shares' => [
        ['tier' => 'full', 'shared_with' => [$this->teammate->getKey(), $stays->getKey()]],
    ]])->assertOk();

    $this->workspace->removeUser($this->teammate);

    $shares = $this->getJson($sharing)->assertOk()->json('shares');

    expect($shares)->toBe([['tier' => 'full', 'shared_with' => [$stays->getKey()]]]);
    $this->putJson($sharing, ['tier' => 'subject', 'shares' => $shares])->assertOk();
    expect($email->shares()->pluck('shared_with')->all())->toBe([$stays->getKey()]);
});

it('sends a request to the owner once and takes it back', function (): void {
    $email = ($this->email)();
    $requests = "{$this->url}/{$email->getKey()}/requests";
    $this->actingAs($this->teammate);

    $this->postJson($requests, [])->assertJsonValidationErrorFor('tier');
    $this->postJson($requests, ['tier' => 'full'])->assertOk()->assertJsonPath('status', 'success');
    $this->postJson($requests, ['tier' => 'full'])->assertOk()->assertJsonPath('status', 'warning');
    Notification::assertSentToTimes($this->owner, EmailAccessRequestedNotification::class, 1);

    $id = $this->getJson($this->url)->json('data.0.ask.request.id');
    $this->deleteJson("{$requests}/{$id}")->assertOk()->assertJsonPath('status', 'success');
    $this->deleteJson("{$requests}/{$id}")->assertOk()->assertJsonPath('status', 'warning');

    expect(EmailAccessRequest::query()->sole()->status)->toBe(EmailAccessRequestStatus::CANCELLED)
        ->and($this->getJson($this->url)->json('data.0.ask.request'))->toBeNull();
});

it('lets the owner answer a request, and nobody else', function (string $decision, bool $canRead): void {
    $email = ($this->email)();
    $asked = EmailAccessRequest::factory()->create(['email_id' => $email->getKey(), 'owner_id' => $this->owner->getKey(), 'requester_id' => $this->teammate->getKey()]);
    $answer = "{$this->url}/{$email->getKey()}/requests/{$asked->getKey()}";

    $this->actingAs($this->teammate)->putJson($answer, ['decision' => 'approved'])->assertForbidden();
    $this->actingAs($this->owner);
    $this->getJson("{$this->url}/{$email->getKey()}")->assertJsonPath('requests.items.0.name', 'Sofia Alvarez')->assertJsonPath('requests.items.0.canShare', true);
    $this->putJson($answer, ['decision' => 'cancelled'])->assertJsonValidationErrorFor('decision');
    $this->putJson($answer, ['decision' => $decision])->assertOk()->assertJsonPath('status', 'success');
    $this->putJson($answer, ['decision' => $decision])->assertOk()->assertJsonPath('status', 'warning');

    expect($asked->refresh()->status)->toBe(EmailAccessRequestStatus::from($decision))
        ->and($this->actingAs($this->teammate)->getJson($this->url)->json('data.0.canRead'))->toBe($canRead);
})->with([
    'shared' => ['approved', true],
    'denied' => ['denied', false],
]);

it('sums up the thread of an email and says when the provider failed', function (): void {
    $thread = EmailThread::factory()->create(['workspace_id' => $this->workspace->getKey(), 'connected_account_id' => $this->account->getKey()]);
    $email = ($this->email)(['thread_id' => $thread->thread_id]);
    $summary = "{$this->url}/{$email->getKey()}/summary";

    ThreadSummarizer::fake(['Legal asks for two changes.']);
    $this->postJson($summary)->assertOk()->assertJsonPath('text', 'Legal asks for two changes.')->assertJsonPath('isFailed', false);

    $email->update(['subject' => 'Changed terms']);
    ThreadSummarizer::fake(fn () => throw new AiException('down'));
    $this->postJson($summary)->assertOk()->assertJsonPath('text', null)->assertJsonPath('isFailed', true);

    $alone = ($this->email)();
    $this->postJson("{$this->url}/{$alone->getKey()}/summary")->assertOk()->assertJsonPath('text', null)->assertJsonPath('isFailed', false);
});

it('asks a member without a mailbox to connect one, and brings them back to the emails', function (): void {
    config()->set('services.gmail.client_id', 'gmail-client');
    $this->actingAs($this->teammate);
    $list = fn (): TestResponse => $this->getJson($this->url)->assertOk()->assertJsonPath('canCompose', false);

    parse_str((string) parse_url((string) collect($list()->json('connect'))->firstWhere('provider', 'gmail')['url'], PHP_URL_QUERY), $query);
    expect($query['return'])->toBe("{$this->page}?relation=4");

    ($this->email)();
    $list()->assertJsonPath('connect', null);
});

it('says why the emails of a company are hidden', function (): void {
    $domains = $this->company->customAttributes()->where('code', CompanyField::DOMAINS->value)->firstOrFail();
    $this->company->saveCustomAttributeValue($domains, ['figma.test'], $this->workspace);
    WorkspaceEmailBlocklist::factory()->protected()->domain('figma.test')->create(['workspace_id' => $this->workspace->getKey(), 'created_by' => $this->owner->getKey()]);
    $email = ($this->email)();

    $this->getJson($this->url)
        ->assertOk()
        ->assertJsonPath('hidden.heading', __('filament/pages/record-emails.protected.heading'))
        ->assertJsonPath('canCompose', false)
        ->assertJsonPath('connect', null)
        ->assertJsonCount(0, 'data');
    $this->getJson("{$this->url}/{$email->getKey()}")->assertNotFound();
});

it('opens an email from the Inbox only for a member who may read it', function (): void {
    $email = ($this->email)(['privacy_tier' => EmailPrivacyTier::SUBJECT]);
    $foreign = Email::factory()->full()->create();
    $frame = Str::before($this->page, '/companies').'/frame';

    $this->getJson("{$frame}/inbox-emails/email/{$email->getKey()}")
        ->assertJsonPath('id', $email->getKey())
        ->assertJsonPath('strings.composer.download_attachment', __('filament/emails/composer.actions.download_attachment'))
        ->assertJsonPath('strings.form.search', __('custom-attributes::custom-attributes.option.search_placeholder'));
    $this->getJson("{$frame}/emails/{$email->getKey()}")->assertJsonPath('subject', 'Data processing terms')->assertJsonPath('canShare', true);
    $this->getJson("{$frame}/inbox-emails/email/{$foreign->getKey()}")->assertJsonPath('notice.status', 'warning');
    $this->getJson("{$frame}/emails/{$foreign->getKey()}")->assertNotFound();

    $this->actingAs($this->teammate);
    $this->getJson("{$frame}/inbox-emails/email/{$email->getKey()}")->assertJsonPath('notice.status', 'warning');
    $this->getJson("{$frame}/emails/{$email->getKey()}")->assertForbidden();
});

it('reviews one request from the Inbox and offers the form to a member who has not asked yet', function (): void {
    $email = ($this->email)(['privacy_tier' => EmailPrivacyTier::SUBJECT]);
    $frame = Str::before($this->page, '/companies').'/frame';
    $form = "{$frame}/inbox-emails/access/{$email->getKey()}";
    $this->actingAs($this->teammate)->getJson($form)->assertJsonPath('form.levels.0.value', 'full');

    $asked = EmailAccessRequest::factory()->create(['email_id' => $email->getKey(), 'owner_id' => $this->owner->getKey(), 'requester_id' => $this->teammate->getKey()]);
    EmailAccessRequest::factory()->create(['email_id' => $email->getKey(), 'owner_id' => $this->owner->getKey()]);
    $this->getJson($form)->assertJsonPath('notice.status', 'warning');
    $this->getJson("{$frame}/inbox-emails/request/{$asked->getKey()}")->assertJsonPath('notice.status', 'warning');

    $this->actingAs($this->owner);
    $this->getJson("{$frame}/inbox-emails/request/{$asked->getKey()}")->assertJsonPath('request', $asked->getKey());
    $this->getJson("{$frame}/emails/{$email->getKey()}?request={$asked->getKey()}")->assertJsonCount(1, 'requests.items')->assertJsonPath('requests.items.0.id', $asked->getKey());
    $this->putJson("{$frame}/emails/{$email->getKey()}/requests/{$asked->getKey()}", ['decision' => 'approved'])->assertJsonPath('status', 'success');
    $this->getJson("{$frame}/inbox-emails/request/{$asked->getKey()}")->assertJsonPath('notice.status', 'warning');
});

it('retries the import of a mailbox only for its owner', function (): void {
    $retry = Str::before($this->page, '/companies')."/frame/mailboxes/{$this->account->getKey()}/retry";

    $this->postJson($retry, ['batchId' => 'gone'])->assertOk()->assertJsonPath('status', 'danger');
    $this->actingAs($this->teammate)->postJson($retry, ['batchId' => 'gone'])->assertNotFound();
});
