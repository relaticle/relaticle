<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\QueueMessage;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\StoreStepFiles;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Http\Controllers\StepFileController;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Models\Sequence;

mutates(QueueMessage::class, StoreStepFiles::class, StepFileController::class);

beforeEach(sequenceDeliveryFixture());

beforeEach(function (): void {
    $this->disk = Storage::fake(EmailAttachment::disk());
    $this->directory = EmailAttachment::composeImagesDirectory($this->workspace->id);
    $this->quote = ['path' => "$this->directory/quote-key.pdf", 'name' => 'Quote 2027.pdf', 'size' => 12];
    $this->picture = "$this->directory/picture-key.png";
    $this->disk->put($this->quote['path'], '%PDF-1.4 one');
    $this->disk->put($this->picture, UploadedFile::fake()->image('chart.png', 4, 4)->getContent());
    $this->content = [
        'body' => '<p>Hello, the offer is attached.</p><p><img data-id="'.$this->picture.'" alt="Chart"></p>', 'attachments' => [$this->quote],
    ];
    $this->carries = function (array $request): void {
        [$file, $image] = collect($request['attachments'])->sortBy('is_inline')->values()->all();
        expect($request['attachments'])->toHaveCount(2)
            ->and([$file['filename'], $file['content'], $file['is_inline']])->toBe(['Quote 2027.pdf', '%PDF-1.4 one', false])
            ->and([$image['content'], $image['is_inline']])->toBe([$this->disk->get($this->picture), true])
            ->and($request['body_html'])->toContain('src="cid:'.$image['content_id'].'"')->toContain('alt="Chart"')
            ->not->toContain('data-id')->not->toContain($this->directory);
    };
});

it('sends the files and images of the step and keeps them for the next person', function (): void {
    ($this->ready)('automatic', $this->content);
    ($this->due)();
    ($this->outbox)();

    ($this->carries)($this->requests[0]);
    expect(($this->mail)())->status->toBe(EmailStatus::SENT)->has_attachments->toBeTrue()
        ->and(($this->mail)()->attachments->pluck('storage_path')->intersect([$this->quote['path'], $this->picture])->all())->toBe([])
        ->and([$this->disk->exists($this->quote['path']), $this->disk->exists($this->picture)])->toBe([true, true]);
});

it('carries the same files after a refusal and a retry, once each', function (): void {
    [$row, $refused] = ($this->refused)('automatic', $this->content);
    $before = $refused->attachments()->pluck('storage_path')->all();
    ($this->retry)($row)->assertHasNoErrors();
    ($this->covered)();
    ($this->due)();
    $mail = ($this->claim)();
    ($this->work)($mail);

    expect($this->requests)->toHaveCount(2)->and($mail->id)->toBe($refused->id)->and($before)->toHaveCount(2);
    $this->disk->assertMissing($before);
    array_map($this->carries, $this->requests);
});

it('shows the sender the files before they approve, and leaves none behind when the draft goes', function (): void {
    $row = ($this->ready)('draft', $this->content);
    ($this->due)();
    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    $copies = $draft->attachments->pluck('storage_path')->all();
    ($this->recipients)($row)->assertSeeHtml('Quote 2027.pdf')->assertSeeHtml('alt="Chart"')->assertDontSeeHtml('data-id=');
    expect($draft->has_attachments)->toBeTrue()->and($copies)->not->toBe([])->not->toContain($this->quote['path']);

    ($this->approve)($row)->assertHasNoErrors();
    ($this->outbox)();

    ($this->carries)($this->requests[0]);
    $this->disk->assertMissing($copies)->assertExists($this->quote['path']);
});

it('holds the step and sends nothing when :dataset', function (Closure $break): void {
    $row = ($this->ready)('automatic', $this->content);
    $break->call($this);
    ($this->due)();
    ($this->outbox)();

    expect(($this->state)($row))->toBe(['automation_held', 'files', null])
        ->and($this->requests)->toBe([])->and(Email::query()->where('status', EmailStatus::QUEUED)->exists())->toBeFalse()
        ->and($this->disk->files('email-attachments'))->toBe([]);
    ($this->controls)($row)->call('apply', 'skipped')->assertHasNoErrors();
    expect(($this->run)($row)['row']->step_id)->toBe($this->call);
})->with([
    'a file is gone' => [fn () => $this->disk->delete($this->quote['path'])],
    'an image is gone' => [fn () => $this->disk->delete($this->picture)],
    'a file is too large for the mailbox' => [function (): void {
        $this->account->update(['provider' => EmailProvider::AZURE]);
        $this->disk->put($this->quote['path'], str_repeat('x', 3 * 1024 * 1024 + 1));
    }],
]);

it('stops an email in the outbox that lost a file and queues it again with the file', function (): void {
    ($this->ready)('automatic', $this->content);
    ($this->due)();
    $this->disk->delete(($this->mail)()->attachments->firstWhere('is_inline', false)->storage_path);
    ($this->outbox)();
    expect($this->requests)->toBe([]);

    ($this->due)();
    ($this->outbox)();
    expect($this->requests)->toHaveCount(1);
    ($this->carries)($this->requests[0]);
});

it('refuses to publish files that :dataset', function (Closure $change, ?string $error): void {
    ($this->ready)('automatic', $this->content);
    $change->call($this);
    $publish = fn () => resolve(PublishSequence::class)->execute($this->owner, tap($this->sequence)->update([
        'draft' => $this->sequence->draft->from([...$this->sequence->draft->toArray(), 'signature' => false]),
    ]), $this->sequence->revision);

    $error === null
        ? expect($publish()->ordinal)->toBe(2)
        : expect($publish)->toThrow(ValidationException::class, $error);
})->with([
    'fit Gmail' => [fn () => $this->disk->put($this->quote['path'], str_repeat('x', 5 * 1024 * 1024)), null],
    'are too large for Outlook, when somebody sends from Outlook' => [function (): void {
        $this->disk->put($this->quote['path'], str_repeat('x', 5 * 1024 * 1024));
        $this->account->update(['provider' => EmailProvider::AZURE]);
    }, 'step 1 are too large for Outlook'],
    'fit Gmail, when the Outlook mailbox is disconnected' => [function (): void {
        $this->disk->put($this->quote['path'], str_repeat('x', 5 * 1024 * 1024));
        $this->account->update(['provider' => EmailProvider::AZURE, 'status' => EmailAccountStatus::DISCONNECTED]);
    }, null],
    'are too large for Gmail' => [fn () => $this->disk->put($this->quote['path'], str_repeat('x', 10 * 1024 * 1024 + 1)), 'step 1 are too large for Gmail'],
    'are gone' => [fn () => $this->disk->delete($this->picture), 'step 1 is gone'],
]);

it('gives the person who sends the email by hand the files in the task', function (): void {
    $this->sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up', 'steps' => ($this->steps)('reminder', $this->content)], 0);
    resolve(PublishSequence::class)->execute($this->owner, $this->sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->owner, $this->sequence, 2, true);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])
        ->assertSeeHtml('Quote 2027.pdf')->call('start')->assertHasNoErrors();
    ($this->due)();
    $task = Task::query()->with('customAttributeValues.customAttribute')->sole();
    $description = $task->customAttributeValues->firstWhere('customAttribute.code', 'description')->getValue();
    preg_match_all('/(?:href|src)="([^"]+)"/', $description, $links);
    [$image, $file] = array_map(html_entity_decode(...), $links[1]);

    expect($description)->toContain('Quote 2027.pdf')->not->toContain('data-id');
    ($this->as)($this->owner);
    $this->get($file)->assertOk()->assertDownload('Quote 2027.pdf')->assertStreamedContent('%PDF-1.4 one');
    $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/png');

    expect($links[1])->each->not->toContain('quote-key')->not->toContain('picture-key');
    ($this->as)(User::factory()->withWorkspace()->create());
    $this->get($file)->assertNotFound();
});

it('opens a file only for somebody who may see the sequence or the run that holds it', function (): void {
    $row = ($this->ready)('automatic', $this->content);
    $other = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Another plan'], 0);
    $ofSequence = StepFiles::ofSequence($this->sequence->id)->url($this->quote['path']);
    $ofRun = StepFiles::ofRun($row->id)->url($this->quote['path']);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->sequence->update(['draft' => $this->sequence->draft->from(['steps' => []] + $this->sequence->draft->toArray())]);

    ($this->as)($member);
    $this->get($ofSequence)->assertOk()->assertDownload('Quote 2027.pdf');
    $this->get($ofRun)->assertOk()->assertDownload('Quote 2027.pdf');
    $this->get(StepFiles::ofSequence($other->id)->url($this->quote['path']))->assertNotFound();
    $this->get(StepFiles::ofRun($row->id)->url("$this->directory/other-key.pdf"))->assertNotFound();

    $this->sequence->update(['access' => SequenceAccess::None]);
    $this->get($ofSequence)->assertNotFound();
    $this->get($ofRun)->assertNotFound();
    $row->update(['owner_id' => $member->id]);
    $this->get($ofRun)->assertOk();
    Gate::before(static fn (User $user, string $ability, array $on): ?bool => $ability === 'viewAny' && ($on[0] ?? null) === Sequence::class ? false : null);
    $this->get($ofRun)->assertNotFound();
});

it('shows the files, the images and the subject each email is sent under to somebody who can only read the sequence', function (): void {
    ($this->ready)('automatic', $this->content);
    $steps = $this->sequence->draft->toArray()['steps'];
    $later = ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Ask again', 'mode' => 'automatic', 'subject' => 'Never sent', 'body' => '<p>Any news?</p>', 'gap' => 2];
    $sequence = resolve(SaveSequence::class)->execute($this->owner, $this->sequence, ['steps' => [...$steps, $later]] + $this->sequence->draft->toArray() + ['name' => $this->sequence->name], $this->sequence->revision);
    resolve(PublishSequence::class)->execute($this->owner, $sequence, $sequence->revision);
    $sequence->update(['access' => SequenceAccess::View]);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    ($this->as)($member);
    $links = StepFiles::ofSequence($sequence->id);

    livewire(EditSequence::class, ['sequenceId' => $sequence->id])
        ->assertSeeHtml('href="'.$links->url($this->quote['path']).'"')->assertSee('Quote 2027.pdf')
        ->assertSeeHtml('src="'.$links->url($this->picture).'"')->assertDontSee($this->directory)
        ->assertSee('Re: Your renewal offer')->assertDontSee('Never sent');
});

it('asks a visitor without a session to sign in before a file opens', function (): void {
    auth()->logout();
    $this->get(StepFiles::ofSequence((string) Str::ulid())->url($this->quote['path']))->assertRedirect(route('login'));
});

it('refuses to publish an email sent by hand whose file is gone, whatever the size of the file', function (): void {
    $this->disk->put($this->quote['path'], str_repeat('x', 11 * 1024 * 1024));
    $save = fn () => resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'By hand', 'steps' => ($this->steps)('reminder', $this->content)], 0);
    expect(resolve(PublishSequence::class)->execute($this->owner, $save(), 1)->ordinal)->toBe(1);

    $this->disk->delete($this->quote['path']);
    expect(fn () => resolve(PublishSequence::class)->execute($this->owner, $save(), 1))->toThrow(ValidationException::class, 'step 1 is gone');
});

it('stores the files an author adds and removes only their place in the step', function (): void {
    ($this->ready)();
    $this->travelBack();
    $editor = ($this->editor)()
        ->set("uploads.$this->email", [UploadedFile::fake()->createWithContent('Terms.txt', 'Plain terms')])->call('addFiles', $this->email)->assertHasNoErrors();
    $added = $editor->get("steps.$this->email.attachments");
    expect($added)->toHaveCount(1)->and($added[0])->toMatchArray(['name' => 'Terms.txt', 'size' => 11])->path->toStartWith("$this->directory/")
        ->and($this->disk->get($added[0]['path']))->toBe('Plain terms');

    $editor->set("uploads.$this->email", [UploadedFile::fake()->image('Team photo.png')])->call('addImage', $this->email)
        ->assertReturned(fn (array $image): bool => $image['alt'] === 'Team photo' && $this->disk->exists($image['id']))
        ->call('saveDraft')->assertSet('refusal', null);
    expect($this->sequence->refresh()->draft->steps[0]->attachments)->toEqual($added);

    $editor->call('removeFile', $this->email, $added[0]['path'])->call('saveDraft')->assertSet('refusal', null);
    expect($this->sequence->refresh()->draft->steps[0]->attachments)->toBe([])->and($this->disk->exists($added[0]['path']))->toBeTrue();
});

it('refuses to attach :dataset', function (Closure $files, string $error, string $method = 'addFiles'): void {
    ($this->ready)('automatic', ['attachments' => array_fill(0, 9, $this->quote)]);
    $this->travelBack();
    $editor = ($this->editor)()->set("uploads.$this->email", $files())->call($method, $this->email);
    expect(implode(' ', $editor->errors()->all()))->toContain($error);
    $editor->assertSet("steps.$this->email.attachments", array_fill(0, 9, $this->quote))->assertSet('uploads', []);
})->with([
    'a program' => [fn (): array => [UploadedFile::fake()->create('setup.exe', 1)], 'setup.exe'],
    'a picture that is a page' => [fn (): array => [UploadedFile::fake()->createWithContent('photo.png', '<html></html>')], 'photo.png', 'addImage'],
    'an empty file' => [fn (): array => [UploadedFile::fake()->createWithContent('empty.txt', '')], 'empty.txt'],
    'a file over 10 MB' => [fn (): array => [UploadedFile::fake()->createWithContent('big.txt', str_repeat('x', 10 * 1024 * 1024 + 1))], 'big.txt'],
    'more than ten files' => [fn (): array => array_map(static fn (int $n): UploadedFile => UploadedFile::fake()->createWithContent("$n.txt", 'x'), [1, 2]), '10'],
]);
