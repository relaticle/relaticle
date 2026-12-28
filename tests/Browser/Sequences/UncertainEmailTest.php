<?php

declare(strict_types=1);

use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\Sequences\Actions\SettleMessage;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Enrollment;

pest()->group('webkit');

mutates(Recipients::class, SettleMessage::class);

beforeEach(sequenceDeliveryFixture());

beforeEach(function (): void {
    $this->withVite();
    $this->url = fn (Enrollment $row): string => "/app/{$this->workspace->slug}/sequences/$row->sequence_id?tab=recipients&enrollment=$row->id";
});

it('asks what happened to an email nobody confirmed and marks it as sent by keyboard', function (): void {
    [$enrollment] = ($this->uncertain)();
    $focused = fn (string $selector): string => "document.activeElement === document.querySelector('$selector')";

    visitAs($this->owner, ($this->url)($enrollment), 1440, 900)
        ->assertSeeIn('[data-message-state]', 'Not confirmed')->assertMissing('[data-settle-form]')
        ->keys('[data-resend-message]', 'Enter')
        ->assertSeeIn('[data-settle-form]', 'You did not find it in the Sent folder.')->assertMissing('[data-sent-at]')
        ->assertMissing('[data-mark-sent]')->assertMissing('[data-run-menu]')->assertScript($focused('[data-confirm-settle]'), true)
        ->keys('[data-confirm-settle]', 'Escape')
        ->assertMissing('[data-settle-form]')->assertVisible('[data-run-menu]')->assertScript($focused('[data-resend-message]'), true)
        ->keys('[data-mark-sent]', 'Enter')
        ->assertSeeIn('[data-settle-form]', 'You found it in the Sent folder.')->assertScript($focused('[data-sent-at]'), true)
        ->keys('[data-confirm-settle]', 'Enter')
        ->assertMissing('[data-message-review]')->assertSeeIn('[data-run-now]', 'Call about the offer')
        ->assertScript($focused('[data-timeline] h2'), true)->assertNoJavaScriptErrors();

    expect(($this->stored)($enrollment)->state)->toBe('sent');
});

it('sends an email nobody confirmed again on a phone', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    ($this->covered)();

    visitAs($this->owner, ($this->url)($enrollment), 320, 568)
        ->click('[data-resend-message]')->assertVisible('[data-settle-form]')
        ->assertScript('document.documentElement.scrollWidth', 320)
        ->click('[data-confirm-settle]')
        ->assertMissing('[data-settle-form]')->assertSeeIn('[data-message-state]', 'Queued')
        ->assertScript('document.documentElement.scrollWidth', 320)->assertNoJavaScriptErrors();

    expect(($this->stored)($enrollment)->state)->toBe('queued')
        ->and($mail->refresh()->status)->toBe(EmailStatus::QUEUED);
});
