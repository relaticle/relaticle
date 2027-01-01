<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use Relaticle\EmailIntegration\Enums\EmailCategory;
use Relaticle\EmailIntegration\Http\Controllers\RecordEmailController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailLabel;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Services\EmailPresenter;

mutates(RecordEmailController::class, EmailPresenter::class, Email::class, EmailCategory::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;

    $this->account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    $this->person = People::factory()->create([
        'workspace_id' => $this->workspace->id,
        'creator_id' => $this->user->id,
    ]);

    $this->actingAs($this->user);
});

it('shows the system category tag on a record mailbox row', function (): void {
    $email = Email::factory()->inbound()->full()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->getKey(),
        'subject' => 'Q3 campaign recap',
        'snippet' => 'Last month campaign numbers are in.',
    ]);

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'name' => 'Maya Outreach',
        'email_address' => 'maya@acme.test',
    ]);

    EmailLabel::factory()->category(EmailCategory::Marketing->value)->create([
        'email_id' => $email->getKey(),
    ]);

    $this->person->emails()->attach($email->getKey());

    $this->getJson(route('app.records.emails.index', ['workspace' => $this->workspace, 'records' => 'people', 'record' => $this->person]))
        ->assertOk()
        ->assertJsonPath('data.0.subject', 'Q3 campaign recap')
        ->assertJsonPath('data.0.category', EmailCategory::Marketing->value);
});

it('resolves the classifier label the store path actually writes', function (): void {
    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->getKey(),
    ]);

    EmailLabel::factory()->category(EmailCategory::Marketing->value)->create([
        'email_id' => $email->getKey(),
    ]);

    expect($email->fresh(['labels'])->categoryLabel()?->label)->toBe(EmailCategory::Marketing->value);
});

it('hides the Other fallback instead of showing a category tag', function (): void {
    $email = Email::factory()->inbound()->full()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->getKey(),
        'subject' => 'Catching up next week',
        'snippet' => 'Are you free Thursday afternoon?',
    ]);

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'name' => 'Jane External',
        'email_address' => 'jane@external.test',
    ]);

    EmailLabel::factory()->category(EmailCategory::Other->value)->create([
        'email_id' => $email->getKey(),
    ]);

    $this->person->emails()->attach($email->getKey());

    expect($email->fresh(['labels'])->categoryLabel())->toBeNull();

    $this->getJson(route('app.records.emails.index', ['workspace' => $this->workspace, 'records' => 'people', 'record' => $this->person]))
        ->assertOk()
        ->assertJsonPath('data.0.subject', 'Catching up next week')
        ->assertJsonPath('data.0.category', null);
});
