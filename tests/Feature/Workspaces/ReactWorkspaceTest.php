<?php

declare(strict_types=1);

use App\Domain\Workspaces\Actions\SetWorkspaceLogo;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Filament\Pages\EditWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Workspaces\Controllers\WorkspaceAssistantController;
use App\Web\Workspaces\Controllers\WorkspaceController;
use App\Web\Workspaces\Controllers\WorkspaceLogoController;
use App\Web\Workspaces\Controllers\WorkspaceMembershipController;
use App\Web\Workspaces\Controllers\WorkspaceSlugController;
use App\Web\Workspaces\ViewModels\WorkspaceViewModel;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;

mutates(
    SetWorkspaceLogo::class,
    WorkspaceAssistantController::class,
    WorkspaceController::class,
    WorkspaceLogoController::class,
    WorkspaceMembershipController::class,
    WorkspaceSlugController::class,
    WorkspaceViewModel::class,
);

beforeEach(function (): void {
    Storage::fake('public');
    Notification::fake();
    Feature::define(EmailIntegration::class, true);
    config()->set('ai.providers.anthropic.key', 'test-key');

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->update(['name' => 'Quiet Hill', 'slug' => 'quiet-hill']);
    $this->foreign = User::factory()->withWorkspace()->create();
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->owner);
    $this->page = '/app/quiet-hill/workspace';
    $this->frame = '/app/quiet-hill/frame';

    $this->as = function (WorkspaceRole $role): User {
        $member = User::factory()->create();
        $this->workspace->users()->attach($member, ['role' => $role->value]);
        $member->switchWorkspace($this->workspace);
        $this->actingAs($member);

        return $member;
    };
});

it('shows the owner the name, the logo, the assistant and the deletion', function (): void {
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Workspace/General')
        ->where('workspace.name', 'Quiet Hill')
        ->where('workspace.slug', 'quiet-hill')
        ->where('workspace.logo', null)
        ->where('canEdit', true)
        ->where('webSearch', ['isOn' => true, 'isOpen' => true])
        ->where('deletion.scheduled', null)
        ->where('leaveText', null)
        ->where('menu', fn (Collection $links): bool => $links->where('isActive', true)->pluck('url')->all() === [url($this->page)]));
});

it('lets everybody else read the page and leave, and nothing more', function (WorkspaceRole $role): void {
    ($this->as)($role);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('canEdit', false)
        ->where('webSearch', null)
        ->where('deletion', null)
        ->where('leaveText', __('workspaces.modals.leave_workspace.mailbox_notice')));

    $this->putJson("{$this->frame}/workspace", ['name' => 'Taken over', 'slug' => 'taken-over'])->assertForbidden();
    $this->putJson("{$this->frame}/workspace/logo", ['logo' => UploadedFile::fake()->image('logo.png')])->assertForbidden();
    $this->putJson("{$this->frame}/workspace/logo", ['logo' => null])->assertForbidden();
    $this->putJson("{$this->frame}/workspace/assistant", ['web_search' => false])->assertForbidden();
    $this->post("{$this->frame}/deletion")->assertInertiaFlash('toast.status', 'danger');

    expect($this->workspace->refresh()->only(['name', 'slug', 'scheduled_deletion_at']))->toBe(['name' => 'Quiet Hill', 'slug' => 'quiet-hill', 'scheduled_deletion_at' => null])
        ->and($this->workspace->ai_settings->webSearch)->toBeTrue()
        ->and($this->workspace->getFirstMedia(Workspace::LOGO_MEDIA_COLLECTION))->toBeNull();
})->with(WorkspaceRole::cases());

it('says nothing of a mailbox while email is off', function (): void {
    Feature::define(EmailIntegration::class, false);
    ($this->as)(WorkspaceRole::Member);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('leaveText', __('workspaces.modals.leave_workspace.notice')));
});

it('offers no deletion of a personal workspace', function (): void {
    $this->workspace->forceFill(['personal_workspace' => true])->save();

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('deletion', null)->where('canEdit', true));
});

it('saves a new name and stays on the page', function (): void {
    $this->from($this->page)->put("{$this->frame}/workspace", ['name' => 'Loud Hill', 'slug' => 'quiet-hill'])
        ->assertRedirect($this->page)
        ->assertInertiaFlash('toast.status', 'success');

    expect($this->workspace->refresh()->only(['name', 'slug']))->toBe(['name' => 'Loud Hill', 'slug' => 'quiet-hill']);
});

it('moves to the new address, which follows the name until somebody writes one', function (array $values, string $slug): void {
    $this->withHeader('X-Inertia', 'true')->put("{$this->frame}/workspace", $values)
        ->assertConflict()
        ->assertHeader('X-Inertia-Location', url("/app/{$slug}/workspace"));

    expect($this->workspace->refresh()->slug)->toBe($slug);
})->with([
    'without an address' => [['name' => 'Loud Hill & Sons', 'slug' => null], 'loud-hill-sons'],
    'with an address' => [['name' => 'Loud Hill & Sons', 'slug' => 'sons'], 'sons'],
]);

it('refuses a name or an address that cannot be', function (array $values, string $field): void {
    $this->foreign->currentWorkspace->update(['slug' => 'in-use']);

    $this->put("{$this->frame}/workspace", ['name' => 'Quiet Hill', 'slug' => 'quiet-hill', ...$values])->assertSessionHasErrorsIn('updateWorkspaceName', $field);

    expect($this->workspace->refresh()->only(['name', 'slug']))->toBe(['name' => 'Quiet Hill', 'slug' => 'quiet-hill']);
})->with([
    'no name' => [['name' => ''], 'name'],
    'a name with a link' => [['name' => 'Win at https://evil.example'], 'name'],
    'an address in use' => [['slug' => 'in-use'], 'slug'],
    'a reserved address' => [['slug' => 'admin'], 'slug'],
    'an address with spaces' => [['slug' => 'not an address'], 'slug'],
]);

it('writes the address of a name while it is typed', function (): void {
    $this->getJson("{$this->frame}/workspace/slug?name=".urlencode('Café Müller & Co'))->assertExactJson(['slug' => 'cafe-muller-co']);
});

it('sets, keeps and takes away the logo', function (): void {
    $logo = fn (): ?string => $this->workspace->refresh()->getFirstMedia(Workspace::LOGO_MEDIA_COLLECTION)?->file_name;
    $save = fn (array $values): TestResponse => $this->put("{$this->frame}/workspace/logo", $values)->assertSessionHasNoErrors()->assertInertiaFlash('toast.status', 'success');

    $save(['logo' => UploadedFile::fake()->image('first.png', 200, 200)]);
    expect($logo())->toBe('first.png');
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('workspace.logo', $this->workspace->getFirstMediaUrl(Workspace::LOGO_MEDIA_COLLECTION)));

    $save([]);
    expect($logo())->toBe('first.png');

    $save(['logo' => null]);
    expect($logo())->toBeNull();
});

it('refuses a file that is no logo', function (Closure $file): void {
    $this->put("{$this->frame}/workspace/logo", ['logo' => $file()])->assertSessionHasErrors('logo');

    expect($this->workspace->refresh()->getMedia(Workspace::LOGO_MEDIA_COLLECTION))->toBeEmpty();
})->with([
    'a drawing that can hold a script' => [fn (): UploadedFile => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
    'a page that says it is a picture' => [function (): UploadedFile {
        file_put_contents($path = (string) tempnam(sys_get_temp_dir(), 'logo'), '<!doctype html><script>alert(1)</script>');

        return new UploadedFile($path, 'logo.png', 'image/png', test: true);
    }],
    'a picture that is too large' => [fn (): UploadedFile => UploadedFile::fake()->image('logo.png')->size(Workspace::LOGO_MAX_KILOBYTES + 1)],
]);

it('switches the web search of the assistant, and only where a model can search', function (): void {
    $this->put("{$this->frame}/workspace/assistant", ['web_search' => false])->assertInertiaFlash('toast.status', 'success');
    expect($this->workspace->refresh()->ai_settings->webSearch)->toBeFalse();

    config()->set('ai.providers.anthropic.key');
    config()->set('ai.providers.openai.key');
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('webSearch', ['isOn' => false, 'isOpen' => false]));
    $this->putJson("{$this->frame}/workspace/assistant", ['web_search' => true])->assertForbidden();

    expect($this->workspace->refresh()->ai_settings->webSearch)->toBeFalse();
});

it('plans the deletion, says when it comes and calls it off', function (): void {
    $this->from($this->page)->post("{$this->frame}/deletion")->assertRedirect($this->page)->assertInertiaFlash('toast.status', 'success');

    $day = $this->workspace->refresh()->scheduled_deletion_at?->isoFormat('LL');
    expect($day)->not->toBeNull();
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('deletion.scheduled', __('workspaces.sections.delete_workspace.scheduled_notice', ['date' => $day])));

    $this->deleteJson("{$this->frame}/deletion")->assertOk()->assertJsonPath('status', 'success');
    expect($this->workspace->refresh()->scheduled_deletion_at)->toBeNull();
});

it('lets a member leave to a page that opens', function (bool $hasAnother): void {
    $member = ($this->as)(WorkspaceRole::Member);

    if ($hasAnother) {
        $this->foreign->currentWorkspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    }

    $next = $this->withHeader('X-Inertia', 'true')->delete("{$this->frame}/workspace/membership")->assertConflict()->headers->get('X-Inertia-Location');

    expect($this->workspace->users()->whereKey($member->getKey())->exists())->toBeFalse();

    $this->flushHeaders();
    $this->actingAs($member->fresh())->followingRedirects()->get((string) $next)->assertOk();
    $this->get($this->page)->assertNotFound();
})->with(['with another workspace' => true, 'without one' => false]);

it('keeps the owner in the workspace', function (): void {
    $this->deleteJson("{$this->frame}/workspace/membership")->assertUnprocessable();

    expect($this->workspace->refresh()->user_id)->toBe($this->owner->getKey());
});

it('keeps the page and its changes from a stranger, a guest and a workspace that is not on React', function (): void {
    $save = fn (): TestResponse => $this->putJson("{$this->frame}/workspace", ['name' => 'Taken over', 'slug' => 'quiet-hill']);

    config()->set('relaticle.features.react_pages', []);
    $this->get($this->page)->assertOk()->assertSeeLivewire(EditWorkspace::class);
    $save()->assertGone();

    config()->set('relaticle.features.react_pages', [$this->workspace->getKey(), $this->foreign->current_workspace_id]);
    $this->actingAs($this->foreign)->get($this->page)->assertNotFound();
    $save()->assertNotFound();

    auth()->logout();
    $this->get($this->page)->assertRedirect(Filament::getPanel('app')->getLoginUrl());
    $save()->assertUnauthorized();

    expect($this->workspace->refresh()->name)->toBe('Quiet Hill');
});
