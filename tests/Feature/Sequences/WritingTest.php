<?php

declare(strict_types=1);

use App\Contracts\Entitlements;
use App\Enums\Plan;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Agents\SequenceWriter;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Enums\RefundCause;
use Relaticle\Chat\Jobs\GenerateSequenceWording;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Chat\Services\SequenceWordingAssistant;
use Relaticle\Sequences\Actions\CollectWording;
use Relaticle\Sequences\Actions\DeliverWording;
use Relaticle\Sequences\Actions\RequestWording;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Contracts\WordingAssistant;
use Relaticle\Sequences\Data\WordingRequest;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Wording\NoWordingAssistant;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(RequestWording::class, CollectWording::class, DeliverWording::class, GenerateSequenceWording::class, SequenceWordingAssistant::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 09:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    $this->email = (string) Str::ulid();
    $this->task = (string) Str::ulid();
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Quote follow-up', 'steps' => [
        ['id' => $this->email, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Your quote', 'body' => '<p>Hello there</p>'],
        ['id' => $this->task, 'kind' => 'task', 'title' => 'Check in', 'notes' => 'Ring them about the quote', 'gap' => 2],
    ]], 0);
    $this->editor = fn (): Testable => livewire(SequenceEditor::class, ['sequenceId' => $this->sequence->id]);
    $this->ask = fn (string $text = 'Hello there', string $field = 'body', string $selection = ''): array => ($this->editor)()
        ->call('requestWording', $this->email, $field, 'Make it warmer', $text, $selection)->assertHasNoErrors()->json()->effects['returns'][0];
    $this->collect = fn (string $id, string $text = 'Hello there', string $field = 'body', ?string $step = null): array => ($this->editor)()
        ->call('wording', $id, $step ?? $this->email, $field, $text)->json()->effects['returns'][0];
    $this->metered = function (int $credits): void {
        withHostedBilling();
        $this->workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(14)])->save();
        resolve(CreditService::class)->resetPeriod($this->workspace);
        AiCreditBalance::query()->where('workspace_id', $this->workspace->id)->update(['credits_remaining' => $credits, 'purchased_credits' => 0]);
    };
    $this->balance = fn (): int => (int) AiCreditBalance::query()->where('workspace_id', $this->workspace->id)->value('credits_remaining');
    $this->ledger = fn (): array => AiCreditTransaction::query()->where('workspace_id', $this->workspace->id)
        ->where('type', '!=', AiCreditType::Adjustment)->oldest('id')->get()
        ->map(static fn (AiCreditTransaction $row): string => $row->type->value)->all();
});

it('delivers the wording to the draft it was asked for and charges it once', function (): void {
    ($this->metered)(10);
    SequenceWriter::fake([['text' => " Hi {{recipient.first_name}},\n\nYour quote is ready. "]]);

    $asked = ($this->ask)();

    expect($asked['state'])->toBe('pending')
        ->and(($this->collect)($asked['id']))->toBe(['state' => 'ready', 'text' => "Hi {{recipient.first_name}},\n\nYour quote is ready."])
        ->and(($this->ledger)())->toBe(['reservation', 'writing'])
        ->and(($this->balance)())->toBe(10 - (int) AiCreditTransaction::query()->where('type', AiCreditType::Writing)->sole()->credits_charged);
    $draft = collect($this->sequence->refresh()->draft->steps)->firstWhere('id', $this->email);
    expect($draft->body)->toBe('<p>Hello there</p>')->and($this->sequence->revision)->toBe(1);
});

it('shows the model the instruction, that one field and variable names, and nothing about a record', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Northwind Traders']);
    People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'company_id' => $company->id]);
    SequenceWriter::fake([['text' => 'A warmer line'], ['text' => 'Softer']]);

    ($this->ask)('Hello there, the offer stands.', selection: 'the offer stands');
    ($this->editor)()->call('requestWording', $this->task, 'notes', 'Softer', 'Ring them about the quote', '')->assertHasNoErrors();

    SequenceWriter::assertPrompted(function ($prompt): bool {
        $text = (string) $prompt->prompt;

        return str_contains($text, "<instruction>\nMake it warmer\n</instruction>") && str_contains($text, '<field>email body</field>')
            && str_contains($text, "<text>\nthe offer stands\n</text>") && ! str_contains($text, 'Hello there')
            && str_contains($text, '{{recipient.first_name}}') && ! str_contains($text, 'Your quote') && ! str_contains($text, 'Ring them')
            && ! str_contains($text, 'Northwind') && ! str_contains($text, 'Lee Park') && ! str_contains($text, 'Olivia')
            && ! str_contains($text, $this->workspace->name) && ! str_contains($text, $this->workspace->id) && ! str_contains($text, 'Quote follow-up');
    });
    SequenceWriter::assertPrompted(fn ($prompt): bool => str_contains((string) $prompt->prompt, "<text>\nRing them about the quote\n</text>")
        && str_contains((string) $prompt->prompt, '<variables>none</variables>') && ! str_contains((string) $prompt->prompt, 'Hello there'));
});

it('calls nothing and charges nothing when no credits are left', function (): void {
    ($this->metered)(0);
    Queue::fake([GenerateSequenceWording::class]);
    SequenceWriter::fake([['text' => 'Never shown']]);

    expect(($this->editor)()->viewData('writing'))->toBe('no_credits')
        ->and(($this->ask)())->toBe(['state' => 'no_credits', 'id' => null])
        ->and(($this->ledger)())->toBe([])
        ->and(($this->balance)())->toBe(0);
    Queue::assertNothingPushed();
    SequenceWriter::assertNeverPrompted();
});

it('refunds a failed generation and leaves the draft as it was', function (): void {
    ($this->metered)(10);
    SequenceWriter::fake(fn (): never => throw new RuntimeException('provider exploded'));

    $asked = ($this->ask)();

    expect(($this->collect)($asked['id']))->toBe(['state' => 'failed', 'text' => null])
        ->and(($this->ledger)())->toBe(['reservation', 'refund'])
        ->and(($this->balance)())->toBe(10);
    expect(collect($this->sequence->refresh()->draft->steps)->firstWhere('id', $this->email)->body)->toBe('<p>Hello there</p>');
});

it('refunds a generation that returned no text', function (): void {
    ($this->metered)(10);
    SequenceWriter::fake([['text' => '  ']]);

    expect(($this->collect)(($this->ask)()['id'])['state'])->toBe('failed')
        ->and(($this->ledger)())->toBe(['reservation', 'refund'])
        ->and(($this->balance)())->toBe(10);
});

it('makes one call and one charge when the job is delivered again', function (): void {
    ($this->metered)(10);
    Queue::fake([GenerateSequenceWording::class]);
    SequenceWriter::fake([['text' => 'First'], ['text' => 'Second']]);
    $asked = ($this->ask)();
    $job = Queue::pushed(GenerateSequenceWording::class)->sole();

    app()->call($job->handle(...));
    $charged = ($this->balance)();
    app()->call($job->handle(...));
    $job->failed(new RuntimeException('worker lost'));

    expect(($this->collect)($asked['id']))->toBe(['state' => 'ready', 'text' => 'First'])
        ->and(($this->ledger)())->toBe(['reservation', 'writing'])
        ->and(($this->balance)())->toBe($charged);
    SequenceWriter::assertPrompted(fn (): bool => true);
    expect(SequenceWriter::assertNeverPrompted(...))->toThrow(Exception::class);
});

it('gives the credit back when the job never ran', function (): void {
    ($this->metered)(10);
    Queue::fake([GenerateSequenceWording::class]);
    ($this->ask)();
    expect(($this->balance)())->toBe(9);

    $this->travel(31)->minutes();
    $this->artisan('chat:release-orphaned-reservations')->assertSuccessful();

    expect(($this->ledger)())->toBe(['reservation', 'refund'])->and(($this->balance)())->toBe(10);
});

it('drops a result that arrives after the field, the step or the saved draft changed', function (string $change): void {
    ($this->metered)(10);
    Queue::fake([GenerateSequenceWording::class]);
    SequenceWriter::fake([['text' => 'Late wording']]);
    $asked = ($this->ask)();
    $job = Queue::pushed(GenerateSequenceWording::class)->sole();

    $late = match ($change) {
        'edited' => ($this->collect)($asked['id'], 'Hello there, friend'),
        'other field' => ($this->collect)($asked['id'], 'Hello there', 'subject'),
        'other step' => ($this->collect)($asked['id'], 'Hello there', 'body', $this->task),
        'saved' => (function () use ($asked): array {
            ($this->editor)()->set("steps.$this->task.title", 'Check in again')->call('saveDraft')->assertHasNoErrors();

            return ($this->collect)($asked['id']);
        })(),
    };
    app()->call($job->handle(...));

    expect($late)->toBe(['state' => 'stale', 'text' => null])
        ->and(Cache::has(WordingRequest::keyFor($asked['id'])))->toBeFalse()
        ->and(($this->collect)($asked['id'])['text'])->toBeNull()
        ->and(($this->ledger)())->toBe(['reservation', 'refund'])
        ->and(($this->balance)())->toBe(10);
    SequenceWriter::assertNeverPrompted();
    expect(collect($this->sequence->refresh()->draft->steps)->firstWhere('id', $this->email)->body)->toBe('<p>Hello there</p>');
})->with(['edited', 'other field', 'other step', 'saved']);

it('refunds a request nobody waits for any more and calls no model', function (string $how): void {
    ($this->metered)(10);
    Queue::fake([GenerateSequenceWording::class]);
    SequenceWriter::fake([['text' => 'Never shown']]);
    $asked = ($this->ask)();
    $job = Queue::pushed(GenerateSequenceWording::class)->sole();

    $how === 'cancelled'
        ? ($this->editor)()->call('cancelWording', $asked['id'])->assertHasNoErrors()
        : Cache::forget(WordingRequest::keyFor($asked['id']));
    app()->call($job->handle(...));

    expect(($this->ledger)())->toBe(['reservation', 'refund'])
        ->and(($this->balance)())->toBe(10)
        ->and(AiCreditTransaction::query()->where('type', AiCreditType::Refund)->sole()->metadata['cause'])->toBe(RefundCause::NotStarted->value)
        ->and(($this->collect)($asked['id']))->toBe(['state' => 'failed', 'text' => null]);
    SequenceWriter::assertNeverPrompted();
})->with(['cancelled', 'lost']);

it('keeps the charge when the request is cancelled after the text was written', function (): void {
    ($this->metered)(10);
    SequenceWriter::fake([['text' => 'Written before the cancel']]);
    $asked = ($this->ask)();

    ($this->editor)()->call('cancelWording', $asked['id'])->assertHasNoErrors();

    expect(($this->ledger)())->toBe(['reservation', 'writing'])
        ->and(($this->collect)($asked['id']))->toBe(['state' => 'failed', 'text' => null]);
});

it('lets only the person who asked forget a request', function (): void {
    Queue::fake([GenerateSequenceWording::class]);
    $asked = ($this->ask)();
    $admin = User::factory()->create(['name' => 'Adam Admin', 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    auth()->forgetGuards();
    $this->actingAs($admin);
    ($this->editor)()->call('cancelWording', $asked['id'])->assertForbidden();

    expect(Cache::get(WordingRequest::keyFor($asked['id']))['state'])->toBe('pending');
});

it('refunds the request of a member who left before the job ran', function (): void {
    ($this->metered)(10);
    Queue::fake([GenerateSequenceWording::class]);
    SequenceWriter::fake([['text' => 'Never shown']]);
    $admin = User::factory()->create(['name' => 'Adam Admin', 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);
    auth()->forgetGuards();
    $this->actingAs($admin);
    $asked = ($this->ask)();

    $this->workspace->users()->detach($admin);
    app()->call(Queue::pushed(GenerateSequenceWording::class)->sole()->handle(...));

    expect($asked['state'])->toBe('pending')
        ->and(($this->ledger)())->toBe(['reservation', 'refund'])
        ->and(($this->balance)())->toBe(10)
        ->and(Cache::get(WordingRequest::keyFor($asked['id']))['state'])->toBe('failed');
    SequenceWriter::assertNeverPrompted();
});

it('refunds the credit when the job cannot be queued', function (): void {
    ($this->metered)(10);
    SequenceWriter::fake([['text' => 'Never shown']]);
    Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('queue is down'));

    expect(($this->ask)())->toBe(['state' => 'unavailable', 'id' => null])
        ->and(($this->ledger)())->toBe(['reservation', 'refund'])
        ->and(($this->balance)())->toBe(10);
    SequenceWriter::assertNeverPrompted();
});

it('asks for a shorter part of a long text, charges nothing, and rewrites the part', function (): void {
    ($this->metered)(10);
    SequenceWriter::fake([['text' => 'Warmer part']]);
    $long = str_repeat('ü', WordingRequest::TEXT_MAX_LENGTH + 1);

    expect(($this->ask)($long))->toBe(['state' => 'too_long', 'id' => null])
        ->and(($this->ledger)())->toBe([])
        ->and(($this->balance)())->toBe(10);
    SequenceWriter::assertNeverPrompted();

    $asked = ($this->ask)($long, selection: str_repeat('ü', WordingRequest::TEXT_MAX_LENGTH));
    expect(($this->collect)($asked['id'], $long))->toBe(['state' => 'ready', 'text' => 'Warmer part']);
});

it('limits how often one member asks in a minute', function (): void {
    config(['chat.rate_limit_per_minute' => 2]);
    $limit = resolve(Entitlements::class)->chatRateLimit($this->workspace);
    Queue::fake([GenerateSequenceWording::class]);
    $admin = User::factory()->create(['name' => 'Adam Admin', 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    $states = array_map(fn (): string => ($this->ask)()['state'], range(1, $limit));
    $over = ($this->ask)();
    $queued = Queue::pushed(GenerateSequenceWording::class)->count();
    auth()->forgetGuards();
    $this->actingAs($admin);
    $other = ($this->ask)()['state'];
    auth()->forgetGuards();
    $this->actingAs($this->owner);
    $this->travel(61)->seconds();

    expect(array_unique($states))->toBe(['pending'])
        ->and($over)->toBe(['state' => 'rate_limited', 'id' => null])
        ->and([$limit, $queued])->toBe([2, 2])
        ->and($other)->toBe('pending')
        ->and(($this->ask)()['state'])->toBe('pending');
    Queue::assertPushed(GenerateSequenceWording::class, $limit + 2);
});

it('hands a result only to the person who asked, in their workspace', function (): void {
    SequenceWriter::fake([['text' => 'For Olivia']]);
    $asked = ($this->ask)();
    $admin = User::factory()->create(['name' => 'Adam Admin', 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);
    $outsider = User::factory()->withWorkspace()->create();
    $collect = fn (User $user): array => resolve(CollectWording::class)->execute($user, $this->sequence->refresh(), $asked['id'], $this->email, 'body', 'Hello there');

    expect(fn () => $collect($admin))->toThrow(HttpException::class)
        ->and(fn () => $collect($outsider))->toThrow(HttpException::class)
        ->and($collect($this->owner))->toBe(['state' => 'ready', 'text' => 'For Olivia']);
});

it('refuses a field the step does not have and a request without an instruction', function (): void {
    SequenceWriter::fake([['text' => 'Never shown']]);

    ($this->editor)()->call('requestWording', $this->task, 'body', 'Warmer', '', '')->assertHasErrors('field');
    ($this->editor)()->call('requestWording', $this->email, 'title', 'Warmer', '', '')->assertHasErrors('field');
    ($this->editor)()->call('requestWording', $this->email, 'body', ' ', 'Hello there', '')->assertHasErrors('instruction');
    SequenceWriter::assertNeverPrompted();
});

it('shows no writing control without an assistant and none on a live run', function (): void {
    ($this->editor)()->assertSeeHtml("data-open-writing=\"$this->email:body\"")->assertSeeHtml("data-open-writing=\"$this->email:subject\"")
        ->assertSeeHtml("data-open-writing=\"$this->task:notes\"");
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->assertDontSeeHtml('data-open-writing')->assertDontSeeHtml('data-writing-popover="');

    app()->bind(WordingAssistant::class, NoWordingAssistant::class);

    ($this->editor)()->assertDontSeeHtml('data-open-writing')->assertDontSeeHtml('data-writing-popover="');
    expect(($this->ask)())->toBe(['state' => 'unavailable', 'id' => null]);
});
