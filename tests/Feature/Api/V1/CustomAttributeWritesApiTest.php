<?php

declare(strict_types=1);

use App\Enums\MediaCollection;
use App\Filament\RichEditor\ChecklistPlugin;
use App\Http\Requests\Api\V1\BaseCrmEntityRequest;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\ChecklistHtml;
use App\Support\CurrentWorkspace;
use App\Support\Media\MediaLookup;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Helpers\RecordFieldFixture;

mutates(BaseCrmEntityRequest::class, ChecklistHtml::class, MediaLookup::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
    $this->status = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'status')
        ->firstOrFail();
    resolve(CurrentWorkspace::class)->set($this->workspace);
    Sanctum::actingAs($this->user, ['*']);
});

it('stores a task with a select value given as a label', function (): void {
    $this->postJson('/api/v1/tasks', ['title' => 'Rest label', 'custom_attributes' => ['status' => 'Done']])
        ->assertCreated()
        ->assertJsonPath('data.attributes.custom_attributes.status.label', 'Done');
});

it('refuses the retired custom_fields key and names custom_attributes', function (): void {
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);

    $this->postJson('/api/v1/tasks', ['title' => 'Old key', 'custom_fields' => ['status' => 'Done']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['custom_fields' => 'custom_attributes']);

    $this->patchJson("/api/v1/tasks/{$task->getKey()}", ['custom_fields' => ['status' => 'Done']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['custom_fields']);

    expect(Task::query()->where('title', 'Old key')->exists())->toBeFalse();
});

it('returns 422 with the field key for an unknown label', function (): void {
    $this->postJson('/api/v1/tasks', ['title' => 'Rest bad', 'custom_attributes' => ['status' => 'Blocked']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['custom_attributes.status']);
});

it('updates a task select value by label', function (): void {
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);

    $this->patchJson("/api/v1/tasks/{$task->getKey()}", ['custom_attributes' => ['status' => 'in progress']])
        ->assertOk()
        ->assertJsonPath('data.attributes.custom_attributes.status.label', 'In progress');
});

it('refuses more emails than the attribute holds', function (): void {
    $emails = array_map(fn (int $n): string => "p{$n}@example.test", range(1, 6));

    $this->postJson('/api/v1/people', ['name' => 'Six emails', 'custom_attributes' => ['emails' => $emails]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['custom_attributes.emails']);

    $this->postJson('/api/v1/people', ['name' => 'Five emails', 'custom_attributes' => ['emails' => array_slice($emails, 0, 5)]])
        ->assertCreated();
});

it('stores list values without the NUL characters sent in them', function (string $type, array $sent, array $stored): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Listed',
        'code' => 'listed',
        'type' => $type,
        'system_defined' => false,
        'active' => true,
    ]);

    $this->postJson('/api/v1/companies', ['name' => 'Brightwave', 'custom_attributes' => ['listed' => $sent]])
        ->assertCreated();

    expect(CustomAttributeValue::query()->withoutGlobalScopes()->where('custom_attribute_id', $field->getKey())->sole()->json_value->all())
        ->toBe($stored);
})->with([
    'tags' => ['tags-input', ["v\0ip", 'vip'], ['vip']],
    'links' => ['link', ["brightwave.io/a\0b"], ['brightwave.io/ab']],
]);

it('refuses a unique value that another record holds without its NUL character', function (): void {
    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Listed',
        'code' => 'listed',
        'type' => 'link',
        'system_defined' => false,
        'active' => true,
        'settings' => new CustomAttributeSettingsData(unique_per_entity_type: true),
    ]);

    $this->postJson('/api/v1/companies', ['name' => 'Brightwave', 'custom_attributes' => ['listed' => ['brightwave.io/ab']]])
        ->assertCreated();

    $this->postJson('/api/v1/companies', ['name' => 'Copy', 'custom_attributes' => ['listed' => ["brightwave.io/a\0b"]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['custom_attributes.listed']);
});

it('validates a value against this workspace field when another workspace shares its code', function (): void {
    $other = User::factory()->withPersonalWorkspace()->create();

    foreach ([[$this->workspace, 'text'], [$other->personalWorkspace(), 'number']] as [$workspace, $type]) {
        CustomAttribute::factory()->create([
            'tenant_id' => $workspace->getKey(),
            'entity_type' => 'task',
            'name' => 'Budget',
            'code' => 'budget',
            'type' => $type,
            'system_defined' => false,
            'active' => true,
        ]);
    }

    $this->postJson('/api/v1/tasks', ['title' => 'Shared code', 'custom_attributes' => ['budget' => 'twelve']])
        ->assertCreated()
        ->assertJsonPath('data.attributes.custom_attributes.budget', 'twelve');
});

it('stores markdown note bodies as html', function (): void {
    $this->postJson('/api/v1/notes', ['title' => 'Md note', 'custom_attributes' => ['body' => '**bold**']])
        ->assertCreated()
        ->assertJsonPath('data.attributes.custom_attributes.body', fn (string $body): bool => str_contains($body, '<strong>bold</strong>'));
});

it('stores markdown checklist items in a task description as a checklist', function (): void {
    $response = $this->postJson('/api/v1/tasks', [
        'title' => 'Checklist',
        'custom_attributes' => ['description' => "- [ ] Call **Bob**\n- [x] Send quote\n- [X] Book room\n  - [ ] Pick a date\n- Agenda"],
    ])->assertCreated();

    $stored = $response->json('data.attributes.custom_attributes.description');

    expect(substr_count($stored, 'data-type="taskList"'))->toBe(1)
        ->and(substr_count($stored, 'data-type="taskItem"'))->toBe(5)
        ->and(substr_count($stored, 'data-checked="true"'))->toBe(2)
        ->and($stored)->toContain('<strong>Bob</strong>')
        ->toContain('<div><p>Book room</p></div>')
        ->toContain('Pick a date')
        ->toContain('Agenda')
        ->not->toContain('[ ]')
        ->not->toContain('[x]')
        ->not->toContain('[X]')
        ->and(preg_match('/<li[^>]*>(?:(?!<\/li>).)*<ul/s', $stored))->toBe(0);
});

it('keeps markdown checklist syntax in a fenced code block as code', function (): void {
    $stored = $this->postJson('/api/v1/tasks', [
        'title' => 'Fence',
        'custom_attributes' => ['description' => "```\n- [ ] not a task\n```"],
    ])->assertCreated()->json('data.attributes.custom_attributes.description');

    expect($stored)->toContain('<code')
        ->not->toContain('taskList')
        ->and(html_entity_decode(strip_tags($stored)))->toContain('[ ] not a task');
});

it('keeps numbered markdown items in a task description as a numbered list', function (): void {
    $stored = $this->postJson('/api/v1/tasks', [
        'title' => 'Numbered',
        'custom_attributes' => ['description' => "1. [ ] Draft the brief\n2. [x] Book the room"],
    ])->assertCreated()->json('data.attributes.custom_attributes.description');

    expect($stored)->toContain('<ol>')
        ->toContain('[ ] Draft the brief')
        ->not->toContain('data-type="taskList"');
});

it('keeps markdown checklist items in a note as bullets', function (): void {
    $stored = $this->postJson('/api/v1/notes', [
        'title' => 'Bullets',
        'custom_attributes' => ['body' => '- [ ] Call Bob'],
    ])->assertCreated()->json('data.attributes.custom_attributes.body');

    expect($stored)->not->toContain('taskList')
        ->toContain('<li>')
        ->toContain('[ ] Call Bob');
});

it('repairs a malformed checklist item sent as html', function (): void {
    $stored = $this->postJson('/api/v1/tasks', [
        'title' => 'Malformed',
        'custom_attributes' => ['description' => '<ul data-type="taskList"><li data-type="taskItem" data-checked="true">Call Bob<ul data-type="taskList"><li data-type="taskItem" data-checked="false"><p>Sub</p></li></ul></li></ul>'],
    ])->assertCreated()->json('data.attributes.custom_attributes.description');

    expect(substr_count($stored, 'data-type="taskItem"'))->toBe(2)
        ->and($stored)->toContain('<div><p>Call Bob</p></div>')
        ->toContain('<div><p>Sub</p></div>')
        ->and(substr_count($stored, 'data-checked="true"'))->toBe(1)
        ->and(substr_count($stored, 'data-checked="false"'))->toBe(1)
        ->and(preg_match('/<li[^>]*>(?:(?!<\/li>).)*<ul/s', $stored))->toBe(0);
});

it('keeps the label text and a stray paragraph of a checklist sent as html', function (): void {
    $stored = $this->postJson('/api/v1/tasks', [
        'title' => 'Label',
        'custom_attributes' => ['description' => '<ul data-type="taskList"><p>Intro</p><li data-type="taskItem" data-checked="true"><label><input type="checkbox" checked> Call Bob</label></li></ul>'],
    ])->assertCreated()->json('data.attributes.custom_attributes.description');

    expect(substr_count($stored, 'data-type="taskItem"'))->toBe(2)
        ->and($stored)->toContain('<div><p>Intro</p></div>')
        ->toContain('<div><p>Call Bob</p></div>')
        ->and(substr_count($stored, 'data-checked="true"'))->toBe(1);
});

it('flattens block content inside a checklist item into plain paragraphs', function (string $description, array $words): void {
    $stored = $this->postJson('/api/v1/tasks', [
        'title' => 'Blocks',
        'custom_attributes' => ['description' => $description],
    ])->assertCreated()->json('data.attributes.custom_attributes.description');

    expect(substr_count($stored, 'data-type="taskItem"'))->toBe(1)
        ->and($stored)->not->toContain('<p></p>')
        ->not->toContain('<p><p>')
        ->not->toContain('<p><tbody')
        ->not->toContain('<hr')
        ->and(preg_match('/<li[^>]*>(?:(?!<\/li>).)*<(?:ul|ol)/s', $stored))->toBe(0);

    foreach ($words as $word) {
        expect($stored)->toContain($word);
    }
})->with([
    'blockquote' => ["- [ ] Call\n  > quote", ['<p>Call</p>', '<p>quote</p>']],
    'list in a blockquote' => ["- [ ] Call\n  > - [x] inner", ['<p>Call</p>', 'inner']],
    'table' => ['<ul data-type="taskList"><li data-type="taskItem" data-checked="false"><table><tr><td>a</td><td>b</td></tr></table></li></ul>', ['<p>a</p>', '<p>b</p>']],
    'horizontal rule' => ["- [ ] a\n\n  ***", ['<p>a</p>']],
]);

it('keeps a bullet whose marker follows a code span', function (): void {
    $stored = $this->postJson('/api/v1/tasks', [
        'title' => 'Mid marker',
        'custom_attributes' => ['description' => '- `npm` [ ] run'],
    ])->assertCreated()->json('data.attributes.custom_attributes.description');

    expect($stored)->not->toContain('taskList')
        ->toContain('<code>npm</code> [ ] run');
});

it('stores a well-formed checklist sent as html byte for byte', function (): void {
    $html = '<ul data-type="taskList"><li data-checked="true" data-type="taskItem"><label><input type="checkbox" checked="checked"><span></span></label><div><p>Call Bob</p></div></li><li data-checked="false" data-type="taskItem"><label><input type="checkbox"><span></span></label><div><p>Send quote</p></div></li></ul>';

    $stored = $this->postJson('/api/v1/tasks', [
        'title' => 'Exact',
        'custom_attributes' => ['description' => $html],
    ])->assertCreated()->json('data.attributes.custom_attributes.description');

    expect($stored)->toBe($html);
});

it('stores an agent checklist exactly as the task editor renders it', function (): void {
    $stored = $this->postJson('/api/v1/tasks', [
        'title' => 'Same shape',
        'custom_attributes' => ['description' => "- [ ] Call **Bob**\n- [x] Read [the docs](https://relaticle.com/docs)\n  - [ ] nested"],
    ])->assertCreated()->json('data.attributes.custom_attributes.description');

    $panelShape = RichContentRenderer::make($stored)->plugins([ChecklistPlugin::make()])->toUnsafeHtml();

    expect(trim($stored))->toBe($panelShape);
});

it('drops scripts and event handlers inside a checklist item', function (): void {
    $stored = $this->postJson('/api/v1/tasks', [
        'title' => 'Hostile',
        'custom_attributes' => ['description' => '<ul data-type="taskList"><li data-type="taskItem" data-checked="false"><p>Call <img src="x" onerror="alert(1)"> <a href="javascript:alert(1)">Bob</a><script>alert(2)</script></p></li></ul>'],
    ])->assertCreated()->json('data.attributes.custom_attributes.description');

    expect($stored)->not->toContain('onerror')
        ->not->toContain('<script')
        ->not->toContain('javascript:')
        ->toContain('Call')
        ->toContain('Bob');
});

it('drops scripts and event handlers from a note body sent as html', function (): void {
    $stored = $this->postJson('/api/v1/notes', [
        'title' => 'Hostile note',
        'custom_attributes' => ['body' => '<p>Call <img src="x" onerror="alert(1)"> <a href="javascript:alert(3)">Bob</a></p><script>alert(2)</script><svg onload="alert(4)"></svg><iframe src="https://evil.test"></iframe>'],
    ])->assertCreated()->json('data.attributes.custom_attributes.body');

    expect($stored)->not->toContain('onerror')
        ->not->toContain('<script')
        ->not->toContain('javascript:')
        ->not->toContain('onload')
        ->not->toContain('<iframe')
        ->toContain('Call')
        ->toContain('Bob');
});

it('keeps every editor block of a note body sent as html', function (): void {
    $html = '<h2>Plan</h2><blockquote><p>Quote</p></blockquote><ul><li><p>Bullet</p></li></ul><ol><li><p>Step</p></li></ol><pre><code>code</code></pre><table><tbody><tr><td><p>Cell</p></td></tr></tbody></table><details><summary>Toggle</summary><div data-type="detailsContent"><p>Hidden</p></div></details><hr><p><a href="https://relaticle.com">link</a> <strong>bold</strong></p>';

    $stored = $this->postJson('/api/v1/notes', [
        'title' => 'Blocks',
        'custom_attributes' => ['body' => $html],
    ])->assertCreated()->json('data.attributes.custom_attributes.body');

    foreach (['<h2>Plan</h2>', '<blockquote>', '<ol>', '<pre>', '<table', '<details', '<summary>Toggle</summary>', '<div data-type="detailsContent"><p>Hidden</p></div>', '<hr>', 'href="https://relaticle.com"', '<strong>bold</strong>'] as $fragment) {
        expect($stored)->toContain($fragment);
    }
});

it('returns a record field as id and name pairs for an own-workspace company', function (): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');
    $company = Company::factory()->create(['workspace_id' => $this->workspace->getKey(), 'name' => 'Globex']);
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    $task->saveCustomAttributeValue($field, [$company->getKey()]);

    $this->getJson("/api/v1/tasks/{$task->getKey()}")
        ->assertOk()
        ->assertJsonPath('data.attributes.custom_attributes.related_company.0.id', $company->getKey())
        ->assertJsonPath('data.attributes.custom_attributes.related_company.0.name', 'Globex');
});

it('accepts an option label on create and update for every CRM endpoint', function (string $entityType, string $endpoint, string $titleKey): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => $entityType,
        'code' => 'tier',
        'name' => 'Tier',
        'type' => 'select',
        'sort_order' => 97,
        'active' => true,
        'system_defined' => false,
    ]);

    $gold = CustomAttributeOption::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'name' => 'Gold',
        'sort_order' => 1,
    ]);
    CustomAttributeOption::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'custom_attribute_id' => $field->getKey(),
        'name' => 'Silver',
        'sort_order' => 2,
    ]);

    $created = $this->postJson("/api/v1/{$endpoint}", [
        $titleKey => 'Agent write probe',
        'custom_attributes' => ['tier' => 'gold'],
    ])
        ->assertCreated()
        ->assertJsonPath('data.attributes.custom_attributes.tier.id', (string) $gold->getKey())
        ->assertJsonPath('data.attributes.custom_attributes.tier.label', 'Gold');

    $this->patchJson("/api/v1/{$endpoint}/{$created->json('data.id')}", [
        'custom_attributes' => ['tier' => 'Silver'],
    ])
        ->assertOk()
        ->assertJsonPath('data.attributes.custom_attributes.tier.label', 'Silver');
})->with([
    'companies' => ['company', 'companies', 'name'],
    'people' => ['people', 'people', 'name'],
    'opportunities' => ['opportunity', 'opportunities', 'name'],
    'tasks' => ['task', 'tasks', 'title'],
    'notes' => ['note', 'notes', 'title'],
]);

it('resolves record names with a constant number of lookups, not one per row', function (): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 92,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');

    $link = fn (int $count): mixed => resolve(CurrentWorkspace::class)->within($this->workspace, fn (): mixed => Company::factory()->count($count)->create(['workspace_id' => $this->workspace->getKey()])
        ->each(fn (Company $company) => Task::factory()
            ->create(['workspace_id' => $this->workspace->getKey()])
            ->saveCustomAttributeValue($field, [$company->getKey()])));

    $listLookups = function () use (&$response): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->getJson('/api/v1/tasks?per_page=50')->assertOk();
        $count = collect(DB::getQueryLog())->filter(
            fn (array $query): bool => str_contains($query['query'], 'from "companies"'),
        )->count();
        DB::disableQueryLog();

        return $count;
    };

    $link(3);
    $small = $listLookups();

    $link(9);
    $large = $listLookups();

    $names = collect($response->json('data'))
        ->pluck('attributes.custom_attributes.related_company')
        ->filter()
        ->flatten(1)
        ->pluck('name')
        ->filter();

    expect($names)->toHaveCount(12)
        ->and($large)->toBe($small);
});

it('lists records and their includes after a field holding a value is deactivated', function (): void {
    $fields = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->whereIn('code', ['phone_number', 'job_title'])
        ->get()
        ->keyBy('code');
    $person = People::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    $person->saveCustomAttributeValue($fields['phone_number'], ['+14155550100']);
    $person->saveCustomAttributeValue($fields['job_title'], 'Buyer');
    Opportunity::factory()->create(['workspace_id' => $this->workspace->getKey(), 'contact_id' => $person->getKey()]);

    $fields['phone_number']->update(['active' => false]);

    $this->getJson('/api/v1/people')
        ->assertOk()
        ->assertJsonPath('data.0.attributes.custom_attributes.job_title', 'Buyer')
        ->assertJsonMissingPath('data.0.attributes.custom_attributes.phone_number');

    $this->getJson('/api/v1/opportunities?include=contact')
        ->assertOk()
        ->assertJsonPath('included.0.attributes.custom_attributes.job_title', 'Buyer')
        ->assertJsonMissingPath('included.0.attributes.custom_attributes.phone_number');
});

describe('rich editor images over rest', function (): void {
    beforeEach(function (): void {
        Storage::fake('local');
        $this->body = CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->workspace->getKey())
            ->where('entity_type', 'note')
            ->where('code', 'body')
            ->firstOrFail();
    });

    it('rewrites image sources from the media row on read', function (): void {
        $this->freezeTime();

        $media = $this->workspace->addMediaFromString(onePixelPng())->usingFileName('a.png')
            ->withAttributes(['workspace_id' => $this->workspace->getKey()])
            ->toMediaCollection(MediaCollection::PendingUploads->value);

        $id = $this->postJson('/api/v1/notes', ['title' => 'Rest image', 'custom_attributes' => ['body' => "<p><img src=\"stale\" alt=\"a\" data-id=\"{$media->uuid}\"></p>"]])
            ->assertCreated()
            ->json('data.id');

        $this->getJson("/api/v1/notes/{$id}")
            ->assertOk()
            ->assertJsonPath('data.attributes.custom_attributes.body', '<p><img alt="a" data-id="'.$media->uuid.'" src="'.e($media->refresh()->getUrl()).'"></p>');
    });

    it('lists notes with images through one media query per workspace', function (): void {
        foreach (range(1, 3) as $index) {
            $media = $this->workspace->addMediaFromString(onePixelPng())->usingFileName("{$index}.png")
                ->withAttributes(['workspace_id' => $this->workspace->getKey()])
                ->toMediaCollection(MediaCollection::PendingUploads->value);
            $this->postJson('/api/v1/notes', ['title' => "Listed {$index}", 'custom_attributes' => ['body' => "<p><img src=\"stale\" data-id=\"{$media->uuid}\"></p>"]])
                ->assertCreated();
        }

        app()->forgetScopedInstances();
        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->getJson('/api/v1/notes')->assertOk();

        $mediaQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'from "media"'));

        expect($mediaQueries)->toHaveCount(1)
            ->and($response->json('data'))->toHaveCount(3)
            ->and(collect($response->json('data'))->pluck('attributes.custom_attributes.body')->implode(''))->not->toContain('stale');
    });

    it('keeps an image when its html attributes use single quotes', function (bool $uppercase): void {
        $media = $this->workspace->addMediaFromString(onePixelPng())->usingFileName('a.png')
            ->withAttributes(['workspace_id' => $this->workspace->getKey()])
            ->toMediaCollection(MediaCollection::PendingUploads->value);

        $id = $this->postJson('/api/v1/notes', ['title' => 'Quoted image', 'custom_attributes' => ['body' => "<p><img src=\"stale\" data-id=\"{$media->uuid}\"></p>"]])
            ->assertCreated()->json('data.id');

        $uuid = $uppercase ? strtoupper($media->uuid) : $media->uuid;

        $this->patchJson("/api/v1/notes/{$id}", ['custom_attributes' => ['body' => "<p><img src='stale' data-id='{$uuid}'></p>"]])
            ->assertOk();

        $this->assertDatabaseHas('media', ['uuid' => $media->uuid, 'model_id' => $id]);
        Storage::disk('local')->assertExists($media->getPathRelativeToRoot());
        $this->getJson("/api/v1/notes/{$id}")->assertOk()
            ->assertJsonPath('data.attributes.custom_attributes.body', fn (string $body): bool => str_contains($body, 'signature=') && ! str_contains($body, 'stale'));
    })->with(['lowercase' => false, 'uppercase' => true]);

    it('claims document links and signs them when the note is read', function (string $fragment): void {
        $media = $this->workspace->addMediaFromString(pdfBytes())->usingFileName('brief.pdf')
            ->withAttributes(['workspace_id' => $this->workspace->getKey()])
            ->toMediaCollection(MediaCollection::PendingUploads->value);
        $markdown = '[brief.pdf]('.route('media.show', ['media' => $media->uuid]).$fragment.')';

        $id = $this->postJson('/api/v1/notes', ['title' => 'Document link', 'custom_attributes' => ['body' => $markdown]])
            ->assertCreated()->json('data.id');

        $this->assertDatabaseHas('media', ['uuid' => $media->uuid, 'model_id' => $id, 'collection_name' => MediaCollection::Attachments->value]);
        $body = $this->getJson("/api/v1/notes/{$id}")->assertOk()->json('data.attributes.custom_attributes.body');
        preg_match('/href="([^"]+)"/', $body, $matches);
        expect(parse_url($matches[1], PHP_URL_FRAGMENT))->toBe($fragment === '' ? null : ltrim($fragment, '#'));
        $this->get(explode('#', html_entity_decode($matches[1]), 2)[0])->assertOk();

        $this->patchJson("/api/v1/notes/{$id}", ['custom_attributes' => ['body' => null]])->assertOk();
        $this->assertDatabaseMissing('media', ['uuid' => $media->uuid]);
    })->with(['plain' => '', 'page fragment' => '#page=2']);

    it('refuses to share an image already owned by another note', function (bool $uppercase): void {
        $media = $this->workspace->addMediaFromString(onePixelPng())->usingFileName('a.png')
            ->withAttributes(['workspace_id' => $this->workspace->getKey()])
            ->toMediaCollection(MediaCollection::PendingUploads->value);
        $body = '<img data-id="'.$media->uuid.'" src="stale">';
        $id = $this->postJson('/api/v1/notes', ['title' => 'Image owner', 'custom_attributes' => ['body' => $body]])
            ->assertCreated()->json('data.id');

        if ($uppercase) {
            $body = str_replace($media->uuid, strtoupper($media->uuid), $body);
        }

        $this->postJson('/api/v1/notes', ['title' => 'Image copy', 'custom_attributes' => ['body' => $body]])
            ->assertUnprocessable()->assertJsonValidationErrors('custom_attributes.body');

        $this->assertDatabaseHas('media', ['uuid' => $media->uuid, 'model_id' => $id]);
        $this->assertDatabaseMissing('notes', ['title' => 'Image copy']);
    })->with(['lowercase' => false, 'uppercase' => true]);

    it('keeps the final image after repeated updates in one transaction', function (): void {
        $images = collect(['first', 'second', 'third'])->map(fn (string $name): Media => $this->workspace
            ->addMediaFromString(onePixelPng())->usingFileName("{$name}.png")
            ->withAttributes(['workspace_id' => $this->workspace->getKey()])
            ->toMediaCollection(MediaCollection::PendingUploads->value));
        $id = $this->postJson('/api/v1/notes', ['title' => 'Repeated image', 'custom_attributes' => ['body' => '<img data-id="'.$images[0]->uuid.'" src="stale">']])
            ->assertCreated()->json('data.id');

        DB::transaction(function () use ($id, $images): void {
            foreach ($images->slice(1) as $image) {
                $this->patchJson("/api/v1/notes/{$id}", ['custom_attributes' => ['body' => '<img data-id="'.$image->uuid.'" src="stale">']])
                    ->assertOk();
            }
        });

        $this->assertDatabaseHas('media', ['uuid' => $images[2]->uuid, 'model_id' => $id]);
        $this->assertDatabaseMissing('media', ['uuid' => $images[0]->uuid]);
        $this->assertDatabaseMissing('media', ['uuid' => $images[1]->uuid]);
        Storage::disk('local')->assertExists($images[2]->getPathRelativeToRoot());
    });

    it('stores no signature when a read body is written back unchanged', function (): void {
        $image = $this->workspace->addMediaFromString(onePixelPng())->usingFileName('a.png')
            ->withAttributes(['workspace_id' => $this->workspace->getKey()])
            ->toMediaCollection(MediaCollection::PendingUploads->value);
        $document = $this->workspace->addMediaFromString(pdfBytes())->usingFileName('brief.pdf')
            ->withAttributes(['workspace_id' => $this->workspace->getKey()])
            ->toMediaCollection(MediaCollection::PendingUploads->value);

        $id = $this->postJson('/api/v1/notes', ['title' => 'Round trip', 'custom_attributes' => ['body' => '<p><img data-id="'.$image->uuid.'"></p><p><a href="'.route('media.show', ['media' => $document->uuid]).'">Brief</a></p>']])
            ->assertCreated()->json('data.id');

        $read = $this->getJson("/api/v1/notes/{$id}")->assertOk()->json('data.attributes.custom_attributes.body');

        expect($read)->toContain('signature=');

        $this->patchJson("/api/v1/notes/{$id}", ['custom_attributes' => ['body' => html_entity_decode($read)]])->assertOk();

        $stored = (string) CustomAttributeValue::query()->withoutGlobalScopes()
            ->where('entity_id', $id)->where('custom_attribute_id', $this->body->getKey())->value('text_value');

        expect($stored)->not->toContain('signature=')
            ->and($stored)->toContain('data-id="'.$image->uuid.'"')
            ->and($stored)->toContain('href="'.route('media.show', ['media' => $document->uuid]).'"');
    });

});
