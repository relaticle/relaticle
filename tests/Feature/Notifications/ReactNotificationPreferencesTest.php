<?php

declare(strict_types=1);

use App\Actions\User\UpdateNotificationPreferences;
use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Web\Account\Controllers\NotificationPreferenceController;
use App\Web\Account\Requests\NotificationPreferenceRequest;
use App\Web\Account\ViewModels\NotificationsViewModel;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;

mutates(NotificationPreferenceController::class, NotificationPreferenceRequest::class, NotificationsViewModel::class, NotificationType::class, UpdateNotificationPreferences::class);

beforeEach(function (): void {
    Feature::for(null)->activate(EmailIntegration::class);
    $this->user = User::factory()->withWorkspace()->create();
    $workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->page = "/app/{$workspace->slug}/settings/notifications";
    $this->save = "/app/{$workspace->slug}/frame/account/notifications";
});

it('saves one choice and leaves the others', function (): void {
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Account/Notifications')
        ->where('digest.isOn', true)
        ->where('types.0.name', 'task_assigned')
        ->where('types.0.isOn', ['in_app' => true, 'email' => false]));

    $this->putJson($this->save, ['type' => 'task_assigned', 'channel' => 'email', 'isOn' => true])->assertExactJson(['isOn' => true]);
    $this->putJson($this->save, ['type' => 'task_digest', 'channel' => 'email', 'isOn' => false])->assertExactJson(['isOn' => false]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('digest.isOn', false)
        ->where('types.0.isOn', ['in_app' => true, 'email' => true]));
    expect($this->user->fresh()->wantsNotification(NotificationType::EmailShared, NotificationChannel::Email))->toBeTrue();
});

it('refuses a choice that is not there', function (array $choice, string $field): void {
    $this->putJson($this->save, ['type' => 'task_assigned', 'channel' => 'email', 'isOn' => true, ...$choice])->assertJsonValidationErrorFor($field);

    expect($this->user->fresh()->wantsNotification(NotificationType::TaskAssigned, NotificationChannel::Email))->toBeFalse();
})->with([
    'type' => [['type' => 'lottery'], 'type'],
    'channel' => [['channel' => 'pigeon'], 'channel'],
    'value' => [['isOn' => null], 'isOn'],
]);

it('leaves the emails out while they are switched off', function (bool $isOn, array $types): void {
    $isOn ? Feature::for(null)->activate(EmailIntegration::class) : Feature::for(null)->deactivate(EmailIntegration::class);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('types', fn (Collection $offered): bool => $offered->pluck('name')->all() === $types));
})->with([
    'on' => [true, ['task_assigned', 'email_access', 'email_shared']],
    'off' => [false, ['task_assigned']],
]);

it('starts both email rows on in each channel and turns one channel off alone', function (): void {
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('types.1.name', 'email_access')
        ->where('types.1.isOn', ['in_app' => true, 'email' => true])
        ->where('types.2.name', 'email_shared')
        ->where('types.2.isOn', ['in_app' => true, 'email' => true]));

    $this->putJson($this->save, ['type' => 'email_shared', 'channel' => 'in_app', 'isOn' => false])->assertExactJson(['isOn' => false]);

    expect($this->user->fresh()->wantsNotification(NotificationType::EmailShared, NotificationChannel::InApp))->toBeFalse()
        ->and($this->user->fresh()->wantsNotification(NotificationType::EmailShared, NotificationChannel::Email))->toBeTrue();
});
