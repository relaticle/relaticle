<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Actions\UpdateSignatureAction;
use Relaticle\EmailIntegration\Http\Controllers\SignatureController;
use Relaticle\EmailIntegration\Http\Presenters\SignatureCards;
use Relaticle\EmailIntegration\Http\Requests\SignatureRequest;
use Relaticle\EmailIntegration\Http\ViewModels\SignaturesViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Services\HtmlSanitizerService;

mutates(SignatureController::class, SignaturesViewModel::class, SignatureCards::class, SignatureRequest::class, UpdateSignatureAction::class, HtmlSanitizerService::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->url = "/app/{$this->workspace->slug}/workspace/email/signatures";
    $this->frame = "/app/{$this->workspace->slug}/frame/signatures";

    $this->account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'email_address' => 'sender@example.com',
    ]));
});

it('offers the default mailbox first, not merely the oldest', function (): void {
    $newer = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'email_address' => 'default@example.com',
        'is_default' => true,
    ]));

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('mailboxes', fn (Collection $mailboxes): bool => $mailboxes->pluck('value')->all() === [$newer->id, $this->account->id]));
});

it('makes an edited signature the default and clears the previous default', function (): void {
    $previousDefault = EmailSignature::factory()->default()->create(['connected_account_id' => $this->account->id, 'user_id' => $this->user->id, 'name' => 'Old Default']);
    $other = EmailSignature::factory()->create(['connected_account_id' => $this->account->id, 'user_id' => $this->user->id, 'name' => 'Other']);

    $this->putJson("{$this->frame}/{$other->id}", ['name' => 'Other', 'content_html' => '<p>Other</p>', 'is_default' => true])
        ->assertOk()
        ->assertJson(['title' => 'Signature updated.']);

    expect($other->fresh()->is_default)->toBeTrue()
        ->and($previousDefault->fresh()->is_default)->toBeFalse();
});

it('sanitizes signature html on the signatures page', function (): void {
    EmailSignature::factory()->create([
        'connected_account_id' => $this->account->id,
        'user_id' => $this->user->id,
        'name' => 'XSS Signature',
        'content_html' => '<b>hi</b><script>alert(document.cookie)</script><img src=x onerror=alert(1)>',
    ]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('signatures.0.html', fn (string $html): bool => str_contains($html, 'hi') && ! str_contains($html, '<script') && ! str_contains($html, 'onerror')));
});
