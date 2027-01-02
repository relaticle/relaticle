<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Data\Conversation;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\ConversationQuery;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\SequencesQuery;

mutates(EnrollmentPreviewQuery::class, Conversation::class, ConversationQuery::class, SequencesQuery::class);

beforeEach(sequenceDeliverySafetyFixture());

beforeEach(function (): void {
    $this->afterHandSent = function (int $people): void {
        ($this->publish)([
            ['id' => $this->manual, 'kind' => 'email', 'title' => 'Write a personal note', 'subject' => 'A personal note', 'body' => '<p>Hello.</p>', 'gap' => 0, 'policy' => 'ask'],
            ['id' => $this->auto, 'kind' => 'email', 'title' => 'Ask about the price', 'mode' => 'draft', 'body' => '<p>Shall I hold the price?</p>', 'gap' => 0],
        ]);
        ($this->activate)();
        ($this->consent)($this->account);
        $chosen = collect(range(1, $people))->mapWithKeys(function (int $number): array {
            $person = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ["person$number@northwind.test"]]]);

            return [Opportunity::factory()->for($this->workspace)->create(['contact_id' => $person->id])->id => $person->id];
        });
        $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: $chosen->map(fn (): string => 'opportunity')->all());
        $chosen->each(fn (string $person, string $opportunity) => $dialog->call('recipient', $opportunity, $person));
        $dialog->call('start')->assertHasNoErrors();
        ($this->due)();
        foreach (Enrollment::query()->get() as $row) {
            ($this->store)(($this->mail)("thread-$row->id", EmailDirection::OUTBOUND, ['subject' => 'The secret price', 'to' => $row->address]));
        }
        $this->travel(1)->hours();
        $this->account->update(['last_synced_at' => now(), 'inbound_covered_at' => now()]);
        ($this->due)();
    };
    $this->listed = function (User $user, string $surface, array $input = []): array {
        ($this->as)($user);

        return sequenceSurface($this, $user, $surface)('ListSequenceRuns', $input);
    };
});

it('shows the subject of an email sent by hand only to people who may see that email, and nobody the unsubscribe link', function (string $surface): void {
    $stranger = ($this->member)(WorkspaceRole::Member, 'Sam Stranger');
    $reader = ($this->member)(WorkspaceRole::Member, 'Rita Reader');
    ($this->afterHandSent)(1);
    EmailShare::query()->create([
        'workspace_id' => $this->workspace->id, 'email_id' => DB::table('emails')->where('subject', 'The secret price')->whereNotNull('sent_at')->value('id'),
        'shared_by' => $this->owner->id, 'shared_with' => $reader->id, 'tier' => EmailPrivacyTier::SUBJECT->value,
    ]);

    $messages = array_map(fn (User $user): array => ($this->listed)($user, $surface)['message'], [$stranger, $reader, $this->owner]);

    expect(array_column($messages, 'subject'))->toBe([__('sequences::progress.subject_hidden'), 'Re: The secret price', 'Re: The secret price']);
    foreach ($messages as $message) {
        expect($message['body'])->toContain('Shall I hold the price?', __('sequences::mail.unsubscribe.default'))
            ->not->toContain('href=', '/unsubscribe/');
    }
})->with(['rest', 'mcp', 'chat']);

it('checks who may see the subjects of ten runs with the queries it needs for two', function (): void {
    $stranger = ($this->member)(WorkspaceRole::Member, 'Sam Stranger');
    ($this->afterHandSent)(10);
    actingWithToken($stranger, ['read']);
    $list = fn (int $size): int => ($this->queries)(function () use ($size): void {
        $subjects = $this->getJson("/api/v1/sequences/runs?per_page=$size")->assertOk()->assertJsonCount($size, 'data')->json('data.*.message.subject');
        expect(array_unique($subjects))->toBe([__('sequences::progress.subject_hidden')]);
    })->count();
    $list(2);

    expect($list(10))->toBe($list(2));
});

it('starts from the mailbox a connected person names, and only with the approval given for that mailbox', function (string $surface): void {
    $sales = ($this->mailbox)($this->owner, ['email_address' => 'sales@acme.test', 'is_default' => false]);
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    ($this->consent)($sales);
    $record = fn (string $mailbox): array => [...($this->record)($this->renewal), 'mailbox_id' => $mailbox];

    $preview = ($this->surface)($surface, 'PreviewEnrollment', $record($sales->id));
    expect($preview['disposition'])->toBe('start')
        ->and($preview['record']['mailbox_id'])->toBe($sales->id);

    $swapped = ($this->surface)($surface, 'EnrollRecords', [...$preview['record'], 'mailbox_id' => $this->account->id]);
    expect($swapped['disposition'])->toBe('review')
        ->and(Enrollment::withoutGlobalScopes()->count())->toBe(0);

    $started = ($this->surface)($surface, 'EnrollRecords', $preview['record']);
    expect($started['disposition'])->toBe('started')
        ->and(DB::table('sequence_enrollments')->sole()->connected_account_id)->toBe($sales->id);
})->with(['rest', 'mcp']);

it('names the chosen mailbox on the card of Rela before anything starts', function (): void {
    $sales = ($this->mailbox)($this->owner, ['email_address' => 'sales@acme.test', 'is_default' => false]);
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($sales);
    $call = sequenceSurface($this, $this->owner, 'chat');
    $preview = $call('PreviewEnrollment', ['records' => [[...($this->record)($this->renewal), 'mailbox_id' => $sales->id]]]);

    $call('EnrollRecords', ['records' => [$preview['record']]], [__('sequences::bulk.send_from'), 'sales@acme.test']);

    expect(DB::table('sequence_enrollments')->sole()->connected_account_id)->toBe($sales->id);
});

it('does not let a connection start from the mailbox of a teammate who allowed it', function (string $surface): void {
    $teammate = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $mailbox = ($this->mailbox)($teammate);
    ($this->publish)();
    ($this->activate)();
    ($this->as)($teammate);
    ($this->consent)($mailbox);
    ($this->as)($this->owner);

    $preview = ($this->surface)($surface, 'PreviewEnrollment', [...($this->record)($this->renewal), 'mailbox_id' => $mailbox->id]);

    expect($preview['reasons'])->toBe([__('sequences::authority.start_owner')]);
    ($this->surface)($surface, 'EnrollRecords', $preview['record']);
    expect(Enrollment::withoutGlobalScopes()->count())->toBe(0);
})->with(['rest', 'mcp']);

it('publishes a later email without a subject only when an earlier email gives it one', function (string $surface): void {
    $email = fn (string $mode, string $subject): array => [
        'id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Email', 'mode' => $mode, 'subject' => $subject, 'body' => '<p>Hello</p>', 'gap' => 0,
    ];
    $task = ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call', 'gap' => 1];
    $publish = function (array $draft) use ($surface): bool {
        ($this->as)($this->owner);
        $this->withoutToken();
        $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', ...$draft], 0);
        $record = ['records' => [['sequence_id' => $sequence->id, 'revision' => 1]]];
        $answer = match ($surface) {
            'app' => json_encode(livewire(SequenceEditor::class, ['sequenceId' => $sequence->id])->call('publish')->errors()->all(), JSON_THROW_ON_ERROR),
            default => json_encode(sequenceSurface($this, $this->owner, $surface)('PublishSequence', $record), JSON_THROW_ON_ERROR),
        };
        $refused = str_contains((string) $answer, __('sequences::authority.invalid_content'));
        expect($sequence->refresh()->published_version_id === null)->toBe($refused);

        return ! $refused;
    };

    expect($publish(['steps' => [$email('automatic', 'Your quote'), $task, $email('automatic', '')]]))->toBeTrue()
        ->and($publish(['steps' => [$email('draft', 'Your quote'), $email('draft', '')]]))->toBeTrue()
        ->and($publish(['steps' => [$email('reminder', 'Your quote'), $email('automatic', '')]]))->toBeTrue()
        ->and($publish(['steps' => [$email('reminder', ''), $email('draft', 'Your quote'), $email('automatic', '')]]))->toBeTrue()
        ->and($publish(['one_conversation' => false, 'steps' => [$email('automatic', 'Your quote'), $email('automatic', '')]]))->toBeFalse()
        ->and($publish(['steps' => [$email('reminder', ''), $email('automatic', '')]]))->toBeFalse()
        ->and($publish(['steps' => [$email('automatic', ''), $email('automatic', 'Your quote')]]))->toBeFalse()
        ->and($publish(['steps' => [$task, $email('draft', '')]]))->toBeFalse();
})->with(['app', 'rest', 'mcp']);
