<?php

declare(strict_types=1);

use App\Models\Task;
use App\Support\CurrentWorkspace;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\RunRefusalQuery;
use Relaticle\Sequences\Queries\SequencesQuery;

mutates(SequencesQuery::class, RunRefusalQuery::class);

beforeEach(sequenceDeliverySafetyFixture());

beforeEach(function (): void {
    $this->start = function (): Enrollment {
        ($this->publish)(($this->steps)(['manual']));

        return ($this->enroll)($this->renewal);
    };
    $this->update = fn (Closure $call, array $run, array $change): array => $call('UpdateSequenceRun', ['records' => [[
        'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'request_id' => 'answer-1', ...$change,
    ]]]);
});

it('reads the question about a new email and answers it outside the app', function (string $surface, string $command, string $state, int $tasks): void {
    $enrollment = ($this->start)();
    ($this->due)();
    $this->travel(1)->hours();
    ($this->store)(($this->mail)('thread-new', EmailDirection::INBOUND, ['subject' => 'A quick question']));
    $call = sequenceSurface($this, $this->owner, $surface);

    $run = $call('ListSequenceRuns', ['enrollment_id' => $enrollment->id]);
    expect($run)->toMatchArray(['state' => 'match_needed', 'match' => ['kind' => 'reply', 'reason' => 'new_email'], 'outcomes' => [], 'resumes_at' => null]);

    ($this->update)($call, $run, ['command' => $command, 'at' => now()->toIso8601String()]);

    resolve(CurrentWorkspace::class)->set($this->workspace);
    expect($enrollment->refresh()->progressState())->toBe($state)
        ->and(Task::query()->listed()->count())->toBe($tasks);
})->with(['rest', 'mcp', 'chat'])->with([
    'it was about the sequence' => ['contacted', 'contacted', 0],
    'it was not' => ['resumed', 'open', 1],
]);

it('says when a run goes on by itself after an automatic reply, and only then', function (string $surface): void {
    $enrollment = ($this->start)();
    ($this->linked)('thread-renewal');
    ($this->store)(($this->mail)('thread-renewal', EmailDirection::INBOUND, [
        'automatic' => FetchedEmailData::AUTOMATIC_REPLY, 'body' => 'I am out of the office until January 11.',
    ]));
    $call = sequenceSurface($this, $this->owner, $surface);
    $read = fn (): array => $call('ListSequenceRuns', ['enrollment_id' => $enrollment->id]);

    $run = $read();
    expect($run)->toMatchArray(['state' => 'paused', 'match' => null, 'resumes_at' => '2027-01-12T00:00:00+00:00']);

    ($this->update)($call, $run, ['command' => 'resumed', 'at' => '2027-01-06T10:00:00+00:00']);
    $resumed = $read();
    expect([$resumed['state'], $resumed['resumes_at']])->toBe(['waiting', null]);

    ($this->update)($call, $resumed, ['command' => 'paused', 'reason' => 'On holiday', 'request_id' => 'pause-1']);
    $paused = $read();
    expect([$paused['state'], $paused['resumes_at']])->toBe(['paused', null]);

    ($this->update)($call, $paused, ['command' => 'stopped', 'reason' => 'Changed plans', 'request_id' => 'stop-1']);
    $stopped = $read();
    expect([$stopped['state'], $stopped['resumes_at']])->toBe(['stopped', null]);
})->with(['rest', 'mcp', 'chat']);
