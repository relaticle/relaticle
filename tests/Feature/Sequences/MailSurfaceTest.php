<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Data\Conversation;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;

mutates(EnrollmentPreviewQuery::class, Conversation::class);

beforeEach(sequenceDeliverySafetyFixture());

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
