<?php

declare(strict_types=1);

use App\Models\People;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Data\SequenceOperation;

mutates(SequenceOperation::class);

beforeEach(sequenceAuthorityFixture());

beforeEach(function (): void {
    ($this->publish)([['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call them'], ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call again', 'gap' => 2]]);
    $this->row = fn (array $extra = []): array => ['sequence_id' => $this->sequence->id, 'source_type' => 'people', 'source_id' => People::factory()->for($this->workspace)->create()->id, ...$extra];
});

it('plans the first step from the start day on every surface and refuses another day than the previewed one', function (string $surface): void {
    $call = sequenceSurface($this, $this->owner, $surface);
    $request = $surface === 'chat' ? [] : ['request_id' => 'enroll-1'];

    $preview = $call('PreviewEnrollment', ['records' => [($this->row)(['starts_on' => '2027-01-09'])]]);
    expect(array_map(static fn (string $date): string => substr($date, 0, 10), array_values($preview['dates'])))->toBe(['2027-01-11', '2027-01-13'])
        ->and($preview['record']['starts_on'])->toBe('2027-01-09');

    $call('EnrollRecords', ['records' => [[...$preview['record'], ...$request]]]);

    $row = DB::table('sequence_enrollments')->join('sequence_runs', 'sequence_runs.id', '=', 'sequence_enrollments.run_id')->sole(['starts_on', 'wake_at']);
    expect($row->starts_on)->toBe('2027-01-09')->and($row->wake_at)->toBe('2027-01-11 09:00:00');

    if ($surface !== 'chat') {
        $other = $call('PreviewEnrollment', ['records' => [($this->row)(['starts_on' => '2027-01-09'])]])['record'];
        expect($call('EnrollRecords', ['records' => [[...$other, 'starts_on' => '2027-01-20', 'request_id' => 'enroll-2']]]))->toMatchArray(['disposition' => 'review', 'reason' => 'changed']);
    }
    $this->assertDatabaseCount('sequence_enrollments', 1);
})->with(['rest', 'mcp', 'chat']);

it('asks which address to use on every surface and starts nobody before one is picked', function (string $surface): void {
    $call = sequenceSurface($this, $this->owner, $surface);
    $person = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['sales@northwind.test', 'alex@northwind.test']]]);
    $enroll = static fn (array $record, string $request, bool $refused = false): array => $call('EnrollRecords',
        ['records' => [[...$record, ...$surface === 'chat' ? [] : ['request_id' => $request]]]], refused: $refused);

    $open = $call('PreviewEnrollment', ['records' => [($this->row)(['source_id' => $person->id])]]);
    expect($open)->toMatchArray(['disposition' => 'review', 'reasons' => ['Choose an address'], 'addresses' => ['sales@northwind.test', 'alex@northwind.test']])
        ->and($open['record'])->not->toHaveKey('address')
        ->and(json_encode($enroll($open['record'], 'enroll-1', $surface === 'chat'), JSON_THROW_ON_ERROR))->toContain($surface === 'chat' ? 'Choose an address' : '"disposition":"review"');
    $this->assertDatabaseCount('sequence_enrollments', 0);

    $picked = $call('PreviewEnrollment', ['records' => [[...$open['record'], 'address' => 'alex@northwind.test']]]);
    expect($picked['disposition'])->toBe('start');
    $enroll($picked['record'], 'enroll-2');
    $this->assertDatabaseHas('sequence_enrollments', ['target_id' => $person->id, 'address' => 'alex@northwind.test']);
})->with(['rest', 'mcp', 'chat']);

it('refuses a start day that is no date', function (string $surface): void {
    $call = sequenceSurface($this, $this->owner, $surface);

    expect($call('PreviewEnrollment', ['records' => [($this->row)(['starts_on' => 'next week'])]]))->toHaveKey('errors.starts_on');
})->with(['rest', 'mcp']);

it('takes at most 25 records in one call outside the app', function (): void {
    $records = array_map(fn (): array => ($this->row)(), range(1, 26));
    $token = $this->owner->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken;
    auth()->forgetGuards();

    $this->withToken($token)->postJson('/api/v1/sequences/preview', ['records' => $records])->assertUnprocessable()->assertJsonValidationErrorFor('records');
    $this->withToken($token)->postJson('/api/v1/sequences/preview', ['records' => array_slice($records, 1)])->assertOk()->assertJsonCount(25, 'data');
    expect($this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'preview-enrollment-tool', 'arguments' => ['records' => $records]]])->json('result.isError'))->toBeTrue();
});
