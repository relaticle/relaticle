<?php

declare(strict_types=1);

use App\Enums\MediaCollection;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Note;
use App\Models\Task;
use App\Models\User;
use App\Support\CustomAttributes\RichEditorFieldType;
use App\Support\Media\RichContentAttachments;
use App\Web\Records\Controllers\RecordFormController;
use App\Web\Records\Controllers\RecordImageController;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

mutates(RichContentAttachments::class, RichEditorFieldType::class, RecordImageController::class, RecordFormController::class);

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->notes = route('app.notes.index', $this->workspace);
    $this->body = CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'note')->where('code', 'body')->firstOrFail();
    $this->upload = function (string $bytes): TestResponse {
        $path = tempnam(sys_get_temp_dir(), 'paste');
        file_put_contents($path, $bytes);

        return $this->post("{$this->notes}/images", ['image' => new UploadedFile($path, 'shot.png', test: true)], ['Accept' => 'application/json']);
    };
    $this->pending = fn (object $owner, string $contents, string $name): Media => $owner->addMediaFromString($contents)->usingFileName($name)
        ->withAttributes(['workspace_id' => $owner->getKey()])
        ->toMediaCollection(MediaCollection::PendingUploads->value);
    $this->createNote = fn (string $title, string $body): TestResponse => $this->postJson("{$this->notes}/forms/note", ['title' => $title, 'relations' => [], 'custom_attributes' => ['body' => $body]]);
    $this->saveNote = fn (Note $note, array $values): TestResponse => $this->putJson("{$this->notes}/forms/note/{$note->id}", ['relations' => [], ...$values]);
    $this->stored = fn (Note $note): string => (string) CustomAttributeValue::query()->withoutGlobalScopes()
        ->where('entity_type', $note->getMorphClass())->where('entity_id', $note->getKey())->where('custom_attribute_id', $this->body->getKey())
        ->value('text_value');
    $this->brief = fn (): CustomAttribute => CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'company', 'code' => 'brief', 'name' => 'Brief', 'type' => 'rich-editor', 'active' => true, 'system_defined' => false,
    ]);
    $this->briefHtml = fn (Company $company, CustomAttribute $brief): string => collect($this->get(route('app.companies.view', ['workspace' => $this->workspace, 'record' => $company]))->assertOk()->inertiaProps('details.fields'))
        ->firstWhere('label', $brief->name)['cell']['html'];
});

it('saves a pasted image as a pending upload of the workspace', function (): void {
    $answer = ($this->upload)(onePixelPng())->assertCreated();
    $media = Media::query()->where('uuid', $answer->json('id'))->firstOrFail();

    expect($media->collection_name)->toBe(MediaCollection::PendingUploads->value)
        ->and($media->name)->toBe('shot.png')
        ->and($media->workspace_id)->toBe($this->workspace->getKey())
        ->and($answer->json('url'))->toBe($media->getUrl());
});

it('refuses a pasted file whose bytes are not an allowed image, and one over the size limit', function (): void {
    ($this->upload)('<svg xmlns="http://www.w3.org/2000/svg"/>')->assertJsonValidationErrors('image');
    config(['media-library.max_file_size' => 1024]);
    ($this->upload)(onePixelPng().str_repeat("\0", 2048))->assertJsonValidationErrors('image');

    expect(Media::query()->count())->toBe(0);
});

it('claims the image when the note is created and stores it without its expiring signature', function (): void {
    $id = ($this->upload)(onePixelPng())->json('id');
    $media = Media::query()->where('uuid', $id)->firstOrFail();

    ($this->createNote)('With image', '<p>Shot</p><p><img data-id="'.$id.'" src="'.e($media->getUrl()).'"></p>')->assertCreated();

    $note = Note::query()->where('title', 'With image')->firstOrFail();
    expect($media->refresh())
        ->model_id->toBe($note->getKey())
        ->model_type->toBe($note->getMorphClass())
        ->collection_name->toBe(MediaCollection::Attachments->value)
        ->and(($this->stored)($note))->toBe('<p>Shot</p><p><img data-id="'.$id.'"></p>');
});

it('releases an image the edited body no longer references', function (): void {
    $id = ($this->upload)(onePixelPng())->json('id');
    ($this->createNote)('Edit me', "<p><img data-id=\"{$id}\" src=\"stale\"></p>")->assertCreated();
    $note = Note::query()->where('title', 'Edit me')->firstOrFail();

    ($this->saveNote)($note, ['title' => 'Edit me', 'custom_attributes' => ['body' => '<p>gone</p>']])->assertOk();

    expect(Media::query()->where('uuid', $id)->exists())->toBeFalse();
});

it('drops the address of an image of another workspace from a saved body and leaves the image with its owner', function (): void {
    $stranger = User::factory()->withPersonalWorkspace()->create()->personalWorkspace();
    $foreign = ($this->pending)($stranger, onePixelPng(), 'a.png');

    ($this->createNote)('Foreign image', '<p><img data-id="'.$foreign->uuid.'" src="'.e($foreign->getUrl()).'"></p><p><img data-id="../../.env"></p>')->assertCreated();
    $note = Note::query()->where('title', 'Foreign image')->firstOrFail();

    expect(($this->stored)($note))->not->toContain('signature=')
        ->and($foreign->refresh()->model_id)->toBe($stranger->getKey())
        ->and(json_encode($this->getJson("{$this->notes}/forms/note/{$note->id}")->assertOk()->json('values.custom_attributes.body')))->not->toContain('signature=');
});

it('refuses a new note whose document belongs to another note and saves nothing', function (): void {
    $media = ($this->pending)($this->workspace, pdfBytes(), 'brief.pdf');
    $owner = Note::factory()->for($this->workspace)->create();
    $body = '<p><a href="'.route('media.show', ['media' => $media->uuid]).'">Brief</a></p>';
    $owner->saveCustomAttributeValue($this->body, $body);

    ($this->createNote)('Rejected duplicate', $body)->assertJsonValidationErrors(['custom_attributes.body' => __('validation.custom_attribute.upload', ['field' => $this->body->name])]);

    expect(Note::query()->where('title', 'Rejected duplicate')->exists())->toBeFalse()
        ->and($media->refresh()->model_id)->toBe($owner->getKey());
});

it('refuses a change to a :dataset whose document belongs to another record and keeps the old title', function (string $page, string $model, string $entity, string $code, string $title): void {
    $media = ($this->pending)($this->workspace, pdfBytes(), 'brief.pdf');
    $owner = Note::factory()->for($this->workspace)->create();
    $body = '<p><a href="'.route('media.show', ['media' => $media->uuid]).'">Brief</a></p>';
    $owner->saveCustomAttributeValue($this->body, $body);
    $record = $model::factory()->for($this->workspace)->create([$title => 'Original title']);
    $extra = $entity === 'task' ? ['assignee_ids' => []] : [];

    $this->putJson(route("app.{$page}.index", $this->workspace)."/forms/{$entity}/{$record->id}", [$title => 'Rejected title', 'relations' => [], ...$extra, 'custom_attributes' => [$code => $body]])
        ->assertJsonValidationErrors("custom_attributes.{$code}");

    expect($record->refresh()->{$title})->toBe('Original title')
        ->and($media->refresh()->model_id)->toBe($owner->getKey());
})->with([
    'note' => ['notes', Note::class, 'note', 'body', 'title'],
    'task on the board' => ['tasks', Task::class, 'task', 'description', 'title'],
]);

it('signs document links when it opens the form of a note', function (): void {
    $media = ($this->pending)($this->workspace, pdfBytes(), 'brief.pdf');
    $note = Note::factory()->for($this->workspace)->create();
    $note->saveCustomAttributeValue($this->body, '<p><a href="'.route('media.show', ['media' => $media->uuid]).'">Brief</a></p>');

    expect(json_encode($this->getJson("{$this->notes}/forms/note/{$note->id}")->assertOk()->json('values.custom_attributes.body')))->toContain('signature=');
});

it('sends signed images and document links to the record page', function (): void {
    $this->freezeTime();
    $brief = ($this->brief)();
    $company = Company::factory()->for($this->workspace)->create();
    $image = ($this->pending)($this->workspace, onePixelPng(), 'a.png');
    $document = ($this->pending)($this->workspace, pdfBytes(), 'brief.pdf');
    $company->saveCustomAttributeValue($brief, "<p><img data-id=\"{$image->uuid}\" src=\"stale\"><a href=\"".route('media.show', ['media' => $document->uuid]).'">Brief</a><script>alert(1)</script></p>');

    expect(($this->briefHtml)($company, $brief))
        ->toContain('/media/'.$image->uuid)
        ->toContain(signedUrlSignature($image->refresh()->getUrl()))
        ->toContain(signedUrlSignature($document->refresh()->getUrl()))
        ->not->toContain('src="stale"')
        ->not->toContain('<script');
});

it('shows a legacy public-disk image until the backfill has run', function (): void {
    Storage::disk('public')->put('legacy.png', onePixelPng());
    $brief = ($this->brief)();
    $company = Company::factory()->for($this->workspace)->create();
    $company->saveCustomAttributeValue($brief, '<p><img data-id="legacy.png" src="https://old.test/storage/legacy.png"></p>');

    expect(($this->briefHtml)($company, $brief))
        ->toContain(Storage::disk('public')->url('legacy.png'))
        ->not->toContain('old.test');
});

it('keeps every slash-menu block when it shows a body', function (): void {
    $brief = ($this->brief)();
    $company = Company::factory()->for($this->workspace)->create();
    $company->saveCustomAttributeValue($brief, implode('', [
        '<h2>Plan</h2>',
        '<blockquote><p>Quote</p></blockquote>',
        '<ul><li><p>Bullet</p></li></ul>',
        '<ol><li><p>Step</p></li></ol>',
        '<pre><code>code</code></pre>',
        '<table><tbody><tr><td><p>Cell</p></td></tr></tbody></table>',
        '<details><summary>Toggle</summary><div data-type="details-content"><p>Hidden</p></div></details>',
        '<hr>',
    ]));

    $html = ($this->briefHtml)($company, $brief);

    foreach (['<h2', '<blockquote', '<ul', '<ol', '<pre', '<table', '<details', '<summary', '<hr'] as $tag) {
        expect($html)->toContain($tag);
    }
});

it('does not rewrite a body :dataset when the note is saved untouched', function (bool $isImage): void {
    if ($isImage) {
        $id = ($this->upload)(onePixelPng())->json('id');
        $body = '<p><img data-id="'.$id.'" src="'.e(Media::query()->where('uuid', $id)->firstOrFail()->getUrl()).'"></p>';
    } else {
        $body = '<p><a href="'.route('media.show', ['media' => ($this->pending)($this->workspace, pdfBytes(), 'brief.pdf')->uuid]).'">Brief</a></p>';
    }
    ($this->createNote)('Untouched', $body)->assertCreated();
    $note = Note::query()->where('title', 'Untouched')->firstOrFail();
    $before = ($this->stored)($note);
    $activities = Activity::query()->count();

    $this->travelTo(now()->addMinutes(7));
    $opened = $this->getJson("{$this->notes}/forms/note/{$note->id}")->assertOk()->json('values');
    ($this->saveNote)($note, $opened)->assertOk();

    expect($before)->not->toContain('signature=')
        ->and(($this->stored)($note))->toBe($before)
        ->and(Activity::query()->count())->toBe($activities);
})->with([
    'image' => true,
    'document link' => false,
]);
