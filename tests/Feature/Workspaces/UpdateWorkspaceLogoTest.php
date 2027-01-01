<?php

declare(strict_types=1);

use App\Domain\Workspaces\Actions\SetWorkspaceLogo;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Media\MediaUrlGenerator;
use App\Web\Workspaces\Controllers\WorkspaceLogoController;
use App\Web\Workspaces\ViewModels\WorkspaceViewModel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

mutates(MediaUrlGenerator::class, SetWorkspaceLogo::class, WorkspaceLogoController::class, WorkspaceViewModel::class);

beforeEach(function (): void {
    Storage::fake('public');

    $this->user = User::factory()->create(['email' => 'branding@example.com', 'email_verified_at' => now()]);
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id, 'personal_workspace' => false]);
    $this->user->switchWorkspace($this->workspace);
    $this->actingAs($this->user);

    $this->page = "/app/{$this->workspace->slug}/workspace";
    $this->save = fn (array $values): TestResponse => $this->put("/app/{$this->workspace->slug}/frame/workspace/logo", $values);
    $this->logos = fn (): int => $this->workspace->fresh()->getMedia(Workspace::LOGO_MEDIA_COLLECTION)->count();
});

it('keeps only the latest logo when a new one replaces it', function (): void {
    ($this->save)(['logo' => UploadedFile::fake()->image('first.png', 200, 200)])->assertSessionHasNoErrors();
    ($this->save)(['logo' => UploadedFile::fake()->image('second.png', 200, 200)])->assertSessionHasNoErrors();

    expect($this->workspace->fresh()->getMedia(Workspace::LOGO_MEDIA_COLLECTION)->pluck('file_name')->all())->toBe(['second.png']);
});

it('shows the initials again once the logo is taken away', function (): void {
    ($this->save)(['logo' => UploadedFile::fake()->image('logo.png', 200, 200)]);
    expect($this->get($this->page)->inertiaProps('workspace.image'))->toContain('logo.png');

    ($this->save)(['logo' => null])->assertSessionHasNoErrors();

    expect(($this->logos)())->toBe(0)
        ->and($this->get($this->page)->inertiaProps('workspace.image'))->toContain('data:image/svg+xml');
});

it('refuses an image type outside the logo allowlist', function (): void {
    ($this->save)(['logo' => UploadedFile::fake()->image('logo.gif', 120, 120)])->assertSessionHasErrors('logo');

    expect(($this->logos)())->toBe(0);
});

it('holds a single logo even when media is added outside the form', function (): void {
    $this->workspace->addMedia(UploadedFile::fake()->image('first.png', 120, 120))->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);
    $this->workspace->addMedia(UploadedFile::fake()->image('second.png', 120, 120))->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);

    expect(($this->logos)())->toBe(1);
});

it('replaces the workspace initials avatar with the logo url', function (): void {
    $this->workspace->addMedia(UploadedFile::fake()->image('logo.png', 200, 200))->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);

    expect($this->workspace->fresh()->getFilamentAvatarUrl())->toContain('logo.png');
});

it('falls back to the generated initials avatar without a logo', function (): void {
    expect($this->workspace->getFilamentAvatarUrl())->toContain('data:image/svg+xml');
});

it('serves a stored logo from the host that asks for it', function (): void {
    config(['app.url' => 'https://relaticle.test']);
    Storage::fake('public', ['url' => 'https://relaticle.test/storage']);
    $this->workspace->addMedia(UploadedFile::fake()->image('logo.png', 120, 120))->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);

    app()->instance('request', Request::create('https://app.relaticle.test/'));

    expect($this->workspace->fresh()->getFirstMediaUrl(Workspace::LOGO_MEDIA_COLLECTION))->toStartWith('https://app.relaticle.test/storage/');
});

it('takes a logo for a personal workspace', function (): void {
    $this->workspace->forceFill(['personal_workspace' => true])->save();

    ($this->save)(['logo' => UploadedFile::fake()->image('logo.png', 120, 120)])->assertSessionHasNoErrors();

    expect(($this->logos)())->toBe(1);
});

it('shows a member the workspace avatar without a way to change it', function (): void {
    $this->workspace->addMedia(UploadedFile::fake()->image('logo.png', 120, 120))->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    $member->switchWorkspace($this->workspace);

    $response = $this->actingAs($member)->get($this->page)->assertOk();

    expect($response->inertiaProps('canEdit'))->toBeFalse()
        ->and($response->inertiaProps('workspace.image'))->toBe($this->workspace->fresh()->getFilamentAvatarUrl());
    ($this->save)(['logo' => UploadedFile::fake()->image('sneaky.png', 120, 120)])->assertForbidden();
    expect($this->workspace->fresh()->getFirstMedia(Workspace::LOGO_MEDIA_COLLECTION)->file_name)->toBe('logo.png');
});
