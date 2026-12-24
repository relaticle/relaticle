<?php

declare(strict_types=1);

use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\SequencesQuery;
use Relaticle\Sequences\Queries\StageOptionsQuery;

pest()->group('webkit');

mutates(SequenceEditor::class, Recipients::class);

beforeEach(function (): void {
    $this->withVite();
    $this->travelTo('2027-01-04 09:00:00');
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $this->workspace = $this->user->currentWorkspace;
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $this->path = "/app/{$this->workspace->slug}";
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, null, [
        'name' => 'Renewal follow-up', 'steps' => [
            ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Send the offer'],
            ['id' => (string) Str::ulid(), 'kind' => 'call', 'title' => 'Call about the offer', 'gap' => 2],
        ],
    ], 0);
});

it('chooses the exits by keyboard and keeps them after a reload', function (): void {
    $won = array_flip(resolve(StageOptionsQuery::class)->names($this->workspace))['Closed Won'];
    $icon = "document.querySelector(\"[data-exit-stage][value='$won']\").nextElementSibling.querySelector('svg').getBoundingClientRect().width";

    $page = visitAs($this->user, "$this->path/sequences/{$this->sequence->id}", 1440, 900)
        ->click('[data-tab=settings]')->assertSeeIn('[data-exits]', 'Always on')->assertSeeIn('[data-exits]', 'Off')
        ->assertScript($icon, 0)
        ->keys('[data-exit-meeting]', 'Space')->assertSeeIn('[data-exits]', 'On')->assertChecked('[data-exit-meeting]')
        ->keys("[data-exit-stage][value='$won']", 'Space')->assertScript($icon, 12)
        ->assertScript('document.documentElement.scrollWidth', 1440)
        ->click('[data-save-draft]')->assertSee('Draft saved');

    $page->refresh()->click('[data-tab=settings]')->assertChecked('[data-exit-meeting]')->assertChecked("[data-exit-stage][value='$won']")
        ->assertScript($icon, 12)->assertNoJavaScriptErrors();
    expect($this->sequence->refresh()->draft)->exitOnMeeting->toBeTrue()->exitStages->toBe([$won]);
});

it('links a sent email, continues after one uncertain reply, confirms the next and stays on the same recipient on a phone', function (): void {
    resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 2, true);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'custom_attributes' => ['emails' => ['lee@northwind.test']]]);
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $person->id]);
    $preview = resolve(SequencesQuery::class)->read($this->user, SequenceOperation::PREVIEW, ['records' => [[
        'sequence_id' => $this->sequence->id, 'source_type' => 'opportunity', 'source_id' => $opportunity->id, 'recipient_id' => $person->id, 'address' => 'lee@northwind.test',
    ]]])['data'][0];
    resolve(HandleSequence::class)->execute($this->user, SequenceOperation::ENROLL, ['records' => [$preview['record'] + ['request_id' => 'enroll-1']]]);
    $enrollment = Enrollment::sole();
    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'email_address' => 'olivia@acme.test',
    ]));
    $store = fn (EmailDirection $direction, string $subject, ?string $automatic = null): Email => resolve(StoreEmailAction::class)->execute($account, new FetchedEmailData(
        providerMessageId: (string) Str::ulid(), rfcMessageId: '<'.Str::ulid().'@mail.test>', threadId: 'thread-renewal', inReplyTo: null, subject: $subject,
        snippet: 'About the renewal.', sentAt: now(), direction: $direction, folder: $direction === EmailDirection::OUTBOUND ? EmailFolder::Sent : EmailFolder::Inbox,
        hasAttachments: false, isRead: false, bodyText: 'About the renewal.', bodyHtml: null,
        participants: [
            ['email_address' => $direction === EmailDirection::OUTBOUND ? 'olivia@acme.test' : 'lee@northwind.test', 'name' => null, 'role' => 'from'],
            ['email_address' => $direction === EmailDirection::OUTBOUND ? 'lee@northwind.test' : 'olivia@acme.test', 'name' => null, 'role' => 'to'],
        ],
        attachments: [], automatic: $automatic,
    ));
    $sent = $store(EmailDirection::OUTBOUND, 'Your renewal offer for the coming year and the options we discussed on Thursday');

    $page = visitAs($this->user, "$this->path/sequences/{$this->sequence->id}?tab=recipients&enrollment=$enrollment->id", 390, 844)
        ->assertVisible('[data-linked-emails]')->assertMissing("[data-link-choice='$sent->id']")
        ->keys('[data-link-email]', 'Enter')->assertFocused("[data-link-choice='$sent->id']")->assertSeeIn('[data-linked-emails]', 'lee@northwind.test')
        ->keys(':focus', 'Escape')->assertFocused('[data-link-email]')->assertMissing("[data-link-choice='$sent->id']")->assertVisible('[data-timeline]')
        ->keys('[data-link-email]', 'Enter')->assertFocused("[data-link-choice='$sent->id']")->keys("[data-link-choice='$sent->id']", 'Enter')
        ->assertVisible("[data-linked='$sent->id']")->assertSeeIn('[data-timeline]', 'Email linked')->assertFocused('[data-timeline] h2')
        ->assertScript('document.documentElement.scrollWidth', 390);

    $this->travel(1)->hours();
    $store(EmailDirection::INBOUND, 'Automatic reply: back on Monday', FetchedEmailData::AUTOMATIC_REPLY);

    $page->refresh()->assertSeeIn('[data-match]', 'Automatic reply: back on Monday')->assertSeeIn('[data-run-state]', 'Needs a check')
        ->keys('[data-resume-run]', 'Enter')->assertFocused('[data-confirm-step]')->assertMissing('[data-attempt-date]')
        ->keys('[data-confirm-step]', 'Enter')->assertMissing('[data-match]')->assertSeeIn('[data-run-state]', 'Scheduled')
        ->assertVisible('[data-pause-run]')->assertQueryStringHas('enrollment', $enrollment->id);
    expect($enrollment->refresh()->run)->state->toBe('waiting')->suspended->toBeNull();

    $this->travel(1)->hours();
    $store(EmailDirection::INBOUND, 'Automatic reply: out of office', FetchedEmailData::AUTOMATIC_REPLY);

    $page->refresh()->assertSeeIn('[data-match]', 'Possible reply')->assertSeeIn('[data-match]', 'Automatic reply: out of office')
        ->assertSeeIn('[data-timeline]', 'Needs a check')->assertScript('document.documentElement.scrollWidth', 390)
        ->keys('[data-confirm-match]', 'Enter')->assertMissing('[data-match]')->assertSeeIn('[data-timeline]', 'Replied')
        ->assertFocused('[data-timeline] h2')->assertQueryStringHas('enrollment', $enrollment->id)->assertMissing('[data-link-email]')
        ->click('[data-back-recipients]')->assertFocused("[data-target='$opportunity->id']")->assertSeeIn("[data-target='$opportunity->id']", 'Replied')
        ->assertNoJavaScriptErrors();
    expect($enrollment->refresh()->run->state)->toBe('replied');
});

it('keeps every header action clear of the top bar on a scrolled phone page', function (string $tab): void {
    resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    $covered = <<<'JS'
        (() => {
            const bar = document.querySelector('.fi-topbar-ctn').getBoundingClientRect().bottom;
            return [...document.querySelectorAll('[x-ref=header] [data-tab], [x-ref=header] button:not(:disabled)')].filter((control) => control.offsetParent).filter((control) => {
                const box = control.getBoundingClientRect();
                const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
                return box.top < bar || !(control === hit || control.contains(hit));
            }).length;
        })()
        JS;

    visitAs($this->user, "$this->path/sequences/{$this->sequence->id}", 390, 480)
        ->click("[data-tab=$tab]")->assertScript('(() => { window.scrollTo(0, 400); return true; })()')->assertScript('window.scrollY > 90')
        ->assertScript('Math.round(document.querySelector("[x-ref=header]").getBoundingClientRect().top)', 48)
        ->assertScript($covered, 0)->click('[data-live-status]')->assertVisible('[data-enable]')->assertNoJavaScriptErrors();
})->with(['steps', 'settings']);
