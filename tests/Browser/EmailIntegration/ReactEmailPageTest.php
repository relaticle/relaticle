<?php

declare(strict_types=1);

use App\Models\User;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Http\Controllers\EmailPageController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;

mutates(EmailPageController::class);
pest()->group('webkit');

it('finds, writes and deletes drafts, cancels an email and saves a template', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $mailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['user_id' => $user->getKey(), 'workspace_id' => $workspace->getKey()]));
    $write = fn (EmailStatus $status, string $subject): Email => Email::withoutEvents(fn (): Email => Email::query()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $user->getKey(),
        'connected_account_id' => $mailbox->getKey(),
        'subject' => $subject,
        'direction' => EmailDirection::OUTBOUND,
        'status' => $status,
        'creation_source' => EmailCreationSource::COMPOSE,
    ]));
    $write(EmailStatus::DRAFT, 'Acme renewal');
    $write(EmailStatus::DRAFT, 'Globex renewal');
    $write(EmailStatus::DRAFT, 'Kickoff agenda');
    $write(EmailStatus::QUEUED, 'Price list');
    $names = '[...document.querySelectorAll("[data-slot=email-lists] tbody tr[data-row]")].map((row) => row.querySelector("td:nth-child(2) span span").textContent).sort()';
    $address = 'decodeURIComponent(location.search)';

    visitAs($user, "/app/{$workspace->slug}/email", 1440, 900)
        ->assertScript($names, ['Acme renewal', 'Globex renewal', 'Kickoff agenda'])
        ->fill('[data-slot=email-lists] input[type=search]', 'renewal')
        ->assertScript($names, ['Acme renewal', 'Globex renewal'])
        ->assertScript($address, '?search=renewal')
        ->click(byRole('checkbox', 'Select/deselect item Acme renewal for bulk actions.'))
        ->click(byRole('button', 'Delete drafts'))
        ->click(byRole('button', 'Delete'))
        ->assertSee('1 draft deleted')
        ->assertScript($names, ['Globex renewal'])
        ->click('Globex renewal')
        ->fill('input[aria-label=To]', 'maya@globex.test,')
        ->assertScript('document.querySelector(".ei-recipient-chip").title', 'maya@globex.test')
        ->fill('#email-composer-subject', 'Globex renewal for 2027')
        ->click(byRole('button', 'Close'))
        ->assertScript($names, ['Globex renewal for 2027'])
        ->click(byRole('button', 'Outbox 1'))
        ->assertSee('Price list')
        ->assertScript($address, '?tab=outbox')
        ->click(byRole('button', 'Cancel'))
        ->click(byRole('button', 'Cancel email'))
        ->assertDontSee('Price list')
        ->assertSee('No emails in the outbox')
        ->click(byRole('button', 'Templates 0'))
        ->click(byRole('button', 'New template').' >> nth=0')
        ->fill(inRole('dialog', 'New template', 'input >> nth=0'), 'Follow up')
        ->fill(inRole('dialog', 'New template', 'input >> nth=1'), 'Good to meet you')
        ->typeSlowly(inRole('dialog', 'New template', '[contenteditable]'), 'Thanks for your time.', 5)
        ->click(byRole('button', 'Create'))
        ->assertScript('document.querySelector("[data-slot=email-lists] tbody").textContent.includes("Follow up")')
        ->assertNoJavaScriptErrors();
});
