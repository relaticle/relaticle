<?php

declare(strict_types=1);

use App\Actions\Favorites\AddFavoriteRecord;
use App\Enums\WorkspaceRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Sequences\Actions\ArchiveSequence;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\SequencesQuery;

mutates(HandleSequence::class, SequencesQuery::class);

beforeEach(function (): void {
    sequenceAuthorityFixture()->call($this);
    $this->names = static fn (string $answer): array => collect(['Renewal follow-up', 'After the fair', 'Never published', 'Old price list'])
        ->filter(static fn (string $name): bool => str_contains($answer, $name))->sortBy(static fn (string $name): int => (int) strpos($answer, $name))->values()->all();
    $this->change = fn (string $command, array $extra = []): array => ['records' => [[
        'sequence_id' => $this->sequence->id, 'revision' => $this->sequence->refresh()->revision, 'request_id' => 'change-'.$command, 'command' => $command, ...$extra,
    ]]];
    $this->state = fn (string $id): array => Sequence::query()->withoutGlobalScopes()->findOrFail($id)->only(['name', 'enabled', 'published_version_id']);
});

it('duplicates, archives, restores and deletes a sequence', function (string $surface, array $cards): void {
    $run = ($this->ready)();
    $call = sequenceSurface($this, $this->owner, $surface);

    $copy = $call('ManageSequences', ($this->change)('duplicated'), $cards['duplicated'])['id'];
    expect(($this->state)($copy))->toBe(['name' => 'Copy of Renewal follow-up', 'enabled' => false, 'published_version_id' => null]);

    $call('ManageSequences', ($this->change)('archived', ['stop_runs' => true]), $cards['archived']);
    expect($this->sequence->refresh()->status())->toBe('archived')
        ->and(DB::table('sequence_runs')->where('id', $run->run_id)->value('state'))->toBe('stopped');

    $call('ManageSequences', ($this->change)('restored'), $cards['restored']);
    expect($this->sequence->refresh()->status())->toBe('off');

    $this->sequence = Sequence::query()->withoutGlobalScopes()->findOrFail($copy);
    $call('ManageSequences', ($this->change)('deleted'), $cards['deleted']);
    expect(Sequence::query()->withoutGlobalScopes()->pluck('name')->all())->toBe(['Renewal follow-up']);
})->with([
    'rest' => ['rest', array_fill_keys(['duplicated', 'archived', 'restored', 'deleted'], [])],
    'mcp' => ['mcp', array_fill_keys(['duplicated', 'archived', 'restored', 'deleted'], [])],
    'rela' => ['chat', [
        'duplicated' => ['Duplicate sequence', 'Copy of Renewal follow-up'], 'archived' => ['Archive sequence', '1 person is stopped'],
        'restored' => ['Restore sequence'], 'deleted' => ['Delete sequence'],
    ]],
]);

it('lets the people in an archived sequence go on unless it is told to stop them', function (string $surface): void {
    $run = ($this->ready)();
    $call = sequenceSurface($this, $this->owner, $surface);

    $call('ManageSequences', ($this->change)('archived'), $surface === 'chat' ? ['1 person goes on with the steps'] : []);

    expect($this->sequence->refresh()->status())->toBe('archived')
        ->and(DB::table('sequence_runs')->where('id', $run->run_id)->value('state'))->toBe('waiting');
})->with(['rest', 'mcp', 'chat']);

it('refuses a change to a sequence that changed, was published or is only shared for viewing', function (string $surface): void {
    ($this->publish)();
    $member = ($this->member)(WorkspaceRole::Admin, 'Adam Admin');
    $call = sequenceReads($this, $this->owner, $surface);
    $stale = ($this->change)('archived');
    $stale['records'][0]['revision']--;

    expect($call('ManageSequences', $stale))->toContain('"error"')
        ->and($call('ManageSequences', ($this->change)('deleted')))->toContain('This sequence was published before');

    $this->workspace->users()->updateExistingPivot($member->id, ['role' => WorkspaceRole::Member->value]);
    $this->sequence->update(['access' => SequenceAccess::View]);
    ($this->as)($member->refresh());
    $call = sequenceReads($this, $member, $surface);

    expect($call('ManageSequences', ($this->change)('archived')))->toContain(__('sequences::work.denied'));

    $this->sequence->update(['access' => SequenceAccess::None]);

    expect($call('ManageSequences', ($this->change)('duplicated')))->toContain('"error"')->not->toContain('Renewal follow-up')
        ->and(Sequence::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($this->sequence->refresh()->status())->toBe('on');
})->with(['rest', 'mcp', 'rela']);

it('returns the copy of an earlier request instead of making another', function (string $surface): void {
    ($this->publish)();
    $call = sequenceSurface($this, $this->owner, $surface);

    $first = $call('ManageSequences', ($this->change)('duplicated'));

    expect($call('ManageSequences', ($this->change)('duplicated'))['id'])->toBe($first['id'])
        ->and(Sequence::query()->withoutGlobalScopes()->count())->toBe(2);
})->with(['rest', 'mcp']);

it('needs a token that may delete', function (): void {
    ($this->publish)();
    ($this->agent)(['read', 'create', 'update']);

    $this->postJson('/api/v1/sequences/manage', ($this->change)('archived'))->assertForbidden();
    expect($this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'manage-sequences-tool', 'arguments' => ($this->change)('archived')]])->getContent())
        ->toContain('Invalid ability provided')
        ->and($this->sequence->refresh()->status())->toBe('on');
});

it('filters and sorts the list', function (string $surface): void {
    ($this->ready)();
    $author = ($this->member)(WorkspaceRole::Member, 'Ada Author');
    $save = resolve(SaveSequence::class);
    $this->travel(1)->minutes();
    $draft = $save->execute($author, null, ['name' => 'Never published'], 0);
    $this->travel(1)->minutes();
    $old = $save->execute($this->owner, null, ['name' => 'Old price list'], 0);
    resolve(ArchiveSequence::class)->execute($this->owner, $old, false);
    $renewal = $this->sequence;
    $this->travel(1)->minutes();
    ($this->publish)();
    $this->sequence->update(['name' => 'After the fair', 'enabled' => false]);
    resolve(AddFavoriteRecord::class)->execute($this->owner, $renewal);
    $call = sequenceReads($this, $this->owner, $surface);
    $list = fn (array $input): array => ($this->names)($call('ListSequences', [...$input, ...($surface === 'rela' ? ['lookup' => true] : [])]));

    expect($list([]))->toBe(['Renewal follow-up', 'Never published', 'After the fair'])
        ->and($list(['status' => 'draft']))->toBe(['Never published'])
        ->and($list(['status' => 'on']))->toBe(['Renewal follow-up'])
        ->and($list(['status' => 'off']))->toBe(['After the fair'])
        ->and($list(['status' => 'archived']))->toBe(['Old price list'])
        ->and($list(['author_id' => $draft->author_id]))->toBe(['Never published'])
        ->and($list(['favorite' => 1]))->toBe(['Renewal follow-up'])
        ->and($list(['favorite' => 0]))->toBe(['Never published', 'After the fair'])
        ->and($list(['sort' => 'name']))->toBe(['After the fair', 'Never published', 'Renewal follow-up'])
        ->and($list(['sort' => 'created_at', 'direction' => 'desc']))->toBe(['After the fair', 'Never published', 'Renewal follow-up'])
        ->and($list(['sort' => 'in_progress', 'direction' => 'desc'])[0])->toBe('Renewal follow-up');

    $this->travel(1)->day();
    DB::table('sequence_run_events')->insert([
        'id' => (string) Str::ulid(), 'workspace_id' => $this->workspace->id, 'run_id' => DB::table('sequence_runs')->value('id'),
        'event_key' => 'note', 'source' => 'web', 'reason' => 'resumed', 'occurred_at' => now(),
    ]);

    expect($list(['sort' => 'last_activity', 'direction' => 'desc']))->toBe(['Renewal follow-up', 'After the fair', 'Never published'])
        ->and($call('ListSequences', ['status' => 'on']))->toContain('"in_progress":1');
})->with(['rest', 'mcp', 'rela']);
