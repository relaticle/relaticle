<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;

mutates(EnrollmentPreviewQuery::class);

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
