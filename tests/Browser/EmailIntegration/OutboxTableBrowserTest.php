<?php

declare(strict_types=1);

use App\Models\User;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Livewire\OutboxTable;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;

mutates(OutboxTable::class);

it('keeps the row actions clear of the subject on a phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
    ]));

    Email::query()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'connected_account_id' => $account->id,
        'subject' => 'Renewal terms for the coming year',
        'direction' => EmailDirection::OUTBOUND,
        'status' => EmailStatus::QUEUED,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'creation_source' => EmailCreationSource::COMPOSE,
    ]);

    visitAs($user, "/app/{$workspace->slug}/email?tab=outbox", 393, 852)
        ->waitForText('Renewal terms for the coming year')
        ->assertScript(<<<'JS'
            (() => {
                const row = document.querySelector('.ei-mail-table .fi-ta-row');
                const actions = row.querySelector('.fi-ta-actions');
                const box = actions.getBoundingClientRect();
                const texts = [...row.querySelectorAll('.fi-ta-text-item')].filter((item) => ! actions.contains(item));

                return actions.querySelectorAll('a, button').length === 2
                    && texts.length > 0
                    && texts.every((item) => {
                        const text = item.getBoundingClientRect();

                        return text.right <= box.left || text.left >= box.right || text.bottom <= box.top || text.top >= box.bottom;
                    });
            })()
            JS, true)
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true)
        ->assertNoJavaScriptErrors();
});
