<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Actions\Company\DeleteCompany;
use App\Actions\Company\UpdateCompany;
use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\User;
use App\Support\ActivityLog\RequestActivityBatch;
use App\Support\CurrentSource;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Tools\Activity\ListActivityTool;

mutates(ListActivityTool::class);
mutates(Company::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($this->user);
});

/*
 * Every test here runs WITHOUT a Filament tenant, on purpose: the agent runs
 * inside a queued job that binds the auth user and nothing else, so a tool
 * leaning on `Filament::getTenant()` returns zero rows in production while
 * passing locally. Never call `Filament::setTenant()` in this file.
 */

/**
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function activityPayload(array $input = []): array
{
    $decoded = json_decode(app(ListActivityTool::class)->handle(new Request($input)), true);

    return is_array($decoded) ? $decoded : [];
}

/**
 * The request boundary between two saves. `RequestActivityBatch` is a scoped
 * binding, so the framework hands the next request or queued job a fresh
 * `batch_uuid`; a test doing both saves in one process has to say so.
 */
function nextActivityRequest(): void
{
    app()->forgetInstance(RequestActivityBatch::class);
}

/**
 * The `batch_uuid` shared by every activity row the given event wrote. Empty
 * when the rows disagree, which is what a broken merge looks like.
 *
 * @return list<string|null>
 */
function activityBatches(string $event): array
{
    return Activity::withoutGlobalScopes()
        ->where('event', $event)
        ->pluck('batch_uuid')
        ->all();
}

it('reports a name change with its old and new value', function (): void {
    $user = $this->user;

    $company = app(CreateCompany::class)->execute($user, ['name' => 'Old Co']);

    nextActivityRequest();

    app(UpdateCompany::class)->execute($user, $company, ['name' => 'New Co']);

    $payload = activityPayload([
        'record_type' => 'company',
        'record_id' => (string) $company->getKey(),
    ]);

    expect($payload['data'])->toHaveCount(2)
        ->and($payload['data'][0]['event'])->toBe('updated')
        ->and($payload['data'][0]['by'])->toBe($user->name)
        ->and($payload['data'][0]['record']['id'])->toBe((string) $company->getKey())
        ->and($payload['data'][0]['record']['name'])->toBe('New Co')
        ->and($payload['data'][0]['changes'])->toBe([
            ['field' => 'Name', 'old' => 'Old Co', 'new' => 'New Co'],
        ])
        ->and($payload['data'][1]['event'])->toBe('created')
        ->and($payload['has_more'])->toBeFalse()
        ->and($payload['next_page'])->toBeNull()
        ->and($payload)->not->toHaveKey('open_url');

    $block = $payload['display_block'];

    expect($block['block'])->toBe('records_table')
        ->and($block['type'])->toBe('activity')
        ->and($block['core'])->toBe('record')
        ->and(array_map(static fn (array $column): string => $column['key'], $block['columns']))
        ->toBe(['when', 'record', 'who', 'what'])
        ->and($block['total'])->toBe(2)
        ->and($block['rows'][0]['url'])->toBe("/r/company/{$company->getKey()}")
        ->and($block['rows'][0]['type'])->toBe('company')
        ->and($block['rows'][0]['cells']['record'])->toBe('New Co')
        ->and($block['rows'][0]['cells']['who'])->toBe($user->name)
        ->and($block['rows'][0]['cells']['what'])->toBe('Name: Old Co → New Co')
        ->and($block['rows'][0]['cells']['when'])->not->toBe('')
        ->and($block['rows'][1]['cells']['what'])->toBe('Created');
});

it('names a change by a deleted account as a former member', function (): void {
    $workspace = $this->user->personalWorkspace();
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => WorkspaceRole::Admin->value]);
    $member->switchWorkspace($workspace);
    $company = app(CreateCompany::class)->execute($this->user, ['name' => 'Old Co']);

    nextActivityRequest();
    $this->actingAs($member);
    app(UpdateCompany::class)->execute($member, $company, ['name' => 'New Co']);
    $member->delete();
    $this->actingAs($this->user);

    $payload = activityPayload(['record_type' => 'company', 'record_id' => (string) $company->getKey()]);

    expect($payload['data'][0]['event'])->toBe('updated')
        ->and($payload['data'][0]['by'])->toBe('Former member');
});

it('never shows another workspace\'s activity', function (): void {
    $intruder = User::factory()->withPersonalWorkspace()->create();
    $owner = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($owner);
    $secret = app(CreateCompany::class)->execute($owner, ['name' => 'Secret Co']);

    nextActivityRequest();

    app(UpdateCompany::class)->execute($owner, $secret, ['name' => 'Secret Renamed']);

    $this->actingAs($intruder);
    app(CreateCompany::class)->execute($intruder, ['name' => 'Own Co']);

    $payload = activityPayload();

    $names = array_map(static fn (array $entry): string => $entry['record']['name'], $payload['data']);

    expect($names)->toBe(['Own Co'])
        ->and(json_encode($payload))->not->toContain('Secret');
});

it('rejects a record id belonging to another workspace', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($owner);
    $secret = app(CreateCompany::class)->execute($owner, ['name' => 'Secret Co']);

    $intruder = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($intruder);

    $payload = activityPayload([
        'record_type' => 'company',
        'record_id' => (string) $secret->getKey(),
    ]);

    expect($payload)->toHaveKey('error')
        ->and($payload['error'])->toContain('not found')
        ->and($payload)->not->toHaveKey('data');
});

it('reads a custom attribute change from the label the writer stored', function (): void {
    $user = $this->user;

    app(CreateCustomAttribute::class)->execute($user, [
        'entity_type' => 'company',
        'name' => 'Lead source',
        'code' => 'lead_source',
        'type' => 'text',
    ]);

    $company = app(CreateCompany::class)->execute($user, ['name' => 'Acme']);

    nextActivityRequest();

    app(UpdateCompany::class)->execute($user, $company, [
        'name' => 'Acme Inc',
        'custom_attributes' => ['lead_source' => 'Referral'],
    ]);

    $payload = activityPayload([
        'record_type' => 'company',
        'record_id' => (string) $company->getKey(),
    ]);

    /** @var list<array{field: string, old: string|null, new: string|null}> $changes */
    $changes = array_merge(...array_column($payload['data'], 'changes'));

    expect($changes)->toContain(['field' => 'Lead source', 'old' => null, 'new' => 'Referral'])
        ->and($changes)->toContain(['field' => 'Name', 'old' => 'Acme', 'new' => 'Acme Inc']);
});

it('collapses one save\'s native and custom-attribute rows into a single entry', function (): void {
    $user = $this->user;

    app(CreateCustomAttribute::class)->execute($user, [
        'entity_type' => 'company',
        'name' => 'Lead source',
        'code' => 'lead_source',
        'type' => 'text',
    ]);

    $company = app(CreateCompany::class)->execute($user, ['name' => 'Acme']);

    nextActivityRequest();

    app(UpdateCompany::class)->execute($user, $company, [
        'name' => 'Acme Inc',
        'custom_attributes' => ['lead_source' => 'Referral'],
    ]);

    // The real writer split this one save across two rows and stamped them with
    // one batch_uuid. Asserted here so a regression in the stamping shows up as
    // itself rather than as a merge that silently stops merging.
    expect(activityBatches('updated'))->toHaveCount(1)
        ->and(activityBatches('custom_attribute_changes'))->toBe(activityBatches('updated'));

    $payload = activityPayload();

    expect(Activity::withoutGlobalScopes()->where('subject_type', 'company')->count())->toBe(3)
        ->and($payload['data'])->toHaveCount(2)
        ->and($payload['data'][0]['event'])->toBe('updated')
        ->and($payload['data'][0]['changes'])->toBe([
            ['field' => 'Name', 'old' => 'Acme', 'new' => 'Acme Inc'],
            ['field' => 'Lead source', 'old' => null, 'new' => 'Referral'],
        ])
        ->and($payload['data'][1]['event'])->toBe('created');
});

it('keeps two records touched by one job as separate entries', function (): void {
    $user = $this->user;

    $first = app(CreateCompany::class)->execute($user, ['name' => 'First Co']);
    $second = app(CreateCompany::class)->execute($user, ['name' => 'Second Co']);

    nextActivityRequest();

    // One request or queued job holds one batch_uuid for every record it saves,
    // so the subject has to be part of the grouping key.
    app(UpdateCompany::class)->execute($user, $first, ['name' => 'First Renamed']);
    app(UpdateCompany::class)->execute($user, $second, ['name' => 'Second Renamed']);

    expect(array_unique(activityBatches('updated')))->toHaveCount(1);

    $payload = activityPayload();

    $updated = array_values(array_filter(
        $payload['data'],
        static fn (array $entry): bool => $entry['event'] === 'updated',
    ));

    expect($updated)->toHaveCount(2)
        ->and(array_column(array_column($updated, 'record'), 'id'))
        ->toEqualCanonicalizing([(string) $first->getKey(), (string) $second->getKey()]);
});

it('reports a deletion, naming the record it soft-deleted', function (): void {
    $user = $this->user;

    $company = app(CreateCompany::class)->execute($user, ['name' => 'Gone Co']);

    nextActivityRequest();

    app(DeleteCompany::class)->execute($user, $company);

    $payload = activityPayload();

    expect($payload['data'][0]['event'])->toBe('deleted')
        ->and($payload['data'][0]['record']['name'])->toBe('Gone Co')
        ->and($payload['display_block']['rows'][0]['cells']['what'])->toBe('Deleted');
});

it('drops activity whose record was force-deleted', function (): void {
    $user = $this->user;

    $kept = app(CreateCompany::class)->execute($user, ['name' => 'Kept Co']);
    $purged = app(CreateCompany::class)->execute($user, ['name' => 'Purged Co']);

    // Nothing cascades activity rows, so a force delete leaves history behind
    // for a record that can no longer be named or opened.
    $purged->forceDelete();

    $payload = activityPayload();

    $names = array_map(static fn (array $entry): string => $entry['record']['name'], $payload['data']);

    expect($names)->toBe(['Kept Co'])
        ->and($payload['display_block']['total'])->toBe(1);
});

it('keeps real history when every recent row points at a purged record', function (): void {
    $user = $this->user;

    $kept = app(CreateCompany::class)->execute($user, ['name' => 'Kept Co']);

    // Enough newer rows to fill the fetch on their own. Dropped after the SQL
    // limit instead of inside it, they would starve the one real entry out of
    // the answer and the assistant would report that nothing had changed.
    for ($i = 0; $i < 50; $i++) {
        app(CreateCompany::class)->execute($user, ['name' => "Purged Co {$i}"])->forceDelete();
    }

    $payload = activityPayload();

    $names = array_map(static fn (array $entry): string => $entry['record']['name'], $payload['data']);

    expect($names)->toBe(['Kept Co'])
        ->and($payload['data'][0]['record']['id'])->toBe((string) $kept->getKey())
        ->and($payload['display_block']['total'])->toBe(1);
});

it('reports the true entry count when the window holds more than one fetch', function (): void {
    $user = $this->user;

    // One request stamps all of these with a single batch_uuid, so they group by
    // subject: 51 records, 51 entries, one more than a fetch can carry.
    for ($i = 0; $i < 51; $i++) {
        app(CreateCompany::class)->execute($user, ['name' => "Co {$i}"]);
    }

    $payload = activityPayload();

    expect($payload['data'])->toHaveCount(50)
        ->and($payload['display_block']['rows'])->toHaveCount(50)
        // The block renders every entry the model received; `total` still
        // reports the true count of 51, one more than a fetch can carry, so the
        // footer can say a row is missing without the table itself lying about
        // what it shows.
        ->and($payload['display_block']['total'])->toBe(51)
        ->and($payload['total'])->toBe(51)
        ->and($payload['showing'])->toBe(count($payload['data']))
        ->and($payload['has_more'])->toBeTrue()
        ->and($payload['next_page'])->toBe(2)
        ->and($payload)->not->toHaveKey('open_url')
        ->and($payload['display_block'])->not->toHaveKey('open_url');
});

it('counts a page in saves, not rows, so multi-row saves are never truncated', function (): void {
    $user = $this->user;

    // Created well outside the default 7-day window so these 30 `created`
    // entries never enter this test's window at all; only what happens next
    // does.
    $this->travelTo(now()->subDays(20));

    $companies = [];

    for ($i = 0; $i < 30; $i++) {
        $companies[] = app(CreateCompany::class)->execute($user, ['name' => "Co {$i}"]);
    }

    $this->travelBack();

    app(CreateCustomAttribute::class)->execute($user, [
        'entity_type' => 'company',
        'name' => 'Lead source',
        'code' => 'lead_source',
        'type' => 'text',
    ]);

    nextActivityRequest();

    // One job touching 30 records, each save writing a native-column row and a
    // custom-attribute row that collapse into one entry per company -- the shape a
    // real bulk update produces, unlike the single-row-per-entry shape the
    // over-fetch test above uses.
    foreach ($companies as $i => $company) {
        app(UpdateCompany::class)->execute($user, $company, [
            'name' => "Co {$i} Updated",
            'custom_attributes' => ['lead_source' => 'Referral'],
        ]);
    }

    $payload = activityPayload();

    // 60 rows (2 per save) collapse to 30 entries, and a page is ENTRY_LIMIT
    // SAVES, not rows, so all 30 fit. Paging by row capped this at the 25 saves
    // whose 50 rows fitted the budget and silently dropped the other 5, which is
    // the truncation `showing` could never describe: it read 25 and looked
    // complete. `total` and `showing` now agree whenever a window fits one page.
    expect($payload['data'])->toHaveCount(30)
        ->and($payload['showing'])->toBe(30)
        ->and($payload['total'])->toBe(30)
        ->and($payload['has_more'])->toBeFalse();
});

it('ignores activity older than the requested window', function (): void {
    $user = $this->user;

    $this->travelTo(now()->subDays(20));
    app(CreateCompany::class)->execute($user, ['name' => 'Ancient Co']);
    $this->travelBack();

    expect(activityPayload(['days' => 7])['data'])->toBe([])
        ->and(activityPayload(['days' => 30])['data'])->toHaveCount(1);
});

it('renders no table when nothing changed in the window', function (): void {
    $user = $this->user;

    $payload = activityPayload();

    expect($payload['data'])->toBe([])
        ->and($payload['total'])->toBe(0)
        ->and($payload['showing'])->toBe(0)
        ->and($payload)->not->toHaveKey('display_block');
});

it('keeps a save whole instead of splitting it across the page boundary', function (): void {
    $user = $this->user;

    app(CreateCustomAttribute::class)->execute($user, [
        'entity_type' => 'company',
        'name' => 'Lead source',
        'code' => 'lead_source',
        'type' => 'text',
    ]);

    $company = app(CreateCompany::class)->execute($user, ['name' => 'Acme']);

    // The two-row save goes FIRST so that, newest-first, its rows sit either side
    // of the ENTRY_LIMIT boundary: exactly where row paging used to tear it in half.
    nextActivityRequest();
    app(UpdateCompany::class)->execute($user, $company, [
        'name' => 'Acme Inc',
        'custom_attributes' => ['lead_source' => 'Referral'],
    ]);

    foreach (range(1, 49) as $n) {
        nextActivityRequest();
        app(CreateCompany::class)->execute($user, ['name' => "Filler {$n}"]);
    }

    $first = activityPayload(['days' => 30]);
    $second = activityPayload(['days' => 30, 'page' => 2]);

    $acme = collect([...$first['data'], ...$second['data']])
        ->filter(fn (array $e): bool => $e['record']['id'] === (string) $company->getKey())
        ->values();

    // The update wrote a native-column row and a custom-attribute row. Row paging put
    // them on either side of the boundary, so the save surfaced twice, once as
    // `updated` carrying only Name and once as `custom_attribute_changes` carrying only
    // Lead source. One save is one entry, whichever page it lands on.
    $updates = $acme->where('event', 'updated')->values();

    expect($updates)->toHaveCount(1)
        ->and(array_column($updates[0]['changes'], 'field'))->toContain('Name')
        ->and(array_column($updates[0]['changes'], 'field'))->toContain('Lead source')
        ->and($acme->where('event', 'custom_attribute_changes'))->toBeEmpty();
});

it('returns a second page of activity entries', function (): void {
    // ENTRY_LIMIT is 50 and entries are grouped per save, so 55 separate
    // requests produce more than one page.
    foreach (range(1, 55) as $n) {
        nextActivityRequest();
        resolve(CreateCompany::class)->execute($this->user, ['name' => "Paged Co {$n}"]);
    }

    $first = activityPayload(['days' => 30]);

    expect($first['has_more'])->toBeTrue()
        ->and($first['next_page'])->toBe(2);

    $second = activityPayload(['days' => 30, 'page' => 2]);

    expect($second['data'])->not->toBeEmpty()
        ->and($second['data'])->not->toEqual($first['data'])
        ->and($second['next_page'])->toBeNull();
});

it('refuses the workspace-wide feed to a member without activity access, but still reads one record', function (): void {
    $company = resolve(CreateCompany::class)->execute($this->user, ['name' => 'Acme']);

    $member = User::factory()->create();
    $this->user->currentWorkspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->user->currentWorkspace);
    $this->actingAs($member->fresh());

    expect(activityPayload())->toHaveKey('error')
        ->and(activityPayload(['record_type' => 'company']))->toHaveKey('error')
        ->and(activityPayload(['record_type' => 'company', 'record_id' => (string) $company->getKey()]))->not->toHaveKey('error');
});

it('names the channel of each change, and none for a row that predates it', function (): void {
    $user = $this->user;

    $company = app(CreateCompany::class)->execute($user, ['name' => 'Old Co']);

    nextActivityRequest();

    CurrentSource::during(CreationSource::API, fn (): Company => app(UpdateCompany::class)->execute($user, $company, ['name' => 'New Co']));

    $payload = activityPayload(['record_type' => 'company', 'record_id' => (string) $company->getKey()]);

    expect(array_column($payload['data'], 'source'))->toBe(['api', 'web']);

    Activity::withoutGlobalScopes()->where('subject_id', $company->getKey())->update(['properties' => '{}']);

    $legacy = activityPayload(['record_type' => 'company', 'record_id' => (string) $company->getKey()]);

    expect(array_column($legacy['data'], 'source'))->toBe([null, null]);
});

it('names every known channel and null in its description', function (): void {
    $description = app(ListActivityTool::class)->description();

    foreach (CreationSource::values() as $value) {
        expect($description)->toContain($value);
    }

    expect($description)->toContain('null');
});

it('serves an empty page for a page number no activity list can reach', function (mixed $page): void {
    app(CreateCompany::class)->execute($this->user, ['name' => 'Acme']);

    $payload = activityPayload(['page' => $page]);

    expect($payload['data'])->toBe([])
        ->and($payload['total'])->toBeGreaterThan(0);
})->with([
    'the largest integer' => [PHP_INT_MAX],
    'a float past the integer range' => [1.0e30],
]);

it('hands the model an excerpt of a long rich text change, not the whole body', function (): void {
    $company = app(CreateCompany::class)->execute($this->user, ['name' => 'Acme']);
    $body = '<p>'.str_repeat('a renewal note that keeps going. ', 200).'</p><p>closing words</p>';

    Activity::withoutGlobalScopes()->create([
        'log_name' => 'crm',
        'description' => 'custom_attribute_changes',
        'event' => 'custom_attribute_changes',
        'subject_type' => $company->getMorphClass(),
        'subject_id' => $company->getKey(),
        'causer_type' => 'user',
        'causer_id' => $this->user->getKey(),
        'workspace_id' => $company->workspace_id,
        'attribute_changes' => ['attributes' => ['name' => str_repeat('n', 600)], 'old' => ['name' => 'Acme']],
        'properties' => ['custom_attribute_changes' => [[
            'code' => 'description',
            'label' => 'Description',
            'type' => 'rich-editor',
            'old' => ['value' => '<p>Draft</p>', 'label' => '<p>Draft</p>'],
            'new' => ['value' => $body, 'label' => $body],
        ]]],
    ]);

    $payload = activityPayload([
        'record_type' => 'company',
        'record_id' => (string) $company->getKey(),
    ]);

    $changes = collect(array_merge(...array_column($payload['data'], 'changes')));
    $change = $changes->firstWhere('field', 'Description');

    expect($change['old'])->toBe('Draft')
        ->and($changes->firstWhere('field', 'Name')['new'])->toEndWith('(shortened)')
        ->and($change['new'])->toStartWith('a renewal note')
        ->and($change['new'])->toEndWith('(shortened)')
        ->and(mb_strlen((string) $change['new']))->toBeLessThan(600);
});
