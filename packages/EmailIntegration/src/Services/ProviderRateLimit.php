<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use Google\Service\Exception as GoogleServiceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Per-mailbox cooldown for Gmail/Graph user-rate limits and outages. One 429 on a
 * connected account must park every other fetch for that mailbox until Retry-After,
 * or workers keep calling the API and Google slides the lock forward.
 */
final readonly class ProviderRateLimit
{
    private const int MIN_SECONDS = 10;

    private const int MAX_SECONDS = 1800;

    private const int FALLBACK_SECONDS = 60;

    public static function remainingSeconds(string $accountId): ?int
    {
        $until = Cache::get(self::key($accountId));

        if (! is_numeric($until)) {
            return null;
        }

        $remaining = (int) $until - now()->getTimestamp();

        return $remaining > 0 ? $remaining : null;
    }

    public static function trip(string $accountId, int $seconds): void
    {
        $seconds = self::clamp($seconds);

        Cache::put(self::key($accountId), now()->addSeconds($seconds)->getTimestamp(), $seconds);
    }

    public static function retryAfterSeconds(Throwable $exception): ?int
    {
        $current = $exception;

        while ($current instanceof Throwable) {
            $seconds = self::secondsFor($current);

            if ($seconds !== null) {
                return $seconds;
            }

            $current = $current->getPrevious();
        }

        return null;
    }

    public static function outageSeconds(Throwable $exception): ?int
    {
        $current = $exception;

        while ($current instanceof Throwable) {
            if (self::isUnreachable($current) || self::isTokenRefreshOutage($current) || self::isHtmlBadRequest($current) || self::isGooglePreconditionFailure($current) || (self::httpStatus($current) ?? 0) >= 500) {
                return self::clamp(self::headerSeconds($current) ?? self::FALLBACK_SECONDS);
            }

            $current = $current->getPrevious();
        }

        return null;
    }

    private static function isUnreachable(Throwable $exception): bool
    {
        return $exception instanceof ConnectionException || $exception instanceof NetworkExceptionInterface;
    }

    private static function isHtmlBadRequest(Throwable $exception): bool
    {
        if (! $exception instanceof RequestException || $exception->response->status() !== 400) {
            return false;
        }

        return str_contains($exception->response->header('Content-Type'), 'text/html')
            || str_starts_with(ltrim($exception->response->body()), '<');
    }

    // Gmail answers "Precondition check failed." now and then and succeeds on the next run.
    // HandlesProviderFailures classifies a switched-off mail service before it asks here.
    private static function isGooglePreconditionFailure(Throwable $exception): bool
    {
        return $exception instanceof GoogleServiceException
            && in_array('failedPrecondition', array_column($exception->getErrors() ?? [], 'reason'), true);
    }

    private static function isTokenRefreshOutage(Throwable $exception): bool
    {
        return str_starts_with($exception->getMessage(), 'internal_failure');
    }

    private static function secondsFor(Throwable $exception): ?int
    {
        if (! self::isRateLimit($exception)) {
            return null;
        }

        $fromHeader = self::headerSeconds($exception);

        if ($fromHeader !== null) {
            return self::clamp($fromHeader);
        }

        $message = $exception->getMessage();

        if (preg_match('/Retry after (\d{4}-\d{2}-\d{2}T[\d:.]+Z)/i', $message, $matches) === 1) {
            $until = Date::parse($matches[1]);
            $seconds = $until->getTimestamp() - now()->getTimestamp();

            return self::clamp($seconds > 0 ? $seconds : self::FALLBACK_SECONDS);
        }

        return self::clamp(self::FALLBACK_SECONDS);
    }

    private static function isRateLimit(Throwable $exception): bool
    {
        $status = self::httpStatus($exception);

        if ($status === 429) {
            return true;
        }

        if ($status !== 403) {
            return false;
        }

        $message = strtolower($exception->getMessage());

        return str_contains($message, 'ratelimitexceeded')
            || str_contains($message, 'rate limit exceeded');
    }

    private static function headerSeconds(Throwable $exception): ?int
    {
        $value = self::retryAfterHeader($exception);

        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        $until = Date::parse($value);
        $seconds = $until->getTimestamp() - now()->getTimestamp();

        return $seconds > 0 ? $seconds : self::FALLBACK_SECONDS;
    }

    private static function retryAfterHeader(Throwable $exception): ?string
    {
        if ($exception instanceof RequestException) {
            $header = $exception->response->header('Retry-After');

            return $header !== '' ? $header : null;
        }

        if (! method_exists($exception, 'getResponse')) {
            return null;
        }

        $response = $exception->getResponse();

        if (! $response instanceof ResponseInterface) {
            return null;
        }

        $header = $response->getHeaderLine('Retry-After');

        return $header !== '' ? $header : null;
    }

    // A 4xx answer is the provider saying it did not take the request. A timeout or a 5xx says nothing either way,
    // and neither does an exception that carries no answer: its code is not a status.
    public static function refused(Throwable $exception): bool
    {
        $status = self::answer($exception);

        return $status !== null && $status >= 400 && $status < 500 && $status !== 408;
    }

    private static function httpStatus(Throwable $exception): ?int
    {
        $code = $exception->getCode();

        return self::answer($exception) ?? (is_int($code) && $code >= 100 && $code < 600 ? $code : null);
    }

    // The status of a response the provider gave. A provider SDK reports it as the code of its own exception.
    private static function answer(Throwable $exception): ?int
    {
        if ($exception instanceof RequestException) {
            return $exception->response->status();
        }

        if (method_exists($exception, 'getResponse')) {
            $response = $exception->getResponse();

            if ($response instanceof ResponseInterface) {
                return $response->getStatusCode();
            }
        }

        return $exception instanceof GoogleServiceException ? $exception->getCode() : null;
    }

    private static function clamp(int $seconds): int
    {
        return max(self::MIN_SECONDS, min(self::MAX_SECONDS, $seconds));
    }

    private static function key(string $accountId): string
    {
        return "email-integration:provider-rate-limit:{$accountId}";
    }
}
