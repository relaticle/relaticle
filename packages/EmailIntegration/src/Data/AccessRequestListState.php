<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;

/**
 * Which access requests a member asks to see. `only` is one request they sent, opened from a notification.
 * Without a `sort` the newest come first.
 */
final readonly class AccessRequestListState
{
    public const string OUTGOING = 'outgoing';

    /**
     * @param  'asc'|'desc'|null  $sort
     */
    public function __construct(
        public bool $isSent = false,
        public ?string $only = null,
        public string $search = '',
        public ?EmailAccessRequestStatus $status = null,
        public ?string $sort = null,
        public int $page = 1,
        public int $perPage = 25,
    ) {}
}
