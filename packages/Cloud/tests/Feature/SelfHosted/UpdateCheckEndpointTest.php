<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Relaticle\Cloud\SelfHosted\Http\Controllers\UpdateCheckController;
use Relaticle\Cloud\SelfHosted\Models\SelfHostedPing;

mutates(UpdateCheckController::class);

beforeEach(function (): void {
    Cache::flush();
    Http::preventStrayRequests();
    Http::fake(['api.github.com/repos/relaticle/relaticle/releases/latest' => Http::sequence()->push(['tag_name' => 'v3.15.1'])->whenEmpty(Http::response([], 503))]);
    config(['self_hosted.minimum_safe_version' => '3.14.2']);
    $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00'));
});

it('keeps one row per install per day with the version it reported last', function (): void {
    $instance = 'F0C4B1E2-6A1B-4C3D-9E8F-0A1B2C3D4E5F';

    $this->postJson(route('self-hosted.update-check'), ['instance_id' => $instance, 'version' => '3.14.1'])
        ->assertOk()
        ->assertExactJson(['latest_version' => '3.15.1', 'minimum_safe_version' => '3.14.2']);
    $this->postJson(route('self-hosted.update-check'), ['instance_id' => $instance, 'version' => '3.15.1'])->assertOk();
    $this->travelTo(CarbonImmutable::parse('2026-12-07 00:30:00'));
    $this->postJson(route('self-hosted.update-check'), ['instance_id' => $instance, 'version' => '3.15.1'])->assertOk();

    expect(SelfHostedPing::query()->orderBy('date')->get()->map->getAttributes()->all())->toBe([
        ['instance_id' => strtolower($instance), 'date' => '2026-12-06', 'version' => '3.15.1'],
        ['instance_id' => strtolower($instance), 'date' => '2026-12-07', 'version' => '3.15.1'],
    ]);
});

it('answers without a session or CSRF token and reports no safe floor when none is set', function (): void {
    config(['self_hosted.minimum_safe_version' => null]);

    $this->withHeaders(['Accept' => 'application/json'])
        ->call('POST', route('self-hosted.update-check'), ['instance_id' => fake()->uuid(), 'version' => 'main'])
        ->assertOk()
        ->assertExactJson(['latest_version' => '3.15.1', 'minimum_safe_version' => null])
        ->assertCookieMissing(config('session.cookie'));
});

it('refuses a ping without a valid instance id or version', function (array $payload, string $field): void {
    $this->postJson(route('self-hosted.update-check'), $payload)->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(SelfHostedPing::query()->count())->toBe(0);
})->with([
    'no id' => [['version' => '3.14.1'], 'instance_id'],
    'id that is not a uuid' => [['instance_id' => 'my-server', 'version' => '3.14.1'], 'instance_id'],
    'no version' => [['instance_id' => '7f1d1d4e-1c2b-4f9a-8d7e-6c5b4a392817'], 'version'],
    'version with markup' => [['instance_id' => '7f1d1d4e-1c2b-4f9a-8d7e-6c5b4a392817', 'version' => '<b>3</b>'], 'version'],
]);

it('keeps answering with the last release it read when GitHub fails', function (): void {
    $this->postJson(route('self-hosted.update-check'), ['instance_id' => fake()->uuid(), 'version' => '3.14.1'])
        ->assertJsonPath('latest_version', '3.15.1');

    Cache::forget('github_latest_release');

    $this->postJson(route('self-hosted.update-check'), ['instance_id' => fake()->uuid(), 'version' => '3.14.1'])
        ->assertOk()
        ->assertJsonPath('latest_version', '3.15.1');
});
