<?php

declare(strict_types=1);

use App\Features\EmailIntegration;
use App\Models\People;
use App\Models\User;
use App\Web\Records\Presenters\RecordPageProps;
use App\Web\Records\Presenters\RecordTabs;
use App\Web\Records\ViewModels\RecordPageViewModel;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Policies\EmailPolicy;
use Relaticle\EmailIntegration\Policies\MeetingPolicy;

mutates(EmailIntegration::class, EmailPolicy::class, MeetingPolicy::class, RecordTabs::class, RecordPageProps::class, RecordPageViewModel::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
});

it('resolves active when the config flag is enabled', function (): void {
    config()->set('relaticle.features.email_integration', true);
    Feature::flushCache();

    expect(Feature::active(EmailIntegration::class))->toBeTrue();
});

it('resolves inactive when the config flag is disabled', function (): void {
    config()->set('relaticle.features.email_integration', false);
    Feature::flushCache();

    expect(Feature::active(EmailIntegration::class))->toBeFalse();
});

it('defaults to inactive when no config or env override is set', function (): void {
    config()->set('relaticle.features.email_integration', (bool) env('RELATICLE_FEATURE_EMAIL_INTEGRATION', false));
    Feature::flushCache();

    expect(Feature::active(EmailIntegration::class))
        ->toBe((bool) env('RELATICLE_FEATURE_EMAIL_INTEGRATION', false));
});

it('forbids listing emails when the feature is inactive', function (): void {
    Feature::deactivate(EmailIntegration::class);

    expect($this->user->can('viewAny', Email::class))->toBeFalse();
});

it('forbids listing meetings when the feature is inactive', function (): void {
    Feature::deactivate(EmailIntegration::class);

    expect($this->user->can('viewAny', Meeting::class))->toBeFalse();
});

it('forbids listing emails when the viewer has no verified email', function (): void {
    Feature::activate(EmailIntegration::class);

    $unverified = User::factory()->unverified()->withWorkspace()->create();

    $this->actingAs($unverified);

    expect($unverified->can('viewAny', Email::class))->toBeFalse();
});

it('forbids listing meetings when the viewer has no verified email', function (): void {
    Feature::activate(EmailIntegration::class);

    $unverified = User::factory()->unverified()->withWorkspace()->create();

    $this->actingAs($unverified);

    expect($unverified->can('viewAny', Meeting::class))->toBeFalse();
});

it('shows the emails and meetings of a person only while email is on', function (bool $isOn): void {
    $isOn ? Feature::activate(EmailIntegration::class) : Feature::deactivate(EmailIntegration::class);
    $person = People::factory()->recycle([$this->user, $this->user->currentWorkspace])->create();
    $page = ['workspace' => $this->user->currentWorkspace, 'records' => 'people', 'record' => $person];

    $this->get(route('app.people.view', ['workspace' => $this->user->currentWorkspace, 'record' => $person]))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('hasEmail', $isOn)
        ->where('tabs', fn (Collection $tabs): bool => $tabs->pluck('name')->intersect(['emails', 'meetings'])->values()->all() === ($isOn ? ['emails', 'meetings'] : [])));

    $this->get(route('app.records.emails.index', $page))->assertStatus($isOn ? 200 : 403);
    $this->get(route('app.records.meetings.index', $page))->assertStatus($isOn ? 200 : 403);
})->with(['on' => true, 'off' => false]);

it('opens no email template while email is off', function (): void {
    $template = EmailTemplate::factory()->create(['workspace_id' => $this->user->current_workspace_id, 'created_by' => $this->user->getKey()]);
    $url = route('app.frame.composer.templates.edit', ['workspace' => $this->user->currentWorkspace, 'template' => $template]);
    $this->getJson($url)->assertOk();

    Feature::deactivate(EmailIntegration::class);

    $this->getJson($url)->assertNotFound();
    $this->postJson(route('app.frame.composer.templates.store', $this->user->currentWorkspace), ['name' => 'New', 'subject' => 'New', 'body_html' => '<p>New</p>'])->assertNotFound();
    expect(EmailTemplate::query()->count())->toBe(1);
});
