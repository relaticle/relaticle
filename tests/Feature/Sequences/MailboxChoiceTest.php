<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\People;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Actions\RequestMailboxConsent;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\EnrollmentBatch;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Queries\MailboxChoiceQuery;
use Relaticle\Sequences\Queries\SendingForecastQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(EnrollRecords::class, MailboxChoiceQuery::class, SendingForecastQuery::class);

beforeEach(sequenceDeliverySafetyFixture());

beforeEach(function (): void {
    $this->people = fn (int $count): array => collect(range(1, $count))->mapWithKeys(fn (int $number): array => [
        People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ["person$number@northwind.test"]]])->id => 'people',
    ])->all();
    $this->screen = fn (array $sources): Testable => livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: $sources);
    $this->starts = fn (): array => Enrollment::query()->oldest('id')->get()->map(static fn (Enrollment $row): array => [$row->owner_id, $row->connected_account_id])->unique()->values()->all();
    $this->sales = ($this->mailbox)($this->owner, ['email_address' => 'sales@acme.test', 'is_default' => false]);
    $this->tom = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $this->toms = ($this->mailbox)($this->tom);
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    ($this->consent)($this->sales);
    $this->allowToms = function (): void {
        ($this->as)($this->tom);
        ($this->consent)($this->toms);
        ($this->as)($this->owner);
    };
});

it('offers the own mailboxes and the ones teammates allowed, and asks the others without showing their address', function (): void {
    $screen = ($this->screen)(($this->people)(1))->assertSee(['olivia-owner@acme.test', 'sales@acme.test', __('sequences::mail.mailbox.ask', ['name' => 'Tom Teammate'])])
        ->assertDontSee('tom-teammate@acme.test');

    $screen->call('askForMailbox', $this->toms->id)->assertSee(__('sequences::mail.mailbox.asked', ['name' => 'Tom Teammate']));
    ($this->allowToms)();

    ($this->screen)(($this->people)(1))->assertSee([__('sequences::mail.mailbox.teammates'), 'tom-teammate@acme.test'])
        ->assertDontSee(__('sequences::mail.mailbox.ask_heading'));
});

it('starts everyone from the chosen mailbox, also one of a teammate who then owns the runs', function (): void {
    ($this->allowToms)();
    ($this->screen)(($this->people)(3))->call('sendFrom', $this->toms->id)
        ->assertSee(__('sequences::mail.mailbox.theirs', ['name' => 'Tom Teammate']))->assertSee('3 ready')
        ->call('start')->assertHasNoErrors();
    expect(($this->starts)())->toBe([[$this->tom->id, $this->toms->id]]);

    Enrollment::query()->delete();
    ($this->screen)(($this->people)(2))->call('sendFrom', $this->sales->id)->call('start')->assertHasNoErrors();
    expect(($this->starts)())->toBe([[$this->owner->id, $this->sales->id]]);
});

it('sends from the mailbox it showed when another one became the default before the start', function (): void {
    $screen = ($this->screen)(($this->people)(1))->assertSet('mailboxId', $this->account->id);
    ConnectedAccount::withoutEvents(function (): void {
        $this->account->update(['is_default' => false]);
        $this->sales->update(['is_default' => true]);
    });

    $screen->call('start')->assertHasNoErrors();
    ($this->due)();

    expect(($this->starts)())->toBe([[$this->owner->id, $this->account->id]])
        ->and(DB::table('emails')->sole()->connected_account_id)->toBe($this->account->id);
});

it('writes to a record with another owner from the mailbox of that person, until a mailbox is chosen for everyone', function (): void {
    ($this->allowToms)();
    [$first, $second] = array_keys($people = ($this->people)(2));
    $screen = ($this->screen)($people)->call('sendFrom', $this->sales->id)->call('select', $second)->set("rows.$second.ownerId", $this->tom->id);
    $mailboxes = fn (): array => collect($screen->viewData('previews'))->map(static fn (object $row): array => [$row->owner->id, $row->mailboxId])->all();

    expect($mailboxes())->toBe([$first => [$this->owner->id, $this->sales->id], $second => [$this->tom->id, $this->toms->id]]);
    $screen->assertSeeHtml('data-row-mailbox')->set("rows.$second.ownerId", $this->owner->id);
    expect($mailboxes()[$second])->toBe([$this->owner->id, $this->sales->id]);

    $screen->set("rows.$second.ownerId", $this->tom->id)->call('sendFrom', $this->account->id);
    expect($mailboxes())->toBe([$first => [$this->owner->id, $this->account->id], $second => [$this->owner->id, $this->account->id]]);
});

it('keeps the mailbox of a record that started when another one is chosen for the rest', function (): void {
    [$ready] = array_keys($people = ($this->people)(1));
    $twice = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['one@northwind.test', 'two@northwind.test']]]);
    $screen = ($this->screen)([...$people, $twice->id => 'people'])->call('start')->assertSet("results.$ready.disposition", 'started');

    $screen->call('sendFrom', $this->sales->id)->call('select', $twice->id)->set("rows.$twice->id.address", 'two@northwind.test')->call('start')->assertHasNoErrors();

    expect(Enrollment::query()->orderBy('id')->pluck('connected_account_id', 'target_id')->all())->toBe([$ready => $this->account->id, $twice->id => $this->sales->id]);
});

it('enrolls more people than fit in the preview from the chosen mailbox, and every email leaves from it', function (string $choice): void {
    ($this->allowToms)();
    [$mailbox, $owner] = $choice === 'own' ? [$this->sales, $this->owner] : [$this->toms, $this->tom];
    $twice = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['one@northwind.test', 'two@northwind.test']]]);
    $screen = ($this->screen)([...($this->people)(30), $twice->id => 'people'])->call('sendFrom', $mailbox->id)->call('start')->assertHasNoErrors()->assertSee(['30 started', $mailbox->email_address]);

    expect(($this->starts)())->toBe([[$owner->id, $mailbox->id]])
        ->and(Enrollment::query()->count())->toBe(30);
    ($this->due)();
    expect(DB::table('emails')->where('creation_source', 'sequence')->pluck('connected_account_id')->unique()->all())->toBe([$mailbox->id]);

    $screen->call('review')->set("rows.$twice->id.address", 'two@northwind.test')->call('start')->assertHasNoErrors();
    expect(($this->starts)())->toBe([[$owner->id, $mailbox->id]])
        ->and(Enrollment::query()->count())->toBe(31);
    livewire(EnrollRecords::class)->dispatch('open-batch', id: EnrollmentBatch::query()->sole()->id)->assertSee($mailbox->email_address);
})->with(['own', 'teammate']);

it('starts no batch from a mailbox that may no longer be used or cannot send', function (string $reason): void {
    ($this->allowToms)();
    $screen = ($this->screen)(($this->people)(26))->call('sendFrom', $this->toms->id);
    match ($reason) {
        'consent_revoked' => MailboxConsent::query()->where('user_id', $this->tom->id)->update(['revoked_at' => now()]),
        'mailbox' => $this->toms->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]),
    };

    $screen->call('$refresh')->assertSee(__("sequences::authority.$reason"))->call('start')->assertHasErrors('batch');

    expect(EnrollmentBatch::query()->count())->toBe(0)
        ->and(Enrollment::query()->count())->toBe(0);
})->with(['consent_revoked', 'mailbox']);

it('takes no mailbox a teammate did not allow, whatever the browser sends', function (): void {
    ($this->screen)(($this->people)(1))->call('sendFrom', $this->toms->id)
        ->assertSet('mailboxId', $this->account->id)->assertDontSee('tom-teammate@acme.test')->assertNotified(__('sequences::authority.consent'));
});

it('offers no mailbox of a teammate for a sequence somebody may not enroll in', function (SequenceAccess $access): void {
    ($this->allowToms)();
    $people = ($this->people)(1);
    $open = fn (): Testable => livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: $people, versionId: $this->sequence->refresh()->published_version_id);
    ($this->as)($mia = ($this->member)(WorkspaceRole::Member, 'Mia Member'));
    $this->sequence->update(['access' => SequenceAccess::Enroll]);
    $screen = $open()->assertSee('tom-teammate@acme.test');

    $this->sequence->update(['access' => $access]);

    $open()->assertForbidden()->assertDontSee('tom-teammate@acme.test');
    $screen->call('sendFrom', $this->toms->id)->assertForbidden();
    expect(fn () => resolve(RequestMailboxConsent::class)->execute($mia, $this->sequence->refresh(), $this->toms))->toThrow(HttpException::class)
        ->and(fn () => resolve(MailboxChoiceQuery::class)->for($mia, $this->sequence->publishedVersion))->toThrow(HttpException::class)
        ->and(Enrollment::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([SequenceAccess::View, SequenceAccess::None]);

it('asks only a teammate who may open the sequence, because nobody else can answer', function (): void {
    $ask = __('sequences::mail.mailbox.ask', ['name' => 'Tom Teammate']);
    $this->sequence->update(['access' => SequenceAccess::None]);

    ($this->screen)(($this->people)(1))->assertDontSee($ask)->call('askForMailbox', $this->toms->id)->assertForbidden();
    ($this->editor)()->assertDontSee($ask);
    $this->sequence->members()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->tom->id, 'access' => SequenceAccess::View]);

    ($this->screen)(($this->people)(1))->assertSee($ask)->call('askForMailbox', $this->toms->id)->assertHasNoErrors();
    ($this->editor)()->assertSee(__('sequences::mail.mailbox.asked', ['name' => 'Tom Teammate']));
});

it('gives the date of the last first email for the chosen mailbox, and says whose limit leaves no room', function (): void {
    ($this->allowToms)();
    $this->sales->update(['daily_send_limit' => 4]);
    $this->toms->update(['hourly_send_limit' => 1]);

    ($this->screen)(($this->people)(26))->assertSee('All first emails are sent by Mon, Jan 4, 2027.')
        ->call('sendFrom', $this->sales->id)->assertSee('All first emails are sent by Thu, Jan 14, 2027.')
        ->call('sendFrom', $this->toms->id)->assertSee(__('sequences::mail.mailbox.no_room', ['name' => 'Tom Teammate']));
});
