<?php

declare(strict_types=1);

use App\Data\SequenceSettings;
use Illuminate\Support\Facades\Lang;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\Sequences\Actions\PrepareStep;
use Relaticle\Sequences\Data\Definition;

mutates(PrepareStep::class);

beforeEach(sequenceDeliveryFixture());

beforeEach(function (): void {
    $this->signature = EmailSignature::factory()->default()->for($this->account, 'connectedAccount')->create([
        'name' => 'Work', 'content_html' => '<p>Olivia Owner<br><strong>Acme Sales</strong></p><script>alert(1)</script>',
    ]);
    $this->address = fn (?string $address): bool => $this->workspace->update(['sequence_settings' => new SequenceSettings($address)]);
    ($this->address)("Acme Sales <GmbH>\n1 Harbour Street, Hamburg");
    $this->order = ['Hello, the offer is attached.', 'Olivia Owner<br', 'Unsubscribe from these emails', 'Acme Sales &lt;GmbH&gt;', '1 Harbour Street, Hamburg'];
    $this->inOrder = function (string $body): void {
        $at = array_map(static fn (string $part): int|false => strpos($body, $part), $this->order);
        expect($at)->not->toContain(false)->and($at)->toBe(collect($at)->sort()->values()->all())
            ->and(array_map(static fn (string $part): int => substr_count($body, $part), $this->order))->toBe([1, 1, 1, 1, 1])
            ->and($body)->not->toContain('<script');
    };
});

it('puts the signature, the unsubscribe link and the address under the text, once each, also after a retry', function (): void {
    [$row] = ($this->refused)();
    $this->signature->update(['content_html' => '<p>Somebody else</p>']);
    ($this->address)('Another street');
    ($this->retry)($row)->assertHasNoErrors();
    ($this->covered)();
    ($this->due)();
    $mail = ($this->claim)(($this->mail)());
    ($this->work)($mail);

    [$refused, $sent] = array_column($this->requests, 'body_html');
    ($this->inOrder)($sent);
    expect($sent)->toBe($refused);
});

it('shows the sender the same end of the email before they approve it', function (): void {
    $row = ($this->ready)('draft');
    ($this->due)();
    $message = ($this->message)($row);
    ($this->inOrder)($message['body']);
    ($this->approve)($row)->assertHasNoErrors();
    ($this->outbox)();

    ($this->inOrder)($this->requests[0]['body_html']);
});

it('ends with the wording the author picked, in the language of the sender, and always with the link', function (string $wording): void {
    $this->owner->update(['locale' => 'de']);
    $this->settings = ['unsubscribe' => $wording, 'signature' => false];
    ($this->address)(null);
    ($this->ready)();
    ($this->due)();
    ($this->outbox)();

    $text = e(Lang::get("sequences::mail.unsubscribe.$wording", locale: 'de'));
    $body = $this->requests[0]['body_html'];
    expect($body)->toMatch('#^<p>Hello, the offer is attached\.</p><p data-sequence-unsubscribe><a href="[^"]+/unsubscribe/[^"]+" style="[^"]+">'.preg_quote($text, '#').'</a></p>$#')
        ->and($text)->not->toContain('sequences::')->not->toBe(e(Lang::get("sequences::mail.unsubscribe.$wording", locale: 'en')));
})->with(Definition::UNSUBSCRIBE);
