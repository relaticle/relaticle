<?php

declare(strict_types=1);

use App\Enums\MediaCollection;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Media\ShowMediaController;
use App\Http\Controllers\Media\ShowPersonAvatarController;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\UploadFileTool;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Media\MediaUrlGenerator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileUnacceptableForCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

mutates(MediaUrlGenerator::class, ShowMediaController::class, Workspace::class, People::class, ShowPersonAvatarController::class);

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
});

function usePublicMediaDisk(): void
{
    config()->set('media-library.disk_name', 'public');
}

function uploadPdf(User $user): Media
{
    RelaticleServer::actingAs($user)
        ->tool(UploadFileTool::class, ['base64' => base64_encode(pdfBytes()), 'filename' => 'brief.pdf'])
        ->assertOk();

    return Media::query()->latest('id')->firstOrFail();
}

it('serves plain public urls when the media disk is public', function (): void {
    usePublicMediaDisk();
    $media = uploadPdf($this->user);

    expect($media->disk)->toBe('public')
        ->and($media->getUrl())->toContain('/storage/uploads/')
        ->and($media->getUrl())->not->toContain('signature=');
});

it('stores on the private local disk by default and downloads non-images through a signed route', function (): void {
    $media = uploadPdf($this->user);

    expect($media->disk)->toBe('local')
        ->and($media->getUrl())->toContain('/media/'.$media->uuid)
        ->and($media->getUrl())->toContain('signature=')
        ->and(parse_url($media->getUrl(), PHP_URL_HOST))->toBe(parse_url((string) config('app.url'), PHP_URL_HOST));

    $this->get($media->getUrl())
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename=brief.pdf')
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('renders images inline on the private disk', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(UploadFileTool::class, ['base64' => base64_encode(onePixelPng()), 'filename' => 'pixel.png'])
        ->assertOk();
    $media = Media::query()->latest('id')->firstOrFail();

    $this->get($media->getUrl())
        ->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename=pixel.png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
});

it('serves agent files with a safe original download name', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(UploadFileTool::class, [
            'base64' => base64_encode(pdfBytes()),
            'filename' => "../folder\\brief\n.pdf",
        ])
        ->assertOk();
    $media = Media::query()->latest('id')->firstOrFail();

    $this->get($media->getUrl())
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename=brief.pdf');

    expect($media->name)->toBe('brief.pdf');
});

it('serves a file whose name has no ascii characters', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(UploadFileTool::class, [
            'base64' => base64_encode(pdfBytes()),
            'filename' => '報告書',
        ])
        ->assertOk();
    $media = Media::query()->latest('id')->firstOrFail();

    $this->get($media->getUrl())->assertOk();
});

it('refuses an unsigned or expired private url', function (): void {
    $media = uploadPdf($this->user);

    $this->get(route('media.show', ['media' => $media->uuid]))->assertForbidden();

    $url = $media->getUrl();
    $this->travel(31)->minutes();
    $this->get($url)->assertForbidden();
});

it('keeps company logos on the public disk', function (): void {
    $company = Company::factory()->create(['workspace_id' => $this->workspace->getKey()]);

    $logo = $company->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(MediaCollection::Logo->value);

    expect($logo->disk)->toBe('public')
        ->and($logo->getUrl())->not->toContain('signature=');
});

it('keeps workspace logos on the public disk', function (): void {
    $logo = $this->workspace->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);

    expect($logo->disk)->toBe('public')
        ->and($logo->getUrl())->not->toContain('signature=');
});

it('answers 404 when the file behind a signed url is gone from the disk', function (): void {
    $media = uploadPdf($this->user);
    Storage::disk('local')->delete($media->getPathRelativeToRoot());

    $this->get($media->getUrl())->assertNotFound();
});

it('keeps plain public urls when laravel cloud replaces the public disk config', function (): void {
    usePublicMediaDisk();
    config()->set('filesystems.disks.public.visibility', null);

    $media = uploadPdf($this->user);

    expect($media->disk)->toBe('public')
        ->and($media->getUrl())->not->toContain('signature=')
        ->and($media->getUrl())->not->toContain('/media/'.$media->uuid);
});

function personWithAvatar(Workspace $workspace): People
{
    return People::factory()->recycle($workspace)->withAvatar()->create();
}

it('stores a person avatar on the private disk with a 256 pixel copy', function (): void {
    $person = personWithAvatar($this->workspace);
    $media = $person->getFirstMedia(MediaCollection::Avatar->value);
    $copy = Storage::disk('local')->get($media->getPathRelativeToRoot(People::AVATAR_CONVERSION));

    expect($media->disk)->toBe('local')
        ->and($media->workspace_id)->toBe($person->workspace_id)
        ->and($media->hasGeneratedConversion(People::AVATAR_CONVERSION))->toBeTrue()
        ->and(array_slice(getimagesizefromstring($copy), 0, 2))->toBe([256, 256]);
});

it('keeps one avatar per person', function (): void {
    $person = personWithAvatar($this->workspace);
    $first = $person->getFirstMedia(MediaCollection::Avatar->value);

    $person->addMedia(UploadedFile::fake()->image('second.png', 300, 300))->toMediaCollection(MediaCollection::Avatar->value);

    expect($person->refresh()->getMedia(MediaCollection::Avatar->value))->toHaveCount(1)
        ->and(Storage::disk('local')->exists($first->getPathRelativeToRoot()))->toBeFalse();
});

it('refuses an svg or a text file as an avatar', function (string $contents, string $fileName): void {
    $person = People::factory()->recycle($this->workspace)->create();

    $person->addMediaFromString($contents)->usingFileName($fileName)->toMediaCollection(MediaCollection::Avatar->value);
})->with([
    'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'face.svg'],
    'text named png' => ['not an image at all', 'photo.png'],
])->throws(FileUnacceptableForCollection::class);

it('keeps the avatar through a soft delete and removes it on a permanent delete', function (): void {
    $person = personWithAvatar($this->workspace);
    $media = $person->getFirstMedia(MediaCollection::Avatar->value);
    $original = $media->getPathRelativeToRoot();
    $copy = $media->getPathRelativeToRoot(People::AVATAR_CONVERSION);

    $person->delete();

    expect(Storage::disk('local')->exists($original))->toBeTrue()
        ->and(Media::query()->whereKey($media->getKey())->exists())->toBeTrue();

    $person->restore();
    $person->forceDelete();

    expect(Storage::disk('local')->exists($original))->toBeFalse()
        ->and(Storage::disk('local')->exists($copy))->toBeFalse()
        ->and(Media::query()->whereKey($media->getKey())->exists())->toBeFalse();
});

it('serves a person avatar to a workspace member with a private day-long cache', function (): void {
    $person = personWithAvatar($this->workspace);

    $response = $this->actingAs($this->user)->get($person->getFilamentAvatarUrl());

    $response->assertOk()
        ->assertHeader('Cache-Control', 'immutable, max-age=86400, private')
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");

    expect(array_slice(getimagesizefromstring($response->streamedContent()), 0, 2))->toBe([256, 256]);
});

it('redirects a signed-out visitor away from a person avatar', function (): void {
    $person = personWithAvatar($this->workspace);

    $this->get($person->getFilamentAvatarUrl())->assertRedirect();
});

it('hides a person avatar from a user outside the workspace', function (): void {
    $person = personWithAvatar($this->workspace);
    $stranger = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($stranger)->get($person->getFilamentAvatarUrl())->assertNotFound();
});

it('serves a person avatar while the member has another workspace open', function (): void {
    $person = personWithAvatar($this->workspace);
    $other = User::factory()->withPersonalWorkspace()->create()->personalWorkspace();
    $other->users()->attach($this->user, ['role' => WorkspaceRole::Member->value]);
    $this->user->switchWorkspace($other);

    $this->actingAs($this->user->fresh())->get($person->getFilamentAvatarUrl())->assertOk();
});

it('serves the avatar of a trashed person', function (): void {
    $person = personWithAvatar($this->workspace);
    $url = $person->getFilamentAvatarUrl();
    $person->delete();

    $this->actingAs($this->user)->get($url)->assertOk();
});

it('refuses a replaced avatar and an avatar whose file is gone', function (): void {
    $replaced = personWithAvatar($this->workspace);
    $oldUrl = $replaced->getFilamentAvatarUrl();
    $replaced->addMedia(UploadedFile::fake()->image('new.jpg', 300, 300))->toMediaCollection(MediaCollection::Avatar->value);

    $missing = personWithAvatar($this->workspace);
    $media = $missing->getFirstMedia(MediaCollection::Avatar->value);
    Storage::disk('local')->delete($media->getPathRelativeToRoot(People::AVATAR_CONVERSION));

    $this->actingAs($this->user)->get($oldUrl)->assertNotFound();
    $this->actingAs($this->user)->get($replaced->refresh()->getFilamentAvatarUrl())->assertOk();
    $this->actingAs($this->user)->get($missing->getFilamentAvatarUrl())->assertNotFound();
});

it('counts person avatar requests apart from mailbox connection', function (): void {
    $person = personWithAvatar($this->workspace);
    $url = $person->getFilamentAvatarUrl();

    foreach (range(1, 10) as $ignored) {
        $this->actingAs($this->user)->get($url)->assertOk();
    }

    expect($this->actingAs($this->user)->get(route('email-accounts.callback', ['provider' => 'gmail']))->getStatusCode())->not->toBe(429);
});
