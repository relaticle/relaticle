<?php

declare(strict_types=1);

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Http\Controllers\Mail\UnsubscribeController;
use App\Models\User;
use App\Web\Account\Controllers\UnsubscribeController as ReactUnsubscribeController;
use App\Web\Account\ViewModels\UnsubscribeViewModel;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;

mutates(UnsubscribeController::class, ReactUnsubscribeController::class, UnsubscribeViewModel::class);

function digestUnsubscribeUrl(User $user): string
{
    return URL::signedRoute('mail.unsubscribe', ['user' => $user->id, 'type' => NotificationType::TaskDigest->value]);
}

it('rejects an unsigned url', function (): void {
    $user = User::factory()->create();

    $this->post(route('mail.unsubscribe.store', ['user' => $user->id, 'type' => 'task_digest']))->assertForbidden();

    expect($user->fresh()->wantsNotification(NotificationType::TaskDigest, NotificationChannel::Email))->toBeTrue();
});

it('rejects a signature copied onto another user', function (): void {
    $user = User::factory()->create();
    $victim = User::factory()->create();

    $tampered = str_replace("/{$user->id}/", "/{$victim->id}/", digestUnsubscribeUrl($user));

    $this->post($tampered)->assertForbidden();

    expect($victim->fresh()->wantsNotification(NotificationType::TaskDigest, NotificationChannel::Email))->toBeTrue();
});

it('turns the digest off on a one-click post', function (): void {
    $user = User::factory()->create();

    $this->post(digestUnsubscribeUrl($user), ['List-Unsubscribe' => 'One-Click'])->assertOk();

    expect($user->fresh()->wantsNotification(NotificationType::TaskDigest, NotificationChannel::Email))->toBeFalse();
});

it('returns the confirmation page when the post is not a one-click unsubscribe', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com']);

    $this->post(digestUnsubscribeUrl($user))
        ->assertOk()
        ->assertSee(__('mail.unsubscribe.done_heading'))
        ->assertSee(__('mail.unsubscribe.done_body', ['email' => 'ada@example.com']));
});

it('is idempotent', function (): void {
    $user = User::factory()->create();

    $this->post(digestUnsubscribeUrl($user))->assertOk();
    $this->post(digestUnsubscribeUrl($user))->assertOk();

    expect($user->fresh()->wantsNotification(NotificationType::TaskDigest, NotificationChannel::Email))->toBeFalse();
});

it('shows a confirmation page on get', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com']);

    $this->get(digestUnsubscribeUrl($user))
        ->assertOk()
        ->assertSee(__('mail.unsubscribe.heading'))
        ->assertSee('ada@example.com');
});

it('rejects a type that has no email unsubscribe', function (): void {
    $user = User::factory()->create();

    $this->get(URL::signedRoute('mail.unsubscribe', ['user' => $user->id, 'type' => 'task_assigned']))->assertNotFound();
});

it('sends a no-referrer policy so the signed url never leaks through outbound links', function (): void {
    $user = User::factory()->create();

    $this->get(digestUnsubscribeUrl($user))
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

describe('in React', function (): void {
    beforeEach(fn () => config()->set('relaticle.features.react_pages', ['guests']));

    it('asks first, and says so once the digest is off', function (): void {
        $user = User::factory()->withWorkspace()->create(['email' => 'ada@example.com']);
        $url = digestUnsubscribeUrl($user);
        $settings = route('filament.app.settings.pages.notifications', ['tenant' => $user->currentWorkspace->slug]);

        $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Steps/Unsubscribe')
            ->where('action', $url)
            ->where('settings', $settings)
            ->where('strings.heading', __('mail.unsubscribe.heading'))
            ->where('strings.text', __('mail.unsubscribe.body', ['email' => 'ada@example.com'])));
        expect($user->fresh()->wantsNotification(NotificationType::TaskDigest, NotificationChannel::Email))->toBeTrue();

        $isOff = fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Steps/Unsubscribe')
            ->where('action', null)
            ->where('settings', $settings)
            ->where('strings.heading', __('mail.unsubscribe.done_heading'))
            ->where('strings.text', __('mail.unsubscribe.done_body', ['email' => 'ada@example.com']));

        $this->post($url)->assertOk()->assertInertia($isOff);
        expect($user->fresh()->wantsNotification(NotificationType::TaskDigest, NotificationChannel::Email))->toBeFalse();
        $this->get($url)->assertInertia($isOff);
    });

    it('answers a mail program with nothing to read', function (): void {
        $user = User::factory()->create();

        expect($this->post(digestUnsubscribeUrl($user), ['List-Unsubscribe' => 'One-Click'])->assertOk()->getContent())->toBe('')
            ->and($user->fresh()->wantsNotification(NotificationType::TaskDigest, NotificationChannel::Email))->toBeFalse();
    });

    it('changes nothing for a link that is not ours', function (): void {
        $user = User::factory()->create();
        $victim = User::factory()->create();

        $this->post(str_replace("/{$user->id}/", "/{$victim->id}/", digestUnsubscribeUrl($user)))->assertForbidden();

        expect($victim->fresh()->wantsNotification(NotificationType::TaskDigest, NotificationChannel::Email))->toBeTrue();
    });
});
