<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Actions\ActivatePlan;
use Relaticle\Sequences\Actions\ConsentToMailbox;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\PlanTermsQuery;
use Relaticle\Sequences\Queries\SequencesQuery;

pest()->group('webkit');

mutates(SequenceEditor::class);

beforeEach(function (): void {
    $this->withVite();
    $this->travelTo('2027-01-04 09:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $this->mailbox = fn (User $user): ConnectedAccount => ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $user->id, 'email_address' => Str::slug($user->name).'@acme.test',
        'sync_cursor' => 'cursor', 'inbound_covered_at' => now(),
    ]));
    $this->publish = function (array $steps): Sequence {
        $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => $steps], 0);
        resolve(PublishSequence::class)->execute($this->owner, $sequence, 1);

        return resolve(SetSequenceEnabled::class)->execute($this->owner, $sequence, 2, true);
    };
    $this->unattended = [
        ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Send the offer', 'mode' => 'automatic', 'subject' => 'Your renewal offer', 'body' => 'Hello, the offer is attached.'],
        ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Check the answer', 'gap' => 2],
    ];
    $this->url = fn (Sequence $sequence): string => "/app/{$this->workspace->slug}/sequences/$sequence->id?tab=settings";
    $this->member = function (WorkspaceRole $role, string $name): User {
        $member = User::factory()->create(['name' => $name, 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
        $this->workspace->users()->attach($member, ['role' => $role->value]);

        return $member;
    };
    $this->activate = function (Sequence $sequence, User $user, ConnectedAccount $mailbox): void {
        $version = $sequence->refresh()->publishedVersion;
        resolve(ActivatePlan::class)->execute($this->owner, $version, resolve(PlanTermsQuery::class)->forVersion($version)->digest());
        resolve(ConsentToMailbox::class)->execute($user, $sequence, $mailbox);
    };
    $this->enroll = function (Sequence $sequence): void {
        $person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'custom_attributes' => ['emails' => ['lee@northwind.test']]]);
        $opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $person->id]);
        $preview = resolve(SequencesQuery::class)->read($this->owner, SequenceOperation::PREVIEW, ['records' => [[
            'sequence_id' => $sequence->id, 'source_type' => 'opportunity', 'source_id' => $opportunity->id, 'recipient_id' => $person->id, 'address' => 'lee@northwind.test',
        ]]])['data'][0];
        $started = resolve(HandleSequence::class)->execute($this->owner, SequenceOperation::ENROLL, ['records' => [$preview['record'] + ['request_id' => 'enroll-1']]])['data'][0];
        expect($started['disposition'])->toBe('started');
    };
    $this->covered = <<<'JS'
        (() => {
            const bar = document.querySelector('[x-ref=header]').getBoundingClientRect().bottom;
            return [...document.querySelectorAll('[data-authority] button, [data-authority] a')].filter((control) => control.offsetParent).filter((control) => {
                control.focus({ focusVisible: true });
                const box = control.getBoundingClientRect();
                const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
                return document.activeElement !== control || box.top < bar || !(control === hit || control.contains(hit));
            }).length;
        })()
        JS;
});

it('says a sequence of reminders only creates tasks', function (): void {
    $sequence = ($this->publish)([['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call about the offer']]);

    visitAs($this->owner, ($this->url)($sequence), 1440, 900)
        ->assertSeeIn('[data-authority=tasks]', 'This sequence only creates tasks. Nothing runs without a person.')
        ->assertMissing('[data-activate]')->assertMissing('[data-terms]')
        ->assertScript('document.documentElement.scrollWidth', 1440)->assertNoJavaScriptErrors();
});

it('lets an owner review the terms, activate, allow their mailbox and revoke by keyboard', function (): void {
    $account = ($this->mailbox)($this->owner);
    $this->unattended[0]['body'] = 'Hello, the offer is attached. Thanks, {{sender.first_name}}';
    $sequence = ($this->publish)($this->unattended);

    $page = visitAs($this->owner, ($this->url)($sequence), 1440, 900)
        ->assertVisible('[data-authority=inactive]')->assertVisible('[data-terms] .sequence-variable')->assertDontSeeIn('[data-terms]', '{{')
        ->assertSeeIn('[data-terms]', 'Your renewal offer')->assertSeeIn('[data-terms]', 'Hello, the offer is attached.')
        ->assertSeeIn('[data-terms]', 'Sends without a person')->assertSeeIn('[data-terms]', 'olivia-owner@acme.test')
        ->assertSeeIn('[data-authority]', 'Not activated')
        ->assertVisible("[data-consent='$account->id']")
        ->keys('[data-activate]', 'Enter')
        ->assertVisible('[data-authority=active]')->assertSeeIn('[data-authority]', 'Activated by Olivia Owner on Jan 4, 2027 09:00')
        ->assertMissing('[data-activate]')->assertFocused('#authority-heading')
        ->keys("[data-consent='$account->id']", 'Enter')
        ->assertMissing("[data-consent='$account->id']")->assertSeeIn('[data-senders]', 'Allowed')->assertFocused("[data-sender='$account->id']")
        ->assertScript('document.documentElement.scrollWidth', 1440);
    expect(DB::table('sequence_plan_approvals')->whereNull('revoked_at')->count())->toBe(1)
        ->and(DB::table('sequence_mailbox_consents')->whereNull('revoked_at')->count())->toBe(1);

    $page->keys('[data-revoke-plan]', 'Enter')->assertFocused('[data-confirm-revoke-plan]')
        ->keys('[data-confirm-revoke-plan]', 'Escape')->assertFocused('[data-revoke-plan]')->assertVisible('[data-authority=active]')
        ->keys('[data-revoke-plan]', 'Enter')->keys('[data-confirm-revoke-plan]', 'Enter')
        ->assertVisible('[data-authority=revoked]')->assertSeeIn('[data-authority]', 'Revoked by Olivia Owner on Jan 4, 2027 09:00')
        ->assertVisible('[data-activate]')->assertFocused('#authority-heading')
        ->keys('[data-revoke-consent]', 'Enter')->assertFocused('[data-confirm-revoke-consent]')->keys('[data-confirm-revoke-consent]', 'Enter')
        ->assertVisible("[data-consent='$account->id']")->assertSeeIn('[data-senders]', 'Not allowed')->assertFocused('#authority-heading')
        ->assertNoJavaScriptErrors();
    expect(DB::table('sequence_plan_approvals')->whereNull('revoked_at')->count())->toBe(0)
        ->and(DB::table('sequence_mailbox_consents')->whereNull('revoked_at')->count())->toBe(0);
});

it('says beside the field why a schedule is not saved, until it is right', function (): void {
    $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'days' => [1], 'steps' => [
        ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call about the offer'],
    ]], 0);

    visitAs($this->owner, ($this->url)($sequence), 390, 844)
        ->assertMissing('#sequence-days-error')->assertDontSeeIn('[data-settings-nav]', 'Needs attention')
        ->click('label[title=Monday]')->assertSeeIn('#sequence-days-error', 'Select at least one day.')
        ->assertSeeIn('[data-settings-nav] button:first-child', 'Needs attention')
        ->click('label[title=Tuesday]')->assertMissing('#sequence-days-error')->assertDontSeeIn('[data-settings-nav]', 'Needs attention')
        ->type('[aria-labelledby=sequence-hours-label] input >> nth=1', '07:00')->assertSeeIn('#sequence-hours-error', 'Choose an end time after the start time.')
        ->type('[aria-labelledby=sequence-hours-label] input >> nth=1', '16:00')->assertMissing('#sequence-hours-error')->assertSeeIn('[data-save-state]', 'Draft saved')
        ->assertScript('document.documentElement.scrollWidth', 390)->assertNoJavaScriptErrors();
    expect($sequence->refresh()->draft)->days->toBe([2])->endsAt->toBe('16:00');
});

it('opens Settings on its first section when the tabs scroll under the click, with Sequences marked in the sidebar', function (): void {
    $page = visitAs($this->owner, Str::before(($this->url)(($this->publish)($this->unattended)), '?'), 1440, 500)
        ->assertPresent('.fi-sidebar-item.fi-active a[href$="/sequences"]')->assertPresent('[data-settings-nav]');
    $page->script(<<<'JS'
        (() => {
            const tab = document.querySelector('[data-tab=settings]');
            tab.click();
            tab.parentElement.dispatchEvent(new Event('scroll'));
        })()
    JS);

    $page->assertVisible('[data-settings-nav]')
        ->assertAriaAttribute('[data-settings-nav] button:first-child', 'current', 'true')->assertNoJavaScriptErrors();
});

it('takes a click on a control at the bottom edge of the window', function (): void {
    $account = ($this->mailbox)($this->owner);
    $sequence = ($this->publish)($this->unattended);

    $page = visitAs($this->owner, ($this->url)($sequence), 1440, 600)->assertVisible("[data-consent='$account->id']");
    $page->script("document.querySelector('[data-consent]').scrollIntoView({ block: 'end' })");
    $page->click("[data-consent='$account->id']")
        ->assertMissing('[data-consent]')->assertSeeIn('[data-senders]', 'Allowed')
        ->assertNoJavaScriptErrors();
});

it('marks the section on screen while the reader scrolls and keeps the one they chose', function (): void {
    ($this->mailbox)($this->owner);
    $sequence = ($this->publish)($this->unattended);
    $current = "document.querySelector('[data-settings-nav] [aria-current]').innerText.trim().split('\\n')[0]";
    $scroll = "[document.querySelector('.fi-layout'), document.scrollingElement].forEach((element) => element.scrollTo(0, %s))";

    foreach ([1440, 390] as $width) {
        $page = visitAs($this->owner, ($this->url)($sequence), $width, 844)->assertVisible('[data-authority=inactive]')->assertScript($current, 'Work without a person');
        $page->script(sprintf($scroll, 99999));
        $page->assertScript($current, 'Emails');
        $page->script(sprintf($scroll, 0));
        $page->assertScript($current, 'Work without a person')
            ->click('[data-settings-nav] button:nth-child(2)')->assertFocused('#schedule-heading')->wait(0.3)->assertScript($current, 'Schedule')
            ->assertNoJavaScriptErrors();
    }
});

it('shows a member who can activate and offers consent only for their own mailbox', function (): void {
    ($this->mailbox)($this->owner);
    $member = User::factory()->create(['name' => 'Tom Teammate', 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $own = ($this->mailbox)($member);
    $sequence = ($this->publish)($this->unattended);

    visitAs($member, ($this->url)($sequence), 1440, 900)
        ->assertVisible('[data-authority=inactive]')->assertMissing('[data-activate]')
        ->assertSeeIn('[data-authority]', 'Owners and admins: Olivia Owner')
        ->assertCount('[data-consent]', 1)->assertVisible("[data-consent='$own->id']")
        ->assertSeeIn('[data-senders]', 'Olivia Owner')->assertSeeIn('[data-senders]', 'tom-teammate@acme.test')
        ->assertDontSeeIn('[data-senders]', 'olivia-owner@acme.test')->assertSeeIn('[data-ask-mailbox]', 'Ask Olivia Owner')
        ->keys("[data-consent='$own->id']", 'Enter')->assertMissing('[data-consent]')
        ->assertNoJavaScriptErrors();
    expect(DB::table('sequence_mailbox_consents')->pluck('user_id')->all())->toBe([$member->id])
        ->and(DB::table('sequence_plan_approvals')->count())->toBe(0);
});

it('explains a missing mailbox and offers the next step', function (): void {
    $sequence = ($this->publish)($this->unattended);

    visitAs($this->owner, ($this->url)($sequence), 1440, 900)
        ->assertSeeIn('[data-authority]', 'No member has a connected mailbox that can send.')
        ->assertAttributeContains('[data-connect-mailbox]', 'href', '/workspace/email')
        ->assertNoJavaScriptErrors();
});

it('keeps every control in reach of the keyboard and clear of the header on a phone', function (): void {
    $account = ($this->mailbox)($this->owner);
    $sequence = ($this->publish)($this->unattended);
    $covered = $this->covered;

    visitAs($this->owner, ($this->url)($sequence), 390, 844)
        ->assertVisible('[data-activate]')->assertVisible("[data-consent='$account->id']")
        ->assertSeeIn('[data-settings-nav]', 'Needs attention')->assertAttribute('[data-settings-nav] button:first-child', 'aria-current', 'true')
        ->click('[data-settings-nav] button:first-child')->assertFocused('#authority-heading')
        ->assertCount('[data-settings-nav] [aria-current]', 1)->assertAttribute('[data-settings-nav] button:first-child', 'aria-current', 'true')
        ->assertScript('document.activeElement.getBoundingClientRect().top >= document.querySelector("[x-ref=header]").getBoundingClientRect().bottom')
        ->assertScript($covered, 0)->assertScript('document.documentElement.scrollWidth', 390)
        ->keys('[data-activate]', 'Enter')->assertVisible('[data-revoke-plan]')
        ->keys("[data-consent='$account->id']", 'Enter')->assertVisible('[data-revoke-consent]')
        ->assertScript($covered, 0)->assertScript('document.documentElement.scrollWidth', 390)
        ->assertNoJavaScriptErrors();
});

it('lists an earlier version that is still activated and revokes it by keyboard on a phone', function (): void {
    $account = ($this->mailbox)($this->owner);
    $sequence = ($this->publish)($this->unattended);
    ($this->activate)($sequence, $this->owner, $account);
    ($this->enroll)($sequence);
    $sequence = resolve(SaveSequence::class)->execute($this->owner, $sequence->refresh(), ['name' => $sequence->name, 'steps' => [$this->unattended[1]]], $sequence->revision);
    resolve(PublishSequence::class)->execute($this->owner, $sequence, $sequence->revision);

    visitAs($this->owner, ($this->url)($sequence), 390, 844)
        ->assertVisible('[data-authority=tasks]')->assertMissing('[data-terms]')->assertMissing('[data-activate]')
        ->assertSeeIn('[data-earlier-version="1"]', 'Version 1')->assertSeeIn('[data-earlier-version="1"]', '1 record in progress')
        ->assertSeeIn('[data-earlier-version="1"]', 'Activated by Olivia Owner on Jan 4, 2027 09:00')
        ->assertScript($this->covered, 0)->assertScript('document.documentElement.scrollWidth', 390)
        ->keys('[data-revoke-earlier]', 'Enter')->assertFocused('[data-confirm-revoke-earlier]')
        ->keys('[data-confirm-revoke-earlier]', 'Escape')->assertFocused('[data-revoke-earlier]')
        ->keys('[data-revoke-earlier]', 'Enter')->assertScript($this->covered, 0)->keys('[data-confirm-revoke-earlier]', 'Enter')
        ->assertMissing('[data-earlier]')->assertFocused('#authority-heading')->assertScript($this->covered, 0)->assertSeeIn('[data-authority=tasks]', 'This sequence only creates tasks. Nothing runs without a person.')
        ->assertNoJavaScriptErrors();
    expect(DB::table('sequence_plan_approvals')->whereNull('revoked_at')->count())->toBe(0)
        ->and(DB::table('sequence_plan_approvals')->value('revoked_by'))->toBe($this->owner->id);
});

it('marks a mailbox that was not in the reviewed terms and offers the review again', function (): void {
    $account = ($this->mailbox)($this->owner);
    $sequence = ($this->publish)($this->unattended);
    ($this->activate)($sequence, $this->owner, $account);
    $late = ($this->mailbox)(($this->member)(WorkspaceRole::Member, 'Tom Teammate'));

    visitAs($this->owner, ($this->url)($sequence), 1440, 900)
        ->assertVisible('[data-authority=active]')->assertSeeIn('[data-authority]', __('sequences::authority.review_again'))
        ->assertVisible("[data-sender='$late->id'] [data-unreviewed]")->assertMissing("[data-sender='$account->id'] [data-unreviewed]")
        ->assertSeeIn("[data-sender='$late->id']", 'tom-teammate@acme.test')
        ->keys('[data-activate]', 'Enter')
        ->assertMissing('[data-unreviewed]')->assertMissing('[data-activate]')->assertVisible('[data-authority=active]')
        ->assertScript('document.documentElement.scrollWidth', 1440)->assertNoJavaScriptErrors();
    expect(DB::table('sequence_plan_approvals')->whereNull('revoked_at')->count())->toBe(1)
        ->and(DB::table('sequence_plan_approvals')->count())->toBe(2);
});

it('lets a member who can only view sequences stop allowing their own mailbox from the list', function (): void {
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $own = ($this->mailbox)($member);
    $sequence = ($this->publish)($this->unattended);
    resolve(ConsentToMailbox::class)->execute($member, $sequence, $own);
    $this->workspace->users()->updateExistingPivot($member, ['role' => WorkspaceRole::Viewer->value]);

    visitAs($member, "/app/{$this->workspace->slug}/sequences", 390, 844)
        ->assertSeeIn('[data-own-consents]', 'Renewal follow-up')
        ->keys('[data-revoke-own-consent]', 'Enter')->click('.fi-modal-window:visible button[type=submit]')
        ->assertMissing('[data-own-consents]')
        ->assertScript('document.documentElement.scrollWidth', 390)->assertNoJavaScriptErrors();
    expect(DB::table('sequence_mailbox_consents')->value('revoked_by'))->toBe($member->id);
});

it('shows on a mailbox row whether reply detection works and lets its owner confirm a known gap by keyboard', function (): void {
    $account = ($this->mailbox)($this->owner);
    $account->update(['inbound_covered_at' => now()->subMinutes(2)]);
    $sequence = ($this->publish)($this->unattended);

    visitAs($this->owner, ($this->url)($sequence), 1440, 900)
        ->assertVisible('[data-detection=working]')->assertSeeIn('[data-detection]', 'Reply detection is working')
        ->assertSeeIn('[data-detection]', 'Incoming mail is stored up to Jan 4, 2027 08:58')
        ->assertMissing('[data-confirm-mailbox]')->assertNoJavaScriptErrors();

    $account->update(['inbound_gap_reason' => 'failed_items', 'inbound_gap_at' => now()->subMinutes(30), 'inbound_gap_items' => ['M1']]);

    visitAs($this->owner, ($this->url)($sequence), 1440, 900)
        ->assertVisible('[data-detection=gap]')->assertSeeIn('[data-detection]', 'Reply detection is not working')
        ->assertSeeIn('[data-detection]', 'Since Jan 4, 2027 08:30')->assertSeeIn('[data-detection]', 'could not be stored')
        ->keys("[data-confirm-mailbox='$account->id']", 'Enter')
        ->assertVisible('[data-detection=working]')->assertMissing('[data-confirm-mailbox]')->assertFocused("[data-sender='$account->id']")
        ->assertScript('document.documentElement.scrollWidth', 1440)->assertNoJavaScriptErrors();
    expect([$account->refresh()->inbound_gap_reason, $account->inbound_checked_by, $account->inbound_checked_items])->toBe([null, $this->owner->id, ['M1']]);
});

it('names the recovery for incoming sync that is off and for a gap only a teammate can confirm, on a phone', function (): void {
    $own = ($this->mailbox)($this->owner);
    $own->update(['sync_inbox' => false]);
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $theirs = ($this->mailbox)($member);
    $theirs->update(['inbound_gap_reason' => 'history_expired', 'inbound_gap_at' => now()]);
    $sequence = ($this->publish)($this->unattended);

    visitAs($this->owner, ($this->url)($sequence), 390, 844)
        ->assertSeeIn("[data-sender='$own->id']", 'Incoming sync is switched off')
        ->assertAttributeContains("[data-sender='$own->id'] [data-recover-mailbox=sync_on]", 'href', '/workspace/email')
        ->assertSeeIn("[data-sender='$theirs->id']", 'had to be imported again')
        ->assertSeeIn("[data-sender='$theirs->id']", 'Only Tom Teammate can confirm this mailbox')
        ->assertMissing('[data-confirm-mailbox]')
        ->assertScript($this->covered, 0)->assertScript('document.documentElement.scrollWidth', 390)->assertNoJavaScriptErrors();
});
