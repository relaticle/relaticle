<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Data;

/**
 * Which columns of an import are being checked right now, and which checks failed.
 */
final readonly class ValidationState
{
    public const string MATCHES = '__match_resolution';

    public const string REENTRY = '__reentry';

    /**
     * @param  array<array-key, string>  $batchIds  column of the file => the batch that checks it
     * @param  array<array-key, bool>  $failed
     */
    public function __construct(public array $batchIds = [], public array $failed = []) {}

    /** Another process holds the rows, so no check could start. */
    public static function locked(): self
    {
        return new self(failed: [self::REENTRY => true]);
    }

    public function isLocked(): bool
    {
        return isset($this->failed[self::REENTRY]);
    }

    public function withBatch(string $source, string $batchId): self
    {
        $batchIds = $this->batchIds;
        $batchIds[$source] = $batchId;

        $failed = $this->failed;
        unset($failed[$source]);

        return new self($batchIds, $failed);
    }

    /** Whether something still runs that can finish by itself. */
    public function isRunning(): bool
    {
        return array_diff_key($this->batchIds, $this->failed) !== [];
    }

    public function isValidating(): bool
    {
        return array_diff_key($this->batchIds, [self::MATCHES => true]) !== [];
    }

    public function isColumnValidating(string $source): bool
    {
        return isset($this->batchIds[$source]) && ! isset($this->failed[$source]);
    }

    public function allowsPreview(): bool
    {
        return ! $this->isValidating() && $this->failed === [];
    }
}
