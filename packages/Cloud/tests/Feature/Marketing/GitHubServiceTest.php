<?php

declare(strict_types=1);

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Relaticle\Cloud\Marketing\Services\GitHubService;

mutates(GitHubService::class);

beforeEach(function (): void {
    // Create a new instance of the service for each test
    $this->service = new GitHubService;

    // Clear any cached values before each test
    Cache::forget('github_stars_Relaticle_relaticle');
    Cache::forget('github_stars_Relaticle_relaticle_last_good');
});

it('gets stars count from GitHub API', function (): void {
    // Mock HTTP response
    Http::fake([
        'api.github.com/repos/Relaticle/relaticle' => Http::response([
            'stargazers_count' => 125,
        ], 200),
    ]);

    // Call the service
    $result = $this->service->getStarsCount('Relaticle', 'relaticle');

    // Assert the result
    expect($result)->toBe(125);

    // Verify the HTTP request was made
    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api.github.com/repos/Relaticle/relaticle' &&
               $request->hasHeader('Accept', 'application/vnd.github.v3+json');
    });
});

it('uses cached stars count on subsequent calls', function (): void {
    // Mock HTTP response
    Http::fake([
        'api.github.com/repos/Relaticle/relaticle' => Http::response([
            'stargazers_count' => 125,
        ], 200),
    ]);

    // First call should hit the API
    $firstResult = $this->service->getStarsCount('Relaticle', 'relaticle');
    expect($firstResult)->toBe(125);

    // Verify the API was called
    Http::assertSentCount(1);

    // Second call should use the cache and not hit the API again
    $secondResult = $this->service->getStarsCount('Relaticle', 'relaticle');
    expect($secondResult)->toBe(125);

    // Still only 1 call total
    Http::assertSentCount(1);
});

it('returns 0 when API call fails', function (): void {
    // Mock HTTP failure response
    Http::fake([
        'api.github.com/repos/Relaticle/relaticle' => Http::response(null, 500),
    ]);

    // Call the service
    $result = $this->service->getStarsCount();

    // Should return 0 on failure
    expect($result)->toBe(0);
});

it('returns 0 when API throws exception', function (): void {
    // Mock HTTP exception
    Http::fake(function (): never {
        throw new Exception('Network error');
    });

    // Call the service
    $result = $this->service->getStarsCount();

    // Should return 0 on exception
    expect($result)->toBe(0);
});

it('formats small numbers as plain numbers', function (): void {
    // Mock HTTP response
    Http::fake([
        'api.github.com/repos/Relaticle/relaticle' => Http::response([
            'stargazers_count' => 42,
        ], 200),
    ]);

    // Call the service
    $result = $this->service->getFormattedStarsCount('Relaticle', 'relaticle');

    // For small numbers, should return as is
    expect($result)->toBe('42');
});

it('uses abbreviation for large star counts', function (): void {
    // Mock HTTP response with large value
    Http::fake([
        'api.github.com/repos/Relaticle/relaticle' => Http::response([
            'stargazers_count' => 12500,
        ], 200),
    ]);

    // Call the service
    $result = $this->service->getFormattedStarsCount('Relaticle', 'relaticle');

    // Should be abbreviated
    expect($result)->toBe('12.5K');
});

it('returns int even when cache contains string value', function (): void {
    // Simulate cache containing a string (as might happen from serialization)
    Cache::put('github_stars_Relaticle_relaticle', '125', now()->addMinutes(15));

    $result = $this->service->getStarsCount('Relaticle', 'relaticle');

    expect($result)->toBe(125)->toBeInt();
});

it('keeps the last good stars count when GitHub rate-limits the next fetch', function (): void {
    Http::fake([
        'api.github.com/repos/Relaticle/relaticle' => Http::sequence()
            ->push(['stargazers_count' => 1522])
            ->push(['message' => 'API rate limit exceeded'], 403),
    ]);

    expect($this->service->getStarsCount())->toBe(1522);

    Cache::forget('github_stars_Relaticle_relaticle');

    expect($this->service->getStarsCount())->toBe(1522);
});

it('gives up on GitHub within a few seconds so a cold cache cannot stall the page', function (): void {
    Http::fake(function (Request $request, array $options): PromiseInterface {
        expect($options['connect_timeout'])->toBe(2)
            ->and($options['timeout'])->toBe(3);

        return Http::response(['stargazers_count' => 1800]);
    });

    expect($this->service->getStarsCount())->toBe(1800);
});
