<?php

declare(strict_types=1);

use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Actions\ActivatePlan;
use Relaticle\Sequences\Actions\ApproveMessage;
use Relaticle\Sequences\Actions\ConsentToMailbox;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Livewire\MessageEditor;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\PlanTermsQuery;
use Relaticle\Sequences\Queries\SequencesQuery;

pest()->group('webkit');

mutates(Recipients::class, MessageEditor::class, ApproveMessage::class);

beforeEach(function (): void {
    $this->withVite();
    $this->travelTo('2027-01-04 09:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'email_address' => 'olivia@acme.test',
        'sync_cursor' => 'cursor', 'last_synced_at' => now(), 'inbound_covered_at' => now(),
    ]));
    $this->waiting = function (string $body = '<p>Hello, the offer is attached.</p>', array $values = []): Enrollment {
        $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => [
            ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Send the offer', 'mode' => 'draft', 'subject' => 'Your renewal offer', 'body' => $body, 'notes' => 'Check the price first.'],
            ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call about the offer', 'gap' => 2, 'unit' => 'business'],
        ]], 0);
        resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
        $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
        $version = $this->sequence->refresh()->publishedVersion;
        resolve(ActivatePlan::class)->execute($this->owner, $version, resolve(PlanTermsQuery::class)->forVersion($version)->digest());
        resolve(ConsentToMailbox::class)->execute($this->owner, $this->sequence, $this->account);
        $this->person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'custom_attributes' => ['emails' => ['lee@northwind.test']]]);
        $this->opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $this->person->id, 'custom_attributes' => $values]);
        $preview = resolve(SequencesQuery::class)->read($this->owner, SequenceOperation::PREVIEW, ['records' => [[
            'sequence_id' => $this->sequence->id, 'source_type' => 'opportunity', 'source_id' => $this->opportunity->id, 'recipient_id' => $this->person->id, 'address' => 'lee@northwind.test',
        ]]])['data'][0];
        resolve(HandleSequence::class)->execute($this->owner, SequenceOperation::ENROLL, ['records' => [$preview['record'] + ['request_id' => 'enroll-1']]]);
        $this->artisan('sequences:run-due')->assertSuccessful();

        return Enrollment::sole();
    };
    $this->url = fn (Enrollment $row): string => "/app/{$this->workspace->slug}/sequences/{$this->sequence->id}?tab=recipients&enrollment=$row->id";
});

it('shows the exact message to its sender and queues it by keyboard with focus kept in the run', function (): void {
    $enrollment = ($this->waiting)();

    $page = visitAs($this->owner, ($this->url)($enrollment), 1440, 900)
        ->assertSeeIn('[data-run-state]', 'Needs approval')->assertSeeIn('[data-run-notes]', 'Check the price first.')
        ->assertSeeIn('[data-message-review]', 'olivia@acme.test')->assertSeeIn('[data-message-review]', 'lee@northwind.test')
        ->assertSeeIn('[data-message-review]', 'Your renewal offer')->assertSeeIn('[data-message-review]', 'Hello, the offer is attached.')
        ->assertSeeIn('[data-message-review]', 'Unsubscribe')
        ->assertSeeIn('[data-message-schedule]', 'Soon after you approve')
        ->keys('[data-outcome=skipped]', 'Enter')->assertVisible('[data-confirm-step]')->assertMissing('[data-approve-message]')->assertMissing('[data-edit-message]')
        ->keys('[data-confirm-step]', 'Escape')->assertVisible('[data-approve-message]')
        ->assertScript('document.activeElement === document.querySelector("[data-outcome=skipped]")', true);
    expect(Email::query()->where('status', EmailStatus::QUEUED)->count())->toBe(0);

    $page->keys('[data-approve-message]', 'Enter')
        ->assertSeeIn('[data-message-state]', 'Queued')->assertMissing('[data-approve-message]')
        ->assertScript('document.activeElement === document.querySelector("[data-timeline] h2")', true)
        ->assertScript('document.documentElement.scrollWidth', 1440)->assertNoJavaScriptErrors();
    expect(Email::query()->where('status', EmailStatus::QUEUED)->count())->toBe(1)
        ->and(DB::table('sequence_messages')->sole()->state)->toBe('queued');
});

it('refuses an approval after the message changed and shows the new message on a phone', function (): void {
    $enrollment = ($this->waiting)('<p>Your quote is {{opportunity.amount}}.</p>', ['amount' => 100]);

    $page = visitAs($this->owner, ($this->url)($enrollment), 390, 844)
        ->assertSeeIn('[data-message-review]', 'Your quote is')->assertSeeIn('[data-message-review]', '100');
    $this->opportunity->update(['custom_attributes' => ['amount' => 120]]);

    $page->click('[data-approve-message]')
        ->assertSee('This message changed after it was shown. Read it again before you approve it.')
        ->assertVisible('[data-held-step]')->assertMissing('[data-approve-message]')
        ->assertScript('document.documentElement.scrollWidth', 390)->assertNoJavaScriptErrors();
    expect(Email::query()->where('status', EmailStatus::QUEUED)->count())->toBe(0);

    $page->click('[data-accept-values]')->assertMissing('[data-held-step]');
    $this->artisan('sequences:run-due')->assertSuccessful();

    $page->refresh()->assertSeeIn('[data-message-review]', '120')->assertDontSeeIn('[data-message-review]', '100')
        ->click('[data-approve-message]')->assertSeeIn('[data-message-state]', 'Queued')
        ->assertScript('document.documentElement.scrollWidth', 390);
    expect(Email::query()->where('status', EmailStatus::QUEUED)->count())->toBe(1);
});

it('edits a waiting email by keyboard and approves the words the sender wrote', function (): void {
    $enrollment = ($this->waiting)();
    $body = '[data-message-editor] .ProseMirror';
    $focused = fn (string $selector): string => "document.activeElement === document.querySelector('$selector')";

    $page = visitAs($this->owner, ($this->url)($enrollment), 1440, 900)
        ->assertSeeIn('[data-outcome=skipped]', 'Skip step')->keys('[data-edit-message]', 'Enter')
        ->assertVisible($body)->assertScript($focused($body), true)
        ->assertSeeIn($body, 'Hello, the offer is attached.')->assertDontSeeIn($body, 'Unsubscribe')
        ->assertSeeIn('[data-message-ending]', 'Unsubscribe')->assertMissing('[data-approve-message]')->assertMissing('[data-outcome=skipped]')
        ->keys('[data-cancel-edit]', 'Enter')
        ->assertMissing('[data-message-editor]')->assertVisible('[data-outcome=skipped]')->assertScript($focused('[data-edit-message]'), true)
        ->keys('[data-edit-message]', 'Enter')->assertVisible($body)->assertScript($focused($body), true)
        ->typeSlowly($body, ' Call me {{any time}}.', 5)->keys($body, 'Escape')->assertVisible($body)
        ->keys('[data-save-edit]', 'Enter')->assertSeeIn('[data-edit-error]', 'The recipient would read')
        ->assertSeeIn($body, 'Call me {{any time}}.');

    foreach (range(1, 13) as $press) {
        $page->keys($body, 'Backspace');
    }
    $page->typeSlowly($body, 'any time.', 5)->type('[data-edit-subject]', 'Lee, your offer')->keys('[data-edit-subject]', 'Enter')
        ->assertMissing('[data-message-editor]')->assertSeeIn('[data-message-edited]', 'Edited')
        ->assertSeeIn('[data-message-subject]', 'Lee, your offer')->assertSeeIn('[data-message-body]', 'Hello, the offer is attached. Call me any time.')
        ->assertScript($focused('[data-timeline] h2'), true)
        ->keys('[data-approve-message]', 'Enter')->assertSeeIn('[data-message-state]', 'Queued')->assertNoJavaScriptErrors();

    $queued = Email::query()->where('status', EmailStatus::QUEUED)->sole();
    expect($queued->subject)->toBe('Lee, your offer')
        ->and($queued->body->body_html)->toStartWith('<p>Hello, the offer is attached. Call me any time.</p>')->toContain('data-sequence-unsubscribe');
});

it('edits, links and skips a waiting email on a phone', function (): void {
    $enrollment = ($this->waiting)('<p>Hello, see the offer.</p>');
    $body = '[data-message-editor] .ProseMirror';
    $fits = 'document.documentElement.scrollWidth <= 320';

    $page = visitAs($this->owner, ($this->url)($enrollment), 320, 568)
        ->click('[data-edit-message]')->assertVisible($body)->assertScript($fits, true)
        ->click('[data-message-editor] [data-format=link]')->type('[data-message-editor] [data-link-form] input', 'acme.test/offer')
        ->assertScript($fits, true)->click('[data-message-editor] [data-apply-link]')
        ->assertSeeIn($body, 'acme.test/offer')->click('[data-save-edit]')
        ->assertMissing('[data-message-editor]')->assertAttribute('[data-message-body] a[target=_blank]', 'href', 'https://acme.test/offer')->assertScript($fits, true)
        ->click('[data-outcome=skipped]')->click('[data-confirm-step]')
        ->assertMissing('[data-message-review]')->assertSeeIn('[data-run-activity]', 'Email edited')
        ->assertScript($fits, true)->assertNoJavaScriptErrors();

    expect(Email::query()->count())->toBe(0)
        ->and(DB::table('sequence_messages')->sole()->state)->toBe('cancelled')
        ->and(DB::table('sequence_runs')->sole()->step_id)->toBe($enrollment->refresh()->definition()->steps[1]->id);
});

it('shows a held change with its three values and refuses a confirmation by keyboard after the value changed again', function (): void {
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => [
        ['id' => (string) Str::ulid(), 'kind' => 'update', 'title' => 'Raise the quote', 'entity' => 'opportunity', 'changes' => ['custom_attributes' => ['amount' => 150]]],
        ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Check the answer', 'gap' => 2],
    ]], 0);
    resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
    $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    $version = $this->sequence->refresh()->publishedVersion;
    resolve(ActivatePlan::class)->execute($this->owner, $version, resolve(PlanTermsQuery::class)->forVersion($version)->digest());
    $person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $person->id, 'custom_attributes' => ['amount' => 100]]);
    $preview = resolve(SequencesQuery::class)->read($this->owner, SequenceOperation::PREVIEW, ['records' => [[
        'sequence_id' => $this->sequence->id, 'source_type' => 'opportunity', 'source_id' => $opportunity->id,
    ]]])['data'][0];
    resolve(HandleSequence::class)->execute($this->owner, SequenceOperation::ENROLL, ['records' => [$preview['record'] + ['request_id' => 'enroll-1']]]);
    $opportunity->update(['custom_attributes' => ['amount' => 120]]);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $amount = "[data-change-field='custom_attributes.amount']";
    $changed = fn (): int => DB::table('sequence_run_events')->where('reason', 'record_changed')->count();

    $page = visitAs($this->owner, ($this->url)(Enrollment::sole()), 390, 844)
        ->assertSeeIn("$amount [data-enrolled]", '100')->assertSeeIn("$amount [data-current]", '120')->assertSeeIn("$amount [data-proposed]", '150');
    $opportunity->update(['custom_attributes' => ['amount' => 130]]);

    $page->keys('[data-confirm-change]', 'Enter')
        ->assertVisible('.fi-no-notification')->assertSeeIn("$amount [data-current]", '130')
        ->assertScript('document.activeElement === document.querySelector("[data-timeline] h2")', true)
        ->assertScript('document.documentElement.scrollWidth', 390);
    expect($changed())->toBe(0);

    $page->keys('[data-confirm-change]', 'Enter')
        ->assertMissing('[data-record-change]')->assertSeeIn('[data-timeline]', 'Record changed')
        ->assertScript('document.activeElement === document.querySelector("[data-timeline] h2")', true)->assertNoJavaScriptErrors();
    expect($changed())->toBe(1);
});
