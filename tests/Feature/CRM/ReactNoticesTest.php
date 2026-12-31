<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Frame\Controllers\NoticeController;
use App\Web\Frame\Enums\Notice;
use App\Web\Frame\Support\ErrorPages;
use App\Web\Frame\ViewModels\NoticeViewModel;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia;

mutates(ErrorPages::class, NoticeController::class, NoticeViewModel::class, Notice::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', ['guests', $this->workspace->getKey()]);
    Route::middleware(['web', 'auth'])->match(['GET', 'POST'], 'fails/{status}', fn (int $status): never => abort($status));
});

function drawsNotice(TestResponse $response, string $notice): TestResponse
{
    return $response->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Steps/Notice')->where('notice', $notice));
}

it('opens a notice in place of a page that fails', function (int $status, string $notice, string $heading): void {
    $this->actingAs($this->user);

    drawsNotice($this->get("/fails/{$status}")->assertStatus($status), $notice)
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('strings.heading', $heading)
            ->where('app', url()->getAppUrl())
            ->missing('frame'));
})->with([
    [401, 'signed_out', 'You are signed out'],
    [403, 'forbidden', 'You cannot open this page'],
    [404, 'not_found', 'Page not found'],
    [410, 'gone', 'This is no longer here'],
    [419, 'expired', 'This page was open for too long'],
    [429, 'throttled', 'Too Many Requests'],
]);

it('leaves an error of the app itself without a page that needs the app', function (int $status): void {
    $this->actingAs($this->user)->get("/fails/{$status}")->assertStatus($status)->assertDontSee('data-page', false);
})->with([500, 503]);

it('drops the frame a page shared before it failed', function (): void {
    $this->actingAs($this->user);

    drawsNotice($this->get("/app/{$this->workspace->slug}/companies/none")->assertNotFound(), 'not_found')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->missing('frame'));
});

it('leaves the open page where it is when only a part of it fails', function (): void {
    $this->actingAs($this->user);

    foreach ([[Header::INERTIA => 'true'], ['Sec-Fetch-Dest' => 'image'], ['Sec-Fetch-Dest' => 'empty']] as $headers) {
        $this->get('/fails/404', $headers)->assertNotFound()->assertHeaderMissing(Header::INERTIA)->assertDontSee('data-page', false);
    }

    $this->getJson('/fails/404')->assertNotFound()->assertJsonStructure(['message']);
});

it('tells how long a throttled person waits', function (): void {
    $url = route('mail.unsubscribe', ['user' => $this->user, 'type' => 'task_digest', 'signature' => 'x']);
    $this->freezeTime();

    foreach (range(1, 30) as $ignored) {
        $this->get($url)->assertForbidden();
    }

    drawsNotice($this->get($url)->assertTooManyRequests()->assertHeader('Retry-After', 60), 'throttled')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('strings.text', __('notifications.throttled.body', ['seconds' => 60])));
});

it('meets a guest in the app and behind our links', function (): void {
    drawsNotice($this->get('/app/no/such/page')->assertNotFound(), 'not_found');
    drawsNotice($this->get('/auth/redirect/nobody')->assertNotFound(), 'not_found');
    drawsNotice($this->get("/impersonate/{$this->user->id}?signature=x")->assertForbidden(), 'forbidden');
    drawsNotice($this->get('/filament/exports/1/download')->assertUnauthorized(), 'signed_out');

    Route::middleware(['web', 'guest'])->post('signs-in', fn (): never => abort(419));
    drawsNotice($this->post('/signs-in')->assertStatus(419), 'expired');

    config()->set('app.app_panel_domain', 'app.example.com');
    drawsNotice($this->get('http://app.example.com/no-such-page')->assertNotFound(), 'not_found');
});

it('leaves the website, and everybody without React, the page they had', function (): void {
    $this->get('/no-such-page')->assertNotFound()->assertDontSee('data-page', false);

    config()->set('relaticle.features.react_pages', []);

    $this->get('/app/no/such/page')->assertNotFound()->assertDontSee('data-page', false);
    $this->actingAs($this->user)->get('/fails/403')->assertForbidden()->assertDontSee('data-page', false);
});
