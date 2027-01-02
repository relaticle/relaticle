<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Livewire\Chat\ProposalCard;
use Relaticle\Chat\Tools\Sequences\UpdateSequenceRunTool;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\Sequences\Actions\DecideMessage;
use Relaticle\Sequences\Actions\EditMessage;
use Relaticle\Sequences\Actions\ResolveStep;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\MessageEditor;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;

mutates(DecideMessage::class, EditMessage::class, MessageEditor::class, ResolveStep::class);

beforeEach(sequenceDeliveryFixture());

beforeEach(function (): void {
    $this->form = fn (Enrollment $row): Testable => livewire(MessageEditor::class, ['enrollmentId' => $row->id, 'messageId' => ($this->message)($row)['id']]);
    $this->write = fn (Testable $form, string $body, ?string $subject = null): Testable => $form
        ->set("steps.{$form->get('stepId')}.body", $body)
        ->set("steps.{$form->get('stepId')}.subject", $subject ?? $form->get("steps.{$form->get('stepId')}.subject"))
        ->call('save');
    $this->edit = fn (Enrollment $row, string $body, ?string $subject = null): Testable => ($this->write)(($this->form)($row), $body, $subject);
    $this->waiting = fn (array $email = [], array $values = []): Enrollment => tap(($this->ready)('draft', $email, $values), fn () => ($this->due)());
    $this->prepared = fn (Enrollment $row): array => Enrollment::query()->findOrFail($row->id)->prepared[$this->email];
    $this->draft = fn (): Email => Email::query()->where('status', EmailStatus::DRAFT)->sole();
});

it('sends one person the words their sender wrote and leaves the text of everyone else as it was', function (): void {
    $lee = ($this->waiting)();
    $kim = People::factory()->for($this->workspace)->create(['name' => 'Kim Roe', 'custom_attributes' => ['emails' => ['kim@contoso.test']]]);
    $pilot = Opportunity::factory()->for($this->workspace)->create(['name' => 'Contoso pilot', 'contact_id' => $kim->id]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$pilot->id => 'opportunity'])
        ->call('recipient', $pilot->id, $kim->id)->set("rows.$pilot->id.address", 'kim@contoso.test')->call('start')->assertHasNoErrors();
    ($this->due)();
    $shown = ($this->message)($lee);

    ($this->edit)($lee, '<p>Hello Lee, <strong>good to meet you</strong>.</p>', 'Lee, your offer')->assertHasNoErrors()->assertDispatched('step-updated', enrollment: $lee->id);

    $edited = ($this->message)($lee);
    expect([$edited['subject'], $edited['edited'], $edited['canApprove']])->toBe(['Lee, your offer', true, true])
        ->and($edited['revision'])->not->toBe($shown['revision'])
        ->and(($this->events)($lee, 'message_edited'))->toBe(1)
        ->and(Email::query()->where('status', EmailStatus::DRAFT)->where('subject', 'Lee, your offer')->sole()->body->body_html)->toContain('good to meet you');
    ($this->recipients)($lee)->assertSeeHtml('data-message-edited')->assertSee(__('sequences::progress.message_edited'));
    ($this->approve)($lee, $shown['revision'])->assertHasErrors('message');
    expect(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(0);

    $other = Enrollment::query()->where('target_id', $pilot->id)->sole();
    ($this->approve)($lee)->assertHasNoErrors();
    ($this->approve)($other)->assertHasNoErrors();
    ($this->outbox)();
    $this->travel(1)->hours();
    ($this->covered)();
    ($this->outbox)();

    $sent = collect($this->requests)->keyBy(fn (array $request): string => $request['to'][0]['email']);
    expect($sent)->toHaveCount(2)
        ->and($sent['lee@northwind.test']['subject'])->toBe('Lee, your offer')
        ->and($sent['lee@northwind.test']['body_html'])->toStartWith('<p>Hello Lee, <strong>good to meet you</strong>.</p>')->toContain('data-sequence-unsubscribe')
        ->and($sent['kim@contoso.test']['subject'])->toBe('Your renewal offer')
        ->and($sent['kim@contoso.test']['body_html'])->toStartWith('<p>Hello, the offer is attached.</p>');
});

it('keeps the edited words when the step is looked at again and when a changed value is accepted', function (): void {
    $row = ($this->waiting)(['body' => '<p>Your quote is {{opportunity.amount}}.</p>'], ['amount' => 100]);
    ($this->edit)($row, '<p>We talked about $100.00, and that still stands.</p>')->assertHasNoErrors();
    $revision = ($this->message)($row)['revision'];
    ($this->controls)($row)->set('reason', 'Away')->call('apply', 'paused')->assertHasNoErrors();
    ($this->controls)($row)->set('date', now()->addHour()->format('Y-m-d\TH:i'))->call('apply', 'resumed')->assertHasNoErrors();
    $this->travel(1)->hours();
    ($this->covered)();
    ($this->due)();
    expect(($this->message)($row))->toMatchArray(['revision' => $revision, 'edited' => true]);

    $this->renewal->update(['custom_attributes' => ['amount' => 120]]);
    ($this->approve)($row)->assertHasErrors('message');
    $hold = Enrollment::query()->with('run')->findOrFail($row->id)->heldStep();
    ($this->recipients)($row)->assertSeeHtml('data-hold-edited')->assertDontSeeHtml('data-edit-message=')
        ->call('review', $row->id, $this->email, $hold->hold())->assertHasNoErrors();
    ($this->due)();

    expect(($this->message)($row))->toMatchArray(['edited' => true, 'canApprove' => true]);
    ($this->approve)($row)->assertHasNoErrors();
    ($this->outbox)();
    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['body_html'])->toStartWith('<p>We talked about $100.00, and that still stands.</p>');
});

it('keeps the signature and the unsubscribe link under the edited words, and never puts them in the form', function (): void {
    EmailSignature::factory()->create(['connected_account_id' => $this->account->id, 'user_id' => $this->owner->id, 'content_html' => '<p>Olivia, Acme</p>', 'is_default' => true]);
    $row = ($this->waiting)();
    $ending = ($this->prepared)($row)['ending'];
    preg_match('/unsubscribe><a href="([^"]+)"/', $ending, $link);
    $form = ($this->form)($row);

    expect($ending)->toContain('Olivia, Acme', 'data-sequence-unsubscribe')
        ->and($form->get("steps.$this->email.body"))->toBe('<p>Hello, the offer is attached.</p>');
    $form->assertSee('Olivia, Acme')->assertSee('Unsubscribe from these emails')->assertDontSeeHtml($link[1]);

    ($this->write)($form, '<p>Only this.</p>')->assertHasNoErrors();

    expect(($this->prepared)($row)['body'])->toBe('<p>Only this.</p>'.$ending);
});

it('sends the images the email already had and drops unsafe HTML and any other stored file', function (): void {
    $disk = Storage::fake(EmailAttachment::disk());
    $directory = EmailAttachment::composeImagesDirectory($this->workspace->id);
    [$own, $foreign] = ["$directory/chart-key.png", "$directory/foreign-key.png"];
    foreach ([$own, $foreign] as $path) {
        $disk->put($path, UploadedFile::fake()->image('chart.png', 4, 4)->getContent());
    }
    $row = ($this->waiting)(['body' => '<p>See the chart.</p><p><img data-id="'.$own.'" alt="Chart"></p>']);
    $form = ($this->form)($row);
    $key = StepFiles::key($own);

    expect($form->get("steps.$this->email.body"))->toContain('data-id="'.$key.'"')->not->toContain($directory);
    ($this->write)($form, '<p onclick="steal()">Look<script>steal()</script></p><p><img data-id="'.$key.'" alt="Chart"></p>'
        .'<p><img data-id="'.$foreign.'"><img data-id="'.StepFiles::key($foreign).'"></p>')->assertHasNoErrors();

    ($this->approve)($row)->assertHasNoErrors();
    ($this->outbox)();
    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['attachments'])->toHaveCount(1)
        ->and($this->requests[0]['attachments'][0]['content'])->toBe($disk->get($own))
        ->and(substr_count((string) $this->requests[0]['body_html'], '<img'))->toBe(1)
        ->and($this->requests[0]['body_html'])->toContain('Look')->not->toContain('onclick', 'steal', 'foreign-key');
});

it('keeps the subject of the conversation when the email answers an earlier one', function (): void {
    $follow = (string) Str::ulid();
    $this->steps = fn (): array => [
        ['id' => $this->email, 'kind' => 'email', 'title' => 'Send the quote', 'mode' => 'automatic', 'subject' => 'Your quote', 'body' => '<p>Here is the quote.</p>', 'gap' => 0],
        ['id' => $follow, 'kind' => 'email', 'title' => 'Ask about the price', 'mode' => 'draft', 'subject' => 'A price nobody sees', 'body' => '<p>Shall I hold the price?</p>', 'gap' => 1],
    ];
    $row = ($this->ready)();
    ($this->due)();
    ($this->outbox)();
    $this->travel(1)->days();
    ($this->covered)();
    ($this->due)();

    ($this->form)($row)->assertSeeHtml('data-locked-subject')->assertDontSeeHtml('data-edit-subject')->assertSee('Re: Your quote');
    ($this->edit)($row, '<p>Lee, shall I hold it until Friday?</p>', 'A new subject')->assertHasNoErrors();
    ($this->approve)($row)->assertHasNoErrors();
    ($this->outbox)();

    expect($this->requests)->toHaveCount(2)
        ->and($this->requests[1])->toMatchArray(['subject' => 'Re: Your quote', 'in_reply_to' => $this->requests[0]['rfc_message_id']])
        ->and($this->requests[1]['body_html'])->toStartWith('<p>Lee, shall I hold it until Friday?</p>');
});

it('saves nothing when :dataset', function (string $body, string $subject, string $field): void {
    $row = ($this->waiting)();
    $before = ($this->prepared)($row);

    ($this->edit)($row, $body, $subject)->assertHasErrors($field)->assertSeeHtml('data-edit-error');

    expect(($this->prepared)($row))->toBe($before)->and(($this->draft)()->subject)->toBe('Your renewal offer');
})->with([
    'the message is empty' => ['<p>&nbsp;</p>', 'Your renewal offer', 'text'],
    'the subject is empty' => ['<p>Hello</p>', '  ', 'subject'],
    'the subject has two lines' => ['<p>Hello</p>', "Offer\r\nBcc: all@acme.test", 'subject'],
    'a variable is left in the message' => ['<p>Hello {{recipient.first_name}}</p>', 'Your renewal offer', 'body'],
    'a variable is left in the subject' => ['<p>Hello</p>', 'Offer for {{company.name}}', 'body'],
]);

it('lets only the sender edit, and only the email they opened while it waits', function (): void {
    $row = ($this->waiting)();
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($teammate, ['role' => WorkspaceRole::Admin->value]);
    $opened = ($this->form)($row);
    $message = ($this->message)($row);

    ($this->as)($teammate);
    ($this->recipients)($row)->assertDontSeeHtml('data-edit-message=')->call('edit', $message['id'])->assertDontSeeHtml('data-message-editor');
    livewire(MessageEditor::class, ['enrollmentId' => $row->id, 'messageId' => $message['id']])->assertForbidden();
    ($this->as)($this->owner);

    ($this->edit)($row, '<p>From the other tab.</p>')->assertHasNoErrors();
    ($this->write)($opened, '<p>From the first tab.</p>')->assertHasErrors(['message' => __('sequences::delivery.edit_changed')]);
    expect(($this->message)($row)['body'])->toContain('From the other tab.');

    $late = ($this->form)($row);
    ($this->approve)($row)->assertHasNoErrors();
    ($this->write)($late, '<p>Too late.</p>')->assertHasErrors(['message' => __('sequences::work.approval_stale')]);
    ($this->outbox)();
    expect($this->requests[0]['body_html'])->toContain('From the other tab.');
});

it('skips a waiting email from :dataset, sends nothing and opens the next step', function (string $surface): void {
    $row = ($this->waiting)();
    $run = ($this->list)($row, $surface === 'app' ? 'assistant' : $surface);
    expect([$run['state'], $run['outcomes']])->toBe(['approval_needed', ['skipped']]);
    $record = ['enrollment_id' => $row->id, 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'command' => 'skipped'];
    ($this->as)($this->owner);

    if ($surface === 'app') {
        ($this->controls)($row)->assertSeeHtml('data-outcome="skipped"')->call('apply', 'skipped')->assertHasNoErrors();
    } elseif ($surface === 'assistant') {
        $proposal = json_decode(resolve(UpdateSequenceRunTool::class)->setTurnId((string) Str::ulid())->handle(new Request(['records' => [$record]])), true);
        livewire(ProposalCard::class)->call('setActive', $proposal['pending_action_id'])->call('createCurrent')->assertHasNoErrors();
    } else {
        $this->withToken($this->owner->createToken('Desk agent', ['read', 'create', 'update'])->plainTextToken);
        auth()->forgetGuards();
        $record['request_id'] = 'skip-1';
        $surface === 'rest'
            ? $this->patchJson('/api/v1/sequences/runs', ['records' => [$record]])->assertOk()->assertJsonPath('data.0.id', $row->id)
            : $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update-sequence-run-tool', 'arguments' => ['records' => [$record]]]])
                ->assertOk()->assertJsonPath('result.structuredContent.data.0.id', $row->id);
    }
    $this->travel(2)->days();
    ($this->covered)();
    ($this->due)();
    ($this->outbox)();

    expect($this->requests)->toBe([])
        ->and(Email::query()->count())->toBe(0)
        ->and(($this->stored)($row)->state)->toBe(SequenceMessage::CANCELLED)
        ->and(($this->events)($row, 'skipped'))->toBe(1)
        ->and(($this->run)($row)['row'])->step_id->toBe($this->call)->state->toBe('open');
})->with(['app', 'rest', 'mcp', 'assistant']);

it('offers no skip for a required email, and refuses one', function (): void {
    $row = ($this->waiting)(['policy' => 'required']);
    $run = ($this->list)($row, 'assistant');
    $update = json_decode(resolve(UpdateSequenceRunTool::class)->setTurnId((string) Str::ulid())->handle(new Request(['records' => [[
        'enrollment_id' => $row->id, 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'command' => 'skipped',
    ]]])), true);

    expect($run['outcomes'])->toBe([])->and($update['error'])->toContain('This step is required');
    ($this->controls)($row)->assertDontSeeHtml('data-outcome="skipped"')->call('apply', 'skipped')->assertHasErrors('stale');
    expect(($this->state)($row))->toBe(['approval_needed', null, 'review'])->and(($this->draft)()->subject)->toBe('Your renewal offer');
});

it('moves on without a second email when the sender wrote to the person themselves and skips the draft', function (): void {
    $row = ($this->waiting)();
    resolve(StoreEmailAction::class)->execute($this->account, new FetchedEmailData(
        providerMessageId: 'by-hand', rfcMessageId: '<by-hand@mail.test>', threadId: 'thread-hand', inReplyTo: null, subject: 'Your offer', snippet: 'Hello', sentAt: now(),
        direction: EmailDirection::OUTBOUND, folder: EmailFolder::Sent, hasAttachments: false, isRead: true, bodyText: 'Hello', bodyHtml: null,
        participants: [['email_address' => 'olivia@acme.test', 'name' => null, 'role' => 'from'], ['email_address' => 'lee@northwind.test', 'name' => null, 'role' => 'to']], attachments: [],
    ));
    ($this->due)();
    expect(($this->state)($row))->toBe(['approval_needed', null, 'review'])
        ->and(DB::table('sequence_run_messages')->where('run_id', $row->run_id)->where('source', 'linked')->count())->toBe(1);

    ($this->controls)($row)->call('apply', 'skipped')->assertHasNoErrors();
    ($this->outbox)();

    expect($this->requests)->toBe([])->and(($this->run)($row)['row']->step_id)->toBe($this->call);
});
