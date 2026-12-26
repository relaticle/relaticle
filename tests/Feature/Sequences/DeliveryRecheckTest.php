<?php

declare(strict_types=1);

use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\Email\DeleteEmailDraftTool as AgentDeleteDraftTool;
use App\Mcp\Tools\Email\SendEmailDraftTool as AgentSendDraftTool;
use App\Mcp\Tools\Email\UpdateEmailDraftTool as AgentUpdateDraftTool;
use App\Models\Opportunity;
use App\Models\User;
use Google\Service\Exception as GoogleServiceException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\Email\DeleteEmailDraftTool as AssistantDeleteDraftTool;
use Relaticle\Chat\Tools\Email\SendEmailDraftTool as AssistantSendDraftTool;
use Relaticle\Chat\Tools\Email\UpdateEmailDraftTool as AssistantUpdateDraftTool;
use Relaticle\EmailIntegration\Actions\SendEmailAction;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Livewire\OutboxTable;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\Sequences\Actions\ApproveMessage;
use Relaticle\Sequences\Actions\CancelRunMail;
use Relaticle\Sequences\Actions\DeliverStep;
use Relaticle\Sequences\Actions\HandOffMessage;
use Relaticle\Sequences\Actions\QueueMessage;
use Relaticle\Sequences\Actions\RecordDelivery;
use Relaticle\Sequences\Actions\SettleMessage;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Delivery\SequenceMail;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSuppression;

mutates(DeliverStep::class, QueueMessage::class, ApproveMessage::class, RecordDelivery::class, HandOffMessage::class, CancelRunMail::class, SettleMessage::class, SequenceMail::class);

beforeEach(sequenceDeliveryFixture());

beforeEach(function (): void {
    $this->unreachable = function (int $attempts): void {
        $service = resolve(MailServiceFactoryInterface::class)->make($this->account);
        $this->mock(MailServiceFactoryInterface::class)->shouldReceive('make')->andReturnUsing(function () use ($service, &$attempts): MailServiceInterface {
            throw_if($attempts-- > 0, RuntimeException::class, 'internal_failure: token refresh failed');

            return $service;
        });
    };
});

it('takes a second approval of the same message after a pause', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();
    ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors();
    ($this->controls)($enrollment)->set('date', '2027-01-04T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    $this->travelTo('2027-01-04 10:00:00');
    ($this->covered)();
    ($this->due)();
    expect(($this->message)($enrollment)['state'])->toBe('review');

    ($this->approve)($enrollment)->assertHasNoErrors();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(($this->events)($enrollment, 'message_approved'))->toBe(2);
});

it('moves a refused message that was queued again and taken back to the new sender', function (): void {
    [$enrollment, $old] = ($this->refused)();
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors();
    $second = ($this->moveSender)();
    ($this->controls)($enrollment)->set('date', '2027-01-04T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    $this->travelTo('2027-01-04 10:00:00');
    $second->update(['last_synced_at' => now(), 'inbound_covered_at' => now()]);
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and($old->refresh()->status)->toBe(EmailStatus::CANCELLED);
    ($this->work)(($this->claim)(Email::query()->where('connected_account_id', $second->id)->sole()));

    expect($this->requests)->toHaveCount(2)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('sends a message the provider was too busy for once the owner resumes after an automatic reply', function (int $outages): void {
    Bus::fake([SendEmailJob::class]);
    ($this->provider)(fn (array $data): array => count($this->requests) === 1
        ? throw new RequestException(new ClientResponse(new PsrResponse(429)))
        : ['provider_message_id' => 'provider-2', 'thread_id' => 'thread-offer', 'rfc_message_id' => $data['rfc_message_id']]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $reply = ($this->earlier)();
    ($this->covered)();
    $mail = ($this->claim)();
    ($this->work)($mail);
    if ($outages > 0) {
        ($this->unreachable)($outages);
        ($this->work)($mail);
    }
    $reply(FetchedEmailData::AUTOMATIC_REPLY);
    ($this->work)($mail);
    expect($this->requests)->toHaveCount(1)
        ->and(($this->stored)($enrollment)->state)->toBe('cancelled');

    $this->travel(5)->minutes();
    ($this->covered)();
    ($this->recipients)($enrollment)->call('declineMatch', $enrollment->id, (string) $enrollment->refresh()->pendingSignal())->assertHasNoErrors();
    ($this->due)();
    ($this->work)(($this->claim)($mail));

    expect($this->requests)->toHaveCount(2)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1);
})->with(['refused once' => 0, 'refused, then no access to the mailbox' => 1]);

it('sends once when the access to the mailbox could not be refreshed for the first attempt', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $mail = ($this->claim)();
    ($this->unreachable)(1);

    expect(($this->work)($mail)?->getMessage())->toBe('internal_failure: token refresh failed')
        ->and(($this->work)($mail))->toBeNull()
        ->and($this->requests)->toHaveCount(1)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1);
});

it('keeps an unknown outcome unknown when the access to the mailbox cannot be refreshed afterwards', function (bool $final): void {
    [$enrollment, $mail] = ($this->handedOver)();
    ($this->provider)();
    ($this->unreachable)(1);

    expect(($this->work)($mail, final: $final)?->getMessage())->toBe('internal_failure: token refresh failed');
    ($this->work)($mail);

    expect($this->requests)->toHaveCount(1)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);
})->with(['on the second attempt' => false, 'on the last attempt' => true]);

it('sends a Microsoft message once when its token endpoint was down for the first attempt', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $mail = ($this->claim)();
    app()->forgetInstance(MailServiceFactoryInterface::class);
    $this->account->update(['provider' => EmailProvider::AZURE, 'refresh_token' => 'refresh-1', 'token_expires_at' => now()->subMinute()]);
    Http::fake([
        'https://login.microsoftonline.com/*' => Http::sequence()
            ->push(['error' => 'temporarily_unavailable'], 503)
            ->push(['access_token' => 'token-2', 'expires_in' => 3600]),
        'https://graph.microsoft.com/v1.0/me/sendMail' => Http::response(null, 202),
        'https://graph.microsoft.com/*' => Http::response(['value' => []]),
    ]);

    expect(($this->work)($mail))->toBeInstanceOf(RequestException::class)
        ->and(($this->work)($mail))->toBeNull()
        ->and(Http::recorded(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/me/sendMail')))->toHaveCount(1)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('advances a run that was held on a doubtful reply once a lookup finds its uncertain message', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    $reply = ($this->earlier)();
    $reply(FetchedEmailData::AUTOMATIC_REPLY);
    expect(($this->state)($enrollment)[0])->toBe('match_needed');
    ($this->provider)(find: fn (): array => ['provider_message_id' => 'found-1', 'thread_id' => 'thread-offer', 'rfc_message_id' => $mail->rfc_message_id]);
    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->callAction([['name' => 'retry', 'context' => ['table' => true, 'recordKey' => $mail->id]]]);
    ($this->work)(($this->claim)());
    expect([($this->state)($enrollment)[0], ($this->stored)($enrollment)->state])->toBe(['match_needed', 'sent']);

    ($this->recipients)($enrollment)->call('declineMatch', $enrollment->id, (string) $enrollment->refresh()->pendingSignal())->assertHasNoErrors();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['waiting', null, null])
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
        ->and($this->requests)->toHaveCount(1)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1);
});

it('asks the owner again after a message sent again on their word was taken back and left without its sender', function (): void {
    [$enrollment, $old] = ($this->uncertain)();
    ($this->provider)();
    ($this->settle)($enrollment, 'resend')->assertHasNoErrors();
    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued']);

    ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors();
    $second = ($this->moveSender)();
    ($this->controls)($enrollment)->set('date', '2027-01-04T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    $this->travelTo('2027-01-04 10:00:00');
    $second->update(['last_synced_at' => now(), 'inbound_covered_at' => now()]);
    ($this->due)();

    $held = ($this->run)($enrollment);
    expect([$held['progress'], $held['automation'], $held['message']['state'], $held['message']['canSettle']])->toBe(['automation_held', 'uncertain', 'uncertain', true])
        ->and(($this->list)($enrollment, 'rest')['delivery']['state'])->toBe('uncertain');
    ($this->as)($this->owner);

    ($this->settle)($enrollment, 'resend')->assertHasNoErrors();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and($old->refresh()->status)->toBe(EmailStatus::CANCELLED);
    $new = Email::query()->where('connected_account_id', $second->id)->sole();
    ($this->work)(($this->claim)($new));
    expect($this->requests)->toHaveCount(1)
        ->and(($this->stored)($enrollment)->state)->toBe('cancelled');

    ($this->due)();
    ($this->work)(($this->claim)($new));
    expect($this->requests)->toHaveCount(2)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('keeps the text that left in the CRM when a value changes before a lookup finds the message', function (): void {
    Bus::fake([SendEmailJob::class]);
    ($this->provider)(fn () => throw new RuntimeException('Connection reset by peer'));
    $enrollment = ($this->ready)('automatic', ['body' => '<p>Your quote is {{opportunity.amount}}.</p>'], ['amount' => 100]);
    ($this->due)();
    $mail = ($this->claim)();
    ($this->work)($mail);
    ($this->work)($mail);
    ($this->settle)($enrollment, 'resend')->assertHasNoErrors();
    ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors();
    $this->renewal->update(['custom_attributes' => ['amount' => 120]]);
    ($this->controls)($enrollment)->set('date', '2027-01-04T10:00')->call('apply', 'resumed')->assertHasNoErrors();
    $this->travelTo('2027-01-04 10:00:00');
    ($this->covered)();
    ($this->due)();
    $hold = Enrollment::query()->with('run')->findOrFail($enrollment->id)->heldStep();
    ($this->recipients)($enrollment)->call('review', $enrollment->id, $this->email, $hold->hold())->assertHasNoErrors();
    ($this->due)();
    ($this->provider)(find: fn (): array => ['provider_message_id' => 'found-1', 'thread_id' => 'thread-offer', 'rfc_message_id' => $mail->rfc_message_id]);

    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['body_html'])->toContain('Your quote is $100.00.')
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and($mail->body()->value('body_html'))->toBe($this->requests[0]['body_html'])
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1);
});

it('looks again at a run that waits on the outbox, and settles a message whose email disagrees with it', function (string $case, array $expected): void {
    if (str_starts_with($case, 'handed over')) {
        [$enrollment, $mail] = ($this->handedOver)();
    } else {
        Bus::fake([SendEmailJob::class]);
        $enrollment = ($this->ready)();
        ($this->due)();
        $mail = ($this->mail)();
    }
    $stored = DB::table('emails')->where('id', $mail->id);
    match (Str::after($case, ', ')) {
        'email cancelled' => $stored->update(['status' => EmailStatus::CANCELLED->value]),
        'email failed' => $stored->update(['status' => EmailStatus::FAILED->value]),
        'email gone' => $stored->delete(),
        'email sent' => $stored->update(['status' => EmailStatus::SENT->value, 'sent_at' => '2027-01-04 09:05:00', 'provider_message_id' => 'provider-1', 'thread_id' => 'thread-offer']),
    };
    $calls = count($this->requests);

    $this->travel(15)->minutes();
    ($this->covered)();
    ($this->due)();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe($expected)
        ->and($this->requests)->toHaveCount($calls)
        ->and(DB::table('sequence_messages')->count())->toBe(1)
        ->and(Email::query()->where('status', EmailStatus::QUEUED)->count())->toBe($expected[2] === 'queued' ? 1 : 0)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe($case === 'queued, email sent' ? 1 : 0);
    if ($case === 'queued, email sent') {
        expect(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
            ->and(($this->planned)($enrollment, $this->call))->toBe('2027-01-06');
    }
    if ($case === 'handed over, email gone') {
        ($this->provider)();
        ($this->settle)($enrollment, 'resend')->assertHasNoErrors();
        ($this->work)(($this->claim)());
        expect($this->requests)->toHaveCount(2)
            ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
    }
})->with([
    'queued, email cancelled' => ['queued, email cancelled', ['queued', null, 'queued']],
    'queued, email gone' => ['queued, email gone', ['queued', null, 'queued']],
    'queued, email sent' => ['queued, email sent', ['waiting', null, null]],
    'handed over, email cancelled' => ['handed over, email cancelled', ['automation_held', 'uncertain', 'uncertain']],
    'handed over, email failed' => ['handed over, email failed', ['automation_held', 'uncertain', 'uncertain']],
    'handed over, email gone' => ['handed over, email gone', ['automation_held', 'uncertain', 'uncertain']],
]);

it('records who approved a message that has to wait before it is queued', function (): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    $this->travel(30)->minutes();

    ($this->approve)($enrollment)->assertHasNoErrors();

    expect(($this->events)($enrollment, 'message_approved'))->toBe(1)
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->where('reason', 'message_approved')->value('actor_id'))->toBe($this->owner->id)
        ->and(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(0);
    ($this->covered)();
    $this->travel(1)->minutes();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(($this->events)($enrollment, 'message_approved'))->toBe(1);
});

it('takes only an answer from the provider as a refusal', function (Throwable $error, bool $refused): void {
    Bus::fake([SendEmailJob::class]);
    ($this->provider)(fn () => throw $error);
    $enrollment = ($this->ready)();
    ($this->due)();

    ($this->work)(($this->claim)());

    expect((bool) ($this->stored)($enrollment)->resend)->toBe($refused)
        ->and($this->requests)->toHaveCount(1);
})->with([
    'a 400 from the provider SDK' => [fn (): Throwable => new GoogleServiceException('Bad request', 400), true],
    'a 401 from the provider SDK' => [fn (): Throwable => new GoogleServiceException('Unauthorized', 401), true],
    'a 403 from the provider SDK' => [fn (): Throwable => new GoogleServiceException('Forbidden', 403), true],
    'a 404 from the provider SDK' => [fn (): Throwable => new GoogleServiceException('Not found', 404), true],
    'a 422 response' => [fn (): Throwable => new RequestException(new ClientResponse(new PsrResponse(422))), true],
    'a 429 response' => [fn (): Throwable => new RequestException(new ClientResponse(new PsrResponse(429))), true],
    'a 408 response' => [fn (): Throwable => new RequestException(new ClientResponse(new PsrResponse(408))), false],
    'a 500 from the provider SDK' => [fn (): Throwable => new GoogleServiceException('Backend error', 500), false],
    'a 502 response' => [fn (): Throwable => new RequestException(new ClientResponse(new PsrResponse(502))), false],
    'a 503 response' => [fn (): Throwable => new RequestException(new ClientResponse(new PsrResponse(503))), false],
    'a connection that failed' => [fn (): Throwable => new ConnectionException('Connection refused'), false],
    'a timeout' => [fn (): Throwable => new ConnectException('cURL error 28: Operation timed out', new PsrRequest('POST', 'https://mail.test')), false],
    'another exception whose code looks like a status' => [fn (): Throwable => new RuntimeException('Not found', 404), false],
]);

it('never sends a third time when a refusal is followed by a timeout', function (): void {
    Bus::fake([SendEmailJob::class]);
    ($this->provider)(fn () => throw (count($this->requests) === 1
        ? new GoogleServiceException('Bad request', 400)
        : new ConnectException('cURL error 28: Operation timed out', new PsrRequest('POST', 'https://mail.test'))));
    $enrollment = ($this->ready)();
    ($this->due)();
    $mail = ($this->claim)();

    ($this->work)($mail);
    ($this->work)($mail);
    ($this->work)($mail);
    ($this->work)($mail, final: true);

    expect($this->requests)->toHaveCount(2)
        ->and($this->lookups)->toHaveCount(2)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);
});

it('locks the runs at one address in one order: the enrollments by id, then each run', function (string $path): void {
    $first = ($this->ready)();
    $expansion = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind expansion', 'contact_id' => $this->person->id]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$expansion->id => 'opportunity'])
        ->call('recipient', $expansion->id, $this->person->id)->set("rows.{$expansion->id}.address", 'lee@northwind.test')
        ->call('start')->assertHasNoErrors();
    $second = Enrollment::query()->with('run')->where('target_id', $expansion->id)->sole();
    if ($second->run->state === 'pending') {
        ($this->recipients)($second)->call('resolve', $second->id, true)->assertHasNoErrors();
    }
    ($this->due)();
    $controls = ($this->controls)($second);
    $locks = [];
    DB::listen(function (QueryExecuted $query) use (&$locks, $first, $second): void {
        if (! str_contains($query->sql, 'for update')) {
            return;
        }
        if (str_contains($query->sql, 'from "sequence_enrollments"')) {
            $locks[] = str_contains($query->sql, '"address" in') && str_contains($query->sql, 'order by "id" asc') ? 'the enrollments at the address, by id' : 'one enrollment';
        } elseif (str_contains($query->sql, 'from "sequence_runs"')) {
            $locks[] = match (true) {
                in_array($first->run_id, $query->bindings, true) => 'first run',
                in_array($second->run_id, $query->bindings, true) => 'second run',
                default => 'runs',
            };
        }
    });

    match ($path) {
        'an unsubscribe link' => resolve(SuppressAddress::class)->execute($this->workspace, 'lee@northwind.test', SequenceSuppression::UNSUBSCRIBED, 'link:1'),
        'an opt-out of the later run' => $controls->call('apply', 'opted_out')->assertHasNoErrors(),
    };

    expect($first->id)->toBeLessThan($second->id)
        ->and($locks[0])->toBe('the enrollments at the address, by id')
        ->and(array_slice(array_values(array_filter($locks, fn (string $lock): bool => str_ends_with($lock, ' run'))), -2))->toBe(['first run', 'second run'])
        ->and($locks)->not->toContain('runs');
})->with(['an unsubscribe link', 'an opt-out of the later run']);

it('shows why a message failed after its mailbox was disconnected', function (): void {
    [$enrollment] = ($this->refused)();
    ConnectedAccount::withoutEvents(fn () => $this->account->delete());

    $message = ($this->message)($enrollment);

    expect((string) $message['error'])->toContain('Refused by the provider')
        ->and($message['sender'])->toBe('olivia@acme.test');
});

it('looks up the review of a sequence email once for its row in the outbox, and never for other mail', function (): void {
    ($this->ready)();
    ($this->due)();
    resolve(SendEmailAction::class)->execute($this->owner, [
        'connected_account_id' => $this->account->id, 'subject' => 'A note', 'body_html' => '<p>Hello</p>',
        'to' => [['email' => 'sam@elsewhere.test', 'name' => null]], 'creation_source' => EmailCreationSource::COMPOSE,
    ]);
    $lookups = 0;
    DB::listen(function (QueryExecuted $query) use (&$lookups): void {
        $lookups += (int) str_contains($query->sql, '"sequence_messages"');
    });

    livewire(OutboxTable::class)->assertSee('Your renewal offer')->assertSee('A note')->assertSee(__('filament/emails/composer.linked.open'));

    expect($lookups)->toBe(1);
});

it('names a message that waits for approval the same way on its card and in the list', function (string $locale): void {
    expect(__('sequences::delivery.state_review', locale: $locale))->toBe(__('sequences::progress.approval_needed', locale: $locale))
        ->and(mb_strlen(__('sequences::progress.approval_needed', locale: $locale)))->toBeLessThanOrEqual(mb_strlen(__('sequences::progress.approval_needed', locale: 'en')));
})->with(['en', 'de', 'es', 'fr', 'it']);

it('makes zero provider calls after a pause, a doubtful reply or a lost owner between the claim and the worker', function (string $change, string $run): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $reply = $change === 'a doubtful reply' ? ($this->earlier)() : null;
    $claimed = ($this->claim)();
    match ($change) {
        'a pause' => ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors(),
        'a doubtful reply' => $reply(FetchedEmailData::AUTOMATIC_REPLY),
        'a removed owner' => (function (): void {
            $admin = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
            $this->workspace->users()->attach($admin, ['role' => 'admin']);
            $this->workspace->forceFill(['user_id' => $admin->id])->save();
            $this->workspace->users()->detach($this->owner);
        })(),
    };

    expect(($this->work)($claimed))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($this->lookups)->toBe([])
        ->and(DB::table('emails')->where('id', $claimed->id)->value('status'))->toBe(EmailStatus::CANCELLED->value)
        ->and(($this->stored)($enrollment)->state)->toBe('cancelled')
        ->and(DB::table('sequence_runs')->where('id', $enrollment->run_id)->value('state'))->toBe($run)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0);
})->with([
    'a pause' => ['a pause', 'paused'],
    'a doubtful reply' => ['a doubtful reply', 'paused'],
    'a removed owner' => ['a removed owner', 'failed'],
]);

it('refuses to send, change or delete a linked draft through an agent or the assistant, and names its review', function (string $surface, string $change): void {
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    $review = EditSequence::getUrl(['sequenceId' => $this->sequence->id, 'enrollment' => $enrollment->id, 'tab' => 'recipients']);
    $record = ['draft_id' => $draft->id, ...($change === 'change' ? ['connected_account_id' => $this->account->id, 'to' => ['lee@northwind.test'], 'subject' => 'Changed', 'body' => 'Changed'] : [])];

    if ($surface === 'agent') {
        RelaticleServer::actingAs($this->owner)->tool(match ($change) {
            'send' => AgentSendDraftTool::class,
            'change' => AgentUpdateDraftTool::class,
            'delete' => AgentDeleteDraftTool::class,
        }, $record)->assertHasErrors([$review]);
    } else {
        $card = json_decode((string) resolve(match ($change) {
            'send' => AssistantSendDraftTool::class,
            'change' => AssistantUpdateDraftTool::class,
            'delete' => AssistantDeleteDraftTool::class,
        })->handle(new Request(['records' => [$record]])), true, flags: JSON_THROW_ON_ERROR);
        $pending = PendingAction::query()->findOrFail($card['pending_action_id']);
        expect(fn () => resolve(PendingActionService::class)->approve($pending, $this->owner))->toThrow(ValidationException::class, $review);
    }

    expect($draft->refresh()->only(['status', 'subject']))->toBe(['status' => EmailStatus::DRAFT, 'subject' => 'Your renewal offer'])
        ->and(Email::query()->count())->toBe(1)
        ->and(($this->state)($enrollment))->toBe(['approval_needed', null, 'review'])
        ->and($this->requests)->toBe([]);
})->with(['agent', 'assistant'])->with(['send', 'change', 'delete']);
