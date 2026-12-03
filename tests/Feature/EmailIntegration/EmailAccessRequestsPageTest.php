<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\User;
use App\Support\Locales;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccessRequestsPage;
use Relaticle\EmailIntegration\Livewire\AccessRequestsTable;
use Relaticle\EmailIntegration\Livewire\Concerns\InteractsWithEmailAccessRequests;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Services\EmailSearchService;

mutates(AccessRequestsTable::class, EmailAccessRequestsPage::class, InteractsWithEmailAccessRequests::class, EmailSearchService::class);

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

describe('Tab switching', function (): void {
    it('opens the requested email in the reader instead of linking to the inbox', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->callTableAction('openEmail', $request)
            ->assertDispatched('open-email-from-access-request', emailId: $this->email->getKey());
    });

    it('shows incoming requests in a table with the available review actions', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->assertCanSeeTableRecords([$request])
            ->assertTableActionVisible('approveAccessRequest', $request)
            ->assertTableActionVisible('denyAccessRequest', $request)
            ->assertTableActionHidden('cancelAccessRequest', $request);
    });

    it('defaults to incoming tab and shows requests where user is owner', function (): void {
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

    it('shows outgoing requests after switching to outgoing tab', function (): void {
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
            ->call('setTab', 'outgoing')
            ->assertCanSeeTableRecords([$outgoingRequest])
            ->assertCanNotSeeTableRecords([$incomingRequest]);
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
            ->assertTableActionVisible('approveAccessRequest', $request);
    });
});

describe('Empty state', function (): void {
    it('explains each tab when it has no requests', function (): void {
        livewire(AccessRequestsTable::class)
            ->assertSee(__('filament/pages/email-access-requests.empty.incoming_heading'))
            ->assertSee(__('filament/pages/email-access-requests.empty.incoming_description'))
            ->call('setTab', 'outgoing')
            ->assertSee(__('filament/pages/email-access-requests.empty.outgoing_heading'))
            ->assertSee(__('filament/pages/email-access-requests.empty.outgoing_description'));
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
    it('approves a pending request and sends a notification', function (): void {
        $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $this->workspace->users()->attach($requester, ['role' => 'member']);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->callTableAction('approveAccessRequest', $request)
            ->assertDispatched('databaseNotificationsSent')
            ->assertNotified('Access request approved.');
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

        $request = EmailAccessRequest::factory()->create([
            'owner_id' => $this->user->id,
            'requester_id' => $requester->id,
            'email_id' => $this->email->getKey(),
        ]);

        $table = livewire(AccessRequestsTable::class)
            ->mountTableAction('approveAccessRequest', $request);

        denyRequestMidDecision($request);

        $table->callMountedTableAction()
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

        livewire(AccessRequestsTable::class)
            ->call('setTab', 'outgoing')
            ->callTableAction('cancelAccessRequest', $request)
            ->assertDispatched('databaseNotificationsSent')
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
            ->call('setTab', 'outgoing')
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
            ->call('setTab', 'outgoing')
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
        ]);

        $request = EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->call('setTab', 'outgoing')
            ->assertCanSeeTableRecords([$request])
            ->assertTableColumnStateSet('email.subject', __('filament/pages/email-inbox.subject.hidden'), $request)
            ->assertDontSee('Confidential Thread XYZ');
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
            ->call('setTab', 'outgoing')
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
            ->call('setTab', 'outgoing')
            ->assertTableColumnStateSet('email.subject', 'Approved Thread Subject', $request);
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
        Company::factory()->create(['workspace_id' => $this->workspace->id])->emails()->attach($email->id);

        $request = EmailAccessRequest::factory()->pending()->forTier(EmailPrivacyTier::FULL)->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->call('setTab', 'outgoing')
            ->assertTableColumnStateSet('email.subject', 'Visible Subject Line', $request);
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
            ->call('setTab', 'outgoing')
            ->searchTable('Quarterly forecast secret')
            ->assertCanNotSeeTableRecords([$request])
            ->searchTable('Pat Owner')
            ->assertCanSeeTableRecords([$request]);
    });

    it('does not match the subject of an unlinked teammate email when searching outgoing requests', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'name' => 'Pat Owner']);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
            'privacy_tier' => EmailPrivacyTier::SUBJECT,
            'subject' => 'Unlinked forecast secret',
        ]);

        $request = EmailAccessRequest::factory()->pending()->forTier(EmailPrivacyTier::FULL)->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->call('setTab', 'outgoing')
            ->assertTableColumnStateSet('email.subject', __('filament/pages/email-inbox.subject.hidden'), $request)
            ->searchTable('Unlinked forecast secret')
            ->assertCanNotSeeTableRecords([$request])
            ->searchTable('Pat Owner')
            ->assertCanSeeTableRecords([$request]);
    });

    it('does not match the subject of a linked internal teammate email when searching outgoing requests', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'name' => 'Pat Owner']);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
            'privacy_tier' => EmailPrivacyTier::SUBJECT,
            'subject' => 'Internal forecast secret',
            'is_internal' => true,
        ]);
        Company::factory()->create(['workspace_id' => $this->workspace->id])->emails()->attach($email->id);

        $request = EmailAccessRequest::factory()->pending()->forTier(EmailPrivacyTier::FULL)->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->call('setTab', 'outgoing')
            ->assertTableColumnStateSet('email.subject', __('filament/pages/email-inbox.subject.hidden'), $request)
            ->searchTable('Internal forecast secret')
            ->assertCanNotSeeTableRecords([$request])
            ->searchTable('Pat Owner')
            ->assertCanSeeTableRecords([$request]);
    });

    it('does not match the subject of a linked teammate email whose participants are all protected when searching outgoing requests', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'name' => 'Pat Owner']);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
            'privacy_tier' => EmailPrivacyTier::SUBJECT,
            'subject' => 'Protected forecast secret',
            'is_internal' => false,
        ]);
        EmailParticipant::factory()->from()->create(['email_id' => $email->id, 'email_address' => 'vip@client.test']);
        Company::factory()->create(['workspace_id' => $this->workspace->id])->emails()->attach($email->id);
        WorkspaceEmailBlocklist::factory()->protected()->email('vip@client.test')->create([
            'workspace_id' => $this->workspace->id,
            'created_by' => $owner->id,
        ]);

        $request = EmailAccessRequest::factory()->pending()->forTier(EmailPrivacyTier::FULL)->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->call('setTab', 'outgoing')
            ->assertTableColumnStateSet('email.subject', __('filament/pages/email-inbox.subject.hidden'), $request)
            ->searchTable('Protected forecast secret')
            ->assertCanNotSeeTableRecords([$request])
            ->searchTable('Pat Owner')
            ->assertCanSeeTableRecords([$request]);
    });

    it('does not match the subject of a linked teammate email from a workspace-blocked sender when searching outgoing requests', function (): void {
        $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'name' => 'Pat Owner']);

        $ownerAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
        ]));

        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $ownerAccount->getKey(),
            'privacy_tier' => EmailPrivacyTier::SUBJECT,
            'subject' => 'Blocked forecast secret',
            'is_internal' => false,
        ]);
        EmailParticipant::factory()->from()->create(['email_id' => $email->id, 'email_address' => 'spam@badactor.test']);
        EmailParticipant::factory()->to()->create(['email_id' => $email->id, 'email_address' => 'buyer@client.test']);
        Company::factory()->create(['workspace_id' => $this->workspace->id])->emails()->attach($email->id);
        WorkspaceEmailBlocklist::factory()->blocked()->email('spam@badactor.test')->create([
            'workspace_id' => $this->workspace->id,
            'created_by' => $owner->id,
        ]);

        $request = EmailAccessRequest::factory()->pending()->forTier(EmailPrivacyTier::FULL)->create([
            'owner_id' => $owner->id,
            'requester_id' => $this->user->id,
            'email_id' => $email->getKey(),
        ]);

        livewire(AccessRequestsTable::class)
            ->call('setTab', 'outgoing')
            ->assertTableColumnStateSet('email.subject', __('filament/pages/email-inbox.subject.hidden'), $request)
            ->searchTable('Blocked forecast secret')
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
