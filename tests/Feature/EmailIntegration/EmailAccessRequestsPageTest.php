<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Locales;
use Dom\HTMLDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Filament\Actions\CancelAccessRequestAction;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccessRequestsPage;
use Relaticle\EmailIntegration\Livewire\AccessRequestsTable;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Services\EmailSearchService;

mutates(AccessRequestsTable::class, EmailAccessRequestsPage::class, EmailSearchService::class, CancelAccessRequestAction::class, EmailAccessRequest::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);

    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    $this->email = Email::factory()->private()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->getKey(),
    ]);
});

describe('Request direction', function (): void {
    it('opens the requested email in the reader instead of linking to the inbox', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->callTableAction('openEmail', $request)
            ->assertDispatched('open-email-from-access-request', emailId: $this->email->getKey());
    });

    it('opens a full request for review without sharing the email', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->assertCanSeeTableRecords([$request])
            ->assertTableActionHidden('approveAccessRequest', $request)
            ->assertTableActionVisible('denyAccessRequest', $request)
            ->assertTableActionHidden('cancelAccessRequest', $request)
            ->assertSee('Review email')
            ->callTableAction('openEmail', $request)
            ->assertDispatched('review-email-access', requestId: $request->getKey());

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
        $this->assertDatabaseMissing('email_shares', ['email_id' => $this->email->id]);
    });

    it('only offers denial when the mailbox now blocks the sender', function (): void {
        EmailParticipant::factory()->from()->create(['email_id' => $this->email->id, 'email_address' => 'clara@northwind.test']);
        EmailBlocklist::factory()->email('clara@northwind.test')->create([
            'connected_account_id' => $this->account->id,
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
        ]);
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->create([
            'owner_id' => $this->user->id,
            'email_id' => $this->email->id,
        ]);

        livewire(AccessRequestsTable::class)
            ->assertSee(__('filament/pages/email-access-requests.request.email_unavailable'))
            ->assertTableActionHidden('openEmail', $request)
            ->assertTableActionHidden('approveAccessRequest', $request)
            ->assertTableActionVisible('denyAccessRequest', $request);
    });

    it('defaults to incoming requests where the user is the owner', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $incomingRequest = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        $requesterAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $requester->id,
        ]));

        $otherEmail = Email::factory()->private()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $requester->id,
            'connected_account_id' => $requesterAccount->getKey(),
        ]);

        $outgoingRequest = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $requester->id,
            'requester_id' => $this->user->id,
            'email_id' => $otherEmail->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->assertCanSeeTableRecords([$incomingRequest])
            ->assertCanNotSeeTableRecords([$outgoingRequest]);
    });

    it('filters sent requests by status and returns to incoming when reset', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $incomingRequest = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        $requesterAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $requester->id,
        ]));

        $otherEmail = Email::factory()->private()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $requester->id,
            'connected_account_id' => $requesterAccount->getKey(),
        ]);

        $outgoingRequest = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $requester->id,
            'requester_id' => $this->user->id,
            'email_id' => $otherEmail->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->assertCanSeeTableRecords([$outgoingRequest])
            ->assertCanNotSeeTableRecords([$incomingRequest])
            ->filterTable('status', EmailAccessRequestStatus::APPROVED->value)
            ->assertCountTableRecords(0)
            ->callAction(TestAction::make('showAllRequests')->table())
            ->assertCanSeeTableRecords([$outgoingRequest])
            ->resetTableFilters()
            ->assertCanSeeTableRecords([$incomingRequest])
            ->assertCanNotSeeTableRecords([$outgoingRequest]);
    });

    it('leaves an overdue pending request out of the list and its review actions', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $overdue = EmailAccessRequest::factory()->overdue()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);
        $denied = EmailAccessRequest::factory()->denied()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->assertCanSeeTableRecords([$denied])
            ->assertCanNotSeeTableRecords([$overdue]);
    });

    it('keeps a pending request with no deadline in the list', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $request = EmailAccessRequest::factory()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
            'expires_at' => null,
        ]);

        livewire(AccessRequestsTable::class)
            ->assertCanSeeTableRecords([$request])
            ->assertTableActionVisible('openEmail', $request)
            ->assertSee('Review email');
    });
});

describe('Sent history', function (): void {
    beforeEach(function (): void {
        $this->requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $this->workspace->users()->attach($this->requester, ['role' => 'member']);
        $this->actingAs($this->requester);

        $this->sent = EmailAccessRequest::factory()->state([
            'email_id' => $this->email->id,
            'owner_id' => $this->user->id,
            'requester_id' => $this->requester->id,
        ]);
    });

    it('clears a search with no matches without losing the sent direction or status', function (): void {
        $denied = $this->sent->denied()->count(4)->create();
        $pending = $this->sent->pending()->create();

        livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->assertCountTableRecords(5)
            ->searchTable('unmatched-term')
            ->assertCountTableRecords(0)
            ->assertSeeText('No results for "unmatched-term"')
            ->assertDontSeeText(__('filament/pages/email-access-requests.empty.outgoing_description'))
            ->filterTable('status', EmailAccessRequestStatus::DENIED->value)
            ->assertSeeText('No results for "unmatched-term"')
            ->assertDontSeeText(__('filament/pages/email-access-requests.empty.filtered_description'))
            ->assertDontSeeText(__('filament/pages/email-access-requests.empty.show_all'))
            ->assertSeeText(__('filament/pages/email-inbox.search.clear'))
            ->callAction(TestAction::make('clearSearch')->table())
            ->assertCanSeeTableRecords($denied)
            ->assertCanNotSeeTableRecords([$pending]);
    });

    it('links to one sent request even when the same email has a newer request', function (): void {
        $expired = $this->sent->create(['status' => EmailAccessRequestStatus::EXPIRED]);
        $pending = $this->sent->pending()->create();

        $url = EmailAccessRequestsPage::sentUrl($this->workspace, $expired->id);
        $sentUrl = EmailAccessRequestsPage::sentUrl($this->workspace);

        $this->get($url)->assertOk()
            ->assertSeeText(EmailAccessRequestStatus::EXPIRED->getLabel())
            ->assertSee($sentUrl)
            ->assertSeeText(__('filament/pages/email-access-requests.actions.all_sent'));

        $historyControls = ['fi-ta-search-field', 'fi-ta-filters-dropdown', 'fi-ta-col-manager', 'fi-ta-header-cell-sort-btn', 'fi-pagination'];

        Livewire::withQueryParams(['request' => $expired->id])
            ->test(AccessRequestsTable::class)
            ->assertCanSeeTableRecords([$expired])
            ->assertCanNotSeeTableRecords([$pending])
            ->assertDontSeeHtml($historyControls)
            ->assertTableActionHidden('requestAgain', $expired);

        parse_str(parse_url($sentUrl, PHP_URL_QUERY), $filters);
        Livewire::withQueryParams($filters)->test(AccessRequestsTable::class)
            ->assertSeeHtml($historyControls)
            ->assertCanSeeTableRecords([$expired, $pending])
            ->assertTableActionVisible('cancelAccessRequest', $pending);
    });

    it('reports an unavailable request without falling back to the rest of the sent history', function (): void {
        $mine = $this->sent->pending()->create();
        $theirs = $this->sent->denied()->create(['requester_id' => User::factory()]);
        $elsewhere = EmailAccessRequest::factory()->denied()->create(['requester_id' => $this->requester->id]);

        foreach ([$theirs->id, $elsewhere->id, 'unknown'] as $id) {
            Livewire::withQueryParams(['request' => $id])
                ->test(AccessRequestsTable::class)
                ->assertCountTableRecords(0)
                ->assertSee(__('filament/pages/email-access-requests.empty.unavailable'))
                ->assertSee(__('filament/pages/email-access-requests.actions.all_sent'))
                ->assertSee(EmailAccessRequestsPage::sentUrl($this->workspace));
        }

        Livewire::withQueryParams([])->test(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs, $elsewhere]);
    });

    it('opens the request form for an expired request and refreshes when a new request is sent', function (): void {
        $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
        $expired = $this->sent->create(['status' => EmailAccessRequestStatus::EXPIRED]);

        $table = livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->callTableAction('requestAgain', $expired)
            ->assertDispatched('request-email-access', emailId: $this->email->id);

        $pending = $this->sent->pending()->create();
        $table->dispatch('inbox-requests:changed')
            ->assertCanSeeTableRecords([$expired, $pending])
            ->assertTableActionHidden('requestAgain', $expired)
            ->assertTableActionHidden('requestAgain', $pending);
    });

    it('keeps the status but hides email details and retry when the message is no longer visible', function (): void {
        EmailParticipant::factory()->from()->create(['email_id' => $this->email->id, 'name' => 'Clara Bennett', 'email_address' => 'clara@northwind.test']);
        $expired = $this->sent->create(['status' => EmailAccessRequestStatus::EXPIRED]);

        livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->assertCanSeeTableRecords([$expired])
            ->assertSee(__('filament/pages/email-access-requests.request.email_unavailable'))
            ->assertDontSee('Clara Bennett')
            ->assertDontSee($this->email->subject)
            ->assertTableActionHidden('openEmail', $expired)
            ->assertTableActionHidden('requestAgain', $expired);
    });
});

describe('Empty state', function (): void {
    it('explains each direction when it has no requests', function (): void {
        livewire(AccessRequestsTable::class)
            ->assertSee(__('filament/pages/email-access-requests.empty.incoming_heading'))
            ->assertSee(__('filament/pages/email-access-requests.empty.incoming_description'))
            ->callAction(TestAction::make('showSentRequests')->table())
            ->assertSee(__('filament/pages/email-access-requests.empty.outgoing_heading'))
            ->assertSee(__('filament/pages/email-access-requests.empty.outgoing_description'))
            ->assertDontSeeText(__('filament/pages/email-access-requests.empty.show_sent'));
    });

    it('names the status filter and clears it when the filter hides every request', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->filterTable('status', EmailAccessRequestStatus::APPROVED->value)
            ->assertCanNotSeeTableRecords([$request])
            ->assertSee('No approved requests')
            ->callAction(TestAction::make('showAllRequests')->table())
            ->assertCanSeeTableRecords([$request]);
    });

    it('keeps remaining requests in view after deciding the last pending request on page two', function (): void {
        $requests = EmailAccessRequest::factory()->pending()->count(11)->create([
            'owner_id' => $this->user->id,
            'email_id' => $this->email->id,
        ]);
        $last = $requests->first();
        $last->forceFill(['created_at' => now()->subDay()])->save();

        livewire(AccessRequestsTable::class)
            ->set('tableRecordsPerPage', 10)
            ->filterTable('status', EmailAccessRequestStatus::PENDING->value)
            ->call('setPage', 2)
            ->assertCanSeeTableRecords([$last])
            ->callTableAction('denyAccessRequest', $last)
            ->assertNotDispatched('inbox-requests:changed')
            ->assertCanSeeTableRecords($requests->skip(1))
            ->assertCanNotSeeTableRecords([$last]);
    });

    it('words the filtered empty heading with the status as the language spells it', function (): void {
        $this->user->forceFill(['locale' => 'de'])->save();
        Locales::apply('de');

        livewire(AccessRequestsTable::class)
            ->filterTable('status', EmailAccessRequestStatus::APPROVED->value)
            ->assertSee('Keine genehmigten Anfragen')
            ->assertDontSee('genehmigt Anfragen');
    });
});

describe('approveAccessRequest action', function (): void {
    it('approves a subject request directly and sends a notification', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $this->workspace->users()->attach($requester, ['role' => 'member']);
        $subject = 'Northwind renewal '.str_repeat('A', 80).' final terms';
        $this->email->update(['subject' => $subject]);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->assertSeeText($subject)
            ->assertDontSee('Review email')
            ->callTableAction('approveAccessRequest', $request)
            ->assertDispatched('databaseNotificationsSent')
            ->assertNotified('Access request approved.');

        $this->assertDatabaseHas('email_shares', [
            'email_id' => $this->email->id,
            'shared_with' => $requester->id,
            'tier' => EmailPrivacyTier::SUBJECT->value,
        ]);
    });

    it('does nothing when a non-owner passes a request id', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $otherEmail = Email::factory()->private()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $this->account->getKey(),
        ]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $owner->id,
            'requester_id' => $requester->id,
            'email_id' => $otherEmail->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->assertCanNotSeeTableRecords([$request]);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
    });

    it('warns instead of confirming when the approval lost the decision', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $this->workspace->users()->attach($requester, ['role' => 'member']);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        $table = livewire(AccessRequestsTable::class);

        denyRequestMidDecision($request);

        $table->mountTableAction('approveAccessRequest', $request)
            ->assertNotified('This request is no longer pending.');

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED)
            ->and($request->fresh()->decided_by)->toBeNull();
    });
});

describe('denyAccessRequest action', function (): void {
    it('denies a pending request and sends a notification', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->assertSeeText(__('filament/pages/email-access-requests.actions.deny.label'))
            ->callTableAction('denyAccessRequest', $request)
            ->assertDispatched('databaseNotificationsSent')
            ->assertNotified('Access request denied.');
    });

    it('does nothing when a non-owner passes a request id', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $otherEmail = Email::factory()->private()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $this->account->getKey(),
        ]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $owner->id,
            'requester_id' => $requester->id,
            'email_id' => $otherEmail->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->assertCanNotSeeTableRecords([$request]);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
    });

    it('warns instead of confirming when the denial lost the decision', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $request = EmailAccessRequest::factory()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        $table = livewire(AccessRequestsTable::class)
            ->mountTableAction('denyAccessRequest', $request);

        denyRequestMidDecision($request);

        $table->callMountedTableAction()
            ->assertNotified('This request is no longer pending.');

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED)
            ->and($request->fresh()->decided_by)->toBeNull();
    });
});

describe('cancelAccessRequest action', function (): void {
    it('cancels a pending outgoing request', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $otherEmail = Email::factory()->private()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
        ]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $otherEmail->getKey(),
        ]);

        $table = livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->assertSeeText(__('filament/pages/email-access-requests.actions.cancel.label'))
            ->mountTableAction('cancelAccessRequest', $request)
            ->assertMountedActionModalSee(['Keep request', 'Cancel request', __('filament/pages/email-access-requests.request.email_unavailable')])
            ->assertMountedActionModalDontSee($otherEmail->subject);

        $modal = HTMLDocument::createFromString($table->getMountedActionModalHtml(), LIBXML_NOERROR);
        expect(trim($modal->querySelector('button[autofocus]')?->textContent ?? ''))->toBe('Keep request');

        $table->callMountedTableAction()
            ->assertDispatched('databaseNotificationsSent')
            ->assertCanSeeTableRecords([$request])
            ->assertNotified('Access request cancelled.');

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::CANCELLED);
    });

    it('does nothing when a non-requester passes a request id', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $otherEmail = Email::factory()->private()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
        ]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $owner->id,
            'requester_id' => $requester->id,
            'email_id' => $otherEmail->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->assertCanNotSeeTableRecords([$request]);

        expect(EmailAccessRequest::query()->whereKey($request->id)->exists())->toBeTrue();
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
    });

    it('does not delete an approved request', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $otherEmail = Email::factory()->private()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
        ]);

        $request = EmailAccessRequest::factory()->approved()->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $otherEmail->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->assertTableActionHidden('cancelAccessRequest', $request);

        expect(EmailAccessRequest::query()->whereKey($request->id)->exists())->toBeTrue();
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);
    });

    it('warns instead of confirming when the cancellation lost the decision', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $request = EmailAccessRequest::factory()->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $this->email->getKey(),
        ]);

        $table = livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->mountTableAction('cancelAccessRequest', $request);

        denyRequestMidDecision($request);

        $table->callMountedTableAction()
            ->assertNotified('This request is no longer pending.');

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED)
            ->and($request->fresh()->decided_by)->toBeNull();
    });
});

describe('getNavigationBadge', function (): void {
    it('returns the count of pending incoming requests as a string', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => User::factory()->create(['current_workspace_id' => $this->workspace->id])->id,
            'email_id' => $this->email->getKey(),
        ]);

        expect(EmailAccessRequestsPage::getNavigationBadge())->toBe('2');
    });

    it('returns null when there are no pending incoming requests', function (): void {
        expect(EmailAccessRequestsPage::getNavigationBadge())->toBeNull();
    });

    it('does not count approved or denied requests', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        EmailAccessRequest::factory()->approved()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        EmailAccessRequest::factory()->denied()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        expect(EmailAccessRequestsPage::getNavigationBadge())->toBeNull();
    });

    it('does not count outgoing pending requests in the badge', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $this->email->getKey(),
        ]);

        expect(EmailAccessRequestsPage::getNavigationBadge())->toBeNull();
    });

    it('does not count pending requests raised in another workspace', function (): void {
        $otherWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;
        $otherWorkspace->users()->attach($this->user, ['role' => 'member']);
        $requester = User::factory()->create(['current_workspace_id' => $otherWorkspace->id]);
        $otherAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $otherWorkspace->id,
            'user_id' => $this->user->id,
        ]));
        $otherEmail = Email::factory()->private()->create([
            'workspace_id' => $otherWorkspace->id,
            'user_id' => $this->user->id,
            'connected_account_id' => $otherAccount->getKey(),
        ]);

        EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $otherEmail->getKey(),
        ]);

        expect(EmailAccessRequestsPage::getNavigationBadge())->toBeNull();
    });

    it('does not count a request past its deadline', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        EmailAccessRequest::factory()->overdue()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        expect(EmailAccessRequestsPage::getNavigationBadge())->toBeNull();
    });
});

describe('subject privacy', function (): void {
    it('hides the email subject on outgoing requests when the viewer cannot see it', function (): void {
        $this->user->forceFill(['timezone' => 'UTC'])->save();
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
            'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
            'subject' => 'Confidential Thread XYZ',
            'sent_at' => '2025-04-02 12:00:00',
        ]);
        EmailParticipant::factory()->from()->create(['email_id' => $email->id, 'name' => 'Clara Bennett', 'email_address' => 'clara@northwind.test']);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->assertCanSeeTableRecords([$request])
            ->assertTableColumnStateSet('email.subject', __('filament/pages/email-inbox.subject.hidden'), $request)
            ->assertSeeText('Clara Bennett')
            ->assertSeeText('Apr 2, 2025 at 12:00 PM')
            ->assertTableActionHidden('openEmail', $request)
            ->assertDontSee('Confidential Thread XYZ')
            ->mountTableAction('cancelAccessRequest', $request)
            ->assertMountedActionModalSee([$owner->name, 'Clara Bennett', 'Apr 2, 2025 at 12:00 PM'])
            ->assertMountedActionModalDontSee('Confidential Thread XYZ');
    });

    it('hides the email subject on outgoing requests after access is denied', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
            'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
            'subject' => 'Denied Thread Secret',
        ]);

        $request = EmailAccessRequest::factory()->denied()->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->assertCanSeeTableRecords([$request])
            ->assertTableColumnStateSet('email.subject', __('filament/pages/email-inbox.subject.hidden'), $request)
            ->assertDontSee('Denied Thread Secret');
    });

    it('shows the email subject on outgoing requests after access is approved', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
            'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
            'subject' => 'Approved Thread Subject',
        ]);

        $request = EmailAccessRequest::factory()->approved()->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create([
            'email_id' => $email->getKey(),
            'workspace_id' => $this->workspace->id,
            'shared_by' => $owner->id,
            'shared_with' => $this->user->id,
        ]);

        livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->assertTableColumnStateSet('email.subject', 'Approved Thread Subject', $request)
            ->callTableAction('openEmail', $request)
            ->assertDispatched('open-email-from-access-request', emailId: $email->id);
    });

    it('shows the email subject on outgoing requests when the viewer already has subject access', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
            'privacy_tier' => EmailPrivacyTier::SUBJECT,
            'subject' => 'Visible Subject Line',
        ]);

        $request = EmailAccessRequest::factory()->pending()->forTier(EmailPrivacyTier::FULL)->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->assertTableActionHidden('openEmail', $request)
            ->assertTableColumnStateSet('email.subject', 'Visible Subject Line', $request)
            ->mountTableAction('cancelAccessRequest', $request)
            ->assertMountedActionModalSee('Visible Subject Line');
    });

    it('shows the email subject on incoming requests for the owner', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'connected_account_id' => $this->account->getKey(),
            'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
            'subject' => 'Owner Visible Subject',
        ]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->assertTableColumnStateSet('email.subject', 'Owner Visible Subject', $request);
    });

    it('does not match a hidden subject when searching outgoing requests', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'name' => 'Pat Owner']);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
            'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
            'subject' => 'Quarterly forecast secret',
        ]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->searchTable('Quarterly forecast secret')
            ->assertCanNotSeeTableRecords([$request])
            ->searchTable('Pat Owner')
            ->assertCanSeeTableRecords([$request]);
    });

    it('does not match the subject of a shared email the workspace hides from teammates', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'name' => 'Pat Owner']);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $email = Email::factory()->internal()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
            'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
            'subject' => 'Board restructuring draft',
        ]);

        $request = EmailAccessRequest::factory()->approved()->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create([
            'email_id' => $email->getKey(),
            'workspace_id' => $this->workspace->id,
            'shared_by' => $owner->id,
            'shared_with' => $this->user->id,
        ]);

        livewire(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->searchTable('Board restructuring')
            ->assertCanNotSeeTableRecords([$request])
            ->searchTable('Pat Owner')
            ->assertCanSeeTableRecords([$request]);
    });

    it('matches the subject when searching incoming requests as the owner', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'connected_account_id' => $this->account->getKey(),
            'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
            'subject' => 'Owner search subject',
        ]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->searchTable('Owner search subject')
            ->assertCanSeeTableRecords([$request]);
    });
});
