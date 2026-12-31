<?php

declare(strict_types=1);

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Models\User;
use App\Web\Account\Controllers\AccessTokenController;
use App\Web\Account\Controllers\NotificationPreferenceController;
use App\Web\Account\Controllers\ProfileController;
use App\Web\Account\Controllers\SecurityController;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

mutates(AccessTokenController::class, NotificationPreferenceController::class, ProfileController::class, SecurityController::class);
pest()->group('webkit');

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);
    $workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $this->settings = "/app/{$workspace->slug}/settings";
});

it('turns two-factor on with the password and a code from the app', function (): void {
    $page = visitAs($this->user, "{$this->settings}/security", 1440, 900)
        ->click(byRole('button', 'Turn on'))
        ->fill('[role=dialog] input[type=password]', 'wrong')
        ->click(byRole('button', 'Continue'))
        ->assertSee('The provided password is incorrect.')
        ->fill('[role=dialog] input[type=password]', 'password')
        ->click(byRole('button', 'Continue'))
        ->assertSee('Set up your authenticator app');

    $secret = Fortify::currentEncrypter()->decrypt($this->user->fresh()->two_factor_secret);

    $page->typeSlowly(byRole('textbox', 'Six-digit code'), resolve(Google2FA::class)->getCurrentOtp($secret), 20)
        ->click(byRole('button', 'Verify and turn on'))
        ->assertSee($this->user->fresh()->recoveryCodes()[0]);

    expect($this->user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    $page->click(byRole('button', 'I have saved my recovery codes'))
        ->assertMissing('[role=dialog]')
        ->assertPresent(byRole('button', 'Turn off'))
        ->assertNoJavaScriptErrors();
});

it('shows a new token once and asks before it deletes one, on a phone', function (): void {
    $this->user->createToken('Old key', ['read'], null, $this->user->current_workspace_id);
    $names = '[...document.querySelectorAll("[aria-label=\"Manage Access Tokens\"] li p:first-child")].map((name) => name.textContent)';

    visitAs($this->user, "{$this->settings}/access-tokens", 320, 568)
        ->fill(byRole('textbox', 'Token Name'), 'Zapier')
        ->click(byRole('button', 'Create'))
        ->assertSee('it won\'t be shown again')
        ->assertScript('document.querySelector("[role=dialog] input").value.length', 48)
        ->click(byRole('button', 'Close').' >> nth=1')
        ->assertMissing('[role=dialog]')
        ->assertScript($names, ['Old key', 'Zapier'])
        ->click(byRole('button', 'Delete Old key'))
        ->click(byRole('button', 'Cancel'))
        ->assertScript($names, ['Old key', 'Zapier'])
        ->click(byRole('button', 'Delete Old key'))
        ->click(byRole('button', 'Delete'))
        ->assertScript($names, ['Zapier'])
        ->fill('input[type=search]', 'nothing')
        ->assertSee('No search results found.')
        ->assertScript('document.documentElement.scrollWidth', 320)
        ->assertNoJavaScriptErrors();
});

it('puts a notification back when the save is lost', function (): void {
    $box = inRole('group', 'Task Assignments', '[role=checkbox] >> nth=1');
    $isOn = fn (): bool => $this->user->fresh()->wantsNotification(NotificationType::TaskAssigned, NotificationChannel::Email);
    $states = '[...document.querySelector("[role=group]").querySelectorAll("[role=checkbox]")].map((box) => box.ariaChecked)';

    $page = visitAs($this->user, "{$this->settings}/notifications", 1440, 900)
        ->assertScript($states, ['true', 'false'])
        ->click($box)
        ->assertScript($states, ['true', 'true'])
        ->wait(1);
    expect($isOn())->toBeTrue();

    $page->script('void (window.fetch = () => Promise.reject(new TypeError("Failed to fetch")))');
    $page->click($box)
        ->assertScript($states, ['true', 'true']);
    expect($isOn())->toBeTrue();
});

it('saves the name and the photo, and a new email only after the password', function (): void {
    Notification::fake();
    Storage::fake('public');
    $photo = UploadedFile::fake()->image('ada.png', 600, 400);

    visitAs($this->user, "{$this->settings}/profile", 1440, 900)
        ->fill(byRole('textbox', 'Name'), 'Ada King')
        ->fill(byRole('textbox', 'Email'), 'ada.new@example.com')
        ->attach('input[type=file]', $photo->getPathname())
        ->click(byRole('button', 'Save'))
        ->assertSee('We will send a verification link to ada.new@example.com.')
        ->fill('[role=dialog] input[type=password]', 'password')
        ->click(byRole('button', 'Confirm'))
        ->assertSee('Email address change request sent')
        ->assertValue(byRole('textbox', 'Email'), 'ada@example.com')
        ->assertValue(byRole('textbox', 'Name'), 'Ada King')
        ->assertNoJavaScriptErrors();

    expect($this->user->fresh()->only(['name', 'email']))->toBe(['name' => 'Ada King', 'email' => 'ada@example.com']);
    Storage::disk('public')->assertExists($this->user->fresh()->profile_photo_path);
});
