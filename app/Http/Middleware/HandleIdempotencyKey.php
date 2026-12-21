<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

final readonly class HandleIdempotencyKey
{
    private const int TTL_HOURS = 24;

    private const int LOCK_SECONDS = 30;

    private const int MAX_KEY_LENGTH = 255;

    public function __construct(
        private CurrentWorkspace $currentWorkspace,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->appliesTo($request)) {
            return $next($request);
        }

        $rawKey = $request->header('Idempotency-Key');

        if ($rawKey === null) {
            return $next($request);
        }

        $key = trim($rawKey);

        if ($key === '' || mb_strlen($key) > self::MAX_KEY_LENGTH) {
            return response()->json([
                'message' => 'Idempotency-Key must be between 1 and 255 characters.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $cacheKey = $this->cacheKey($request, $key);
        $fingerprint = $this->payloadFingerprint($request);
        $lock = Cache::lock("{$cacheKey}:lock", self::LOCK_SECONDS);

        if (! $lock->get()) {
            return response()->json([
                'message' => 'A request with this Idempotency-Key is already in progress.',
            ], Response::HTTP_CONFLICT, ['Retry-After' => '1']);
        }

        try {
            $cached = Cache::get($cacheKey);

            if (is_array($cached)) {
                return $this->replay($cached, $fingerprint, $key);
            }

            $response = $next($request);

            if ($response->isSuccessful()) {
                Cache::put($cacheKey, [
                    'fingerprint' => $fingerprint,
                    'status' => $response->getStatusCode(),
                    'content' => (string) $response->getContent(),
                    'content_type' => (string) $response->headers->get('Content-Type', 'application/json'),
                ], now()->addHours(self::TTL_HOURS));

                $response->headers->set('Idempotency-Key', $key);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function appliesTo(Request $request): bool
    {
        if (! $request->isMethod('POST')) {
            return false;
        }

        $routeName = (string) $request->route()?->getName();

        return ! str_ends_with($routeName, '.query');
    }

    private function cacheKey(Request $request, string $key): string
    {
        $scope = (string) ($this->currentWorkspace->get()?->getKey() ?? $request->user()?->getAuthIdentifier());

        return 'api:idempotency:'.hash('sha256', implode('|', [
            $scope,
            $request->method(),
            $request->path(),
            $key,
        ]));
    }

    private function payloadFingerprint(Request $request): string
    {
        $payload = $this->canonicalize($request->all());

        return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function canonicalize(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->canonicalize($value);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $cached
     */
    private function replay(array $cached, string $fingerprint, string $key): Response
    {
        if (($cached['fingerprint'] ?? null) !== $fingerprint) {
            return response()->json([
                'message' => 'Idempotency-Key has already been used with a different request payload.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response(
            (string) ($cached['content'] ?? ''),
            (int) ($cached['status'] ?? Response::HTTP_OK),
            [
                'Content-Type' => (string) ($cached['content_type'] ?? 'application/json'),
                'Idempotency-Key' => $key,
                'Idempotency-Replayed' => 'true',
            ],
        );
    }
}
