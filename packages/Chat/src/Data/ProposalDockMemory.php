<?php

declare(strict_types=1);

namespace Relaticle\Chat\Data;

use Relaticle\Chat\Models\PendingAction;

/**
 * What one request to the approval card collects: the news for the chat, the refusals, and the reads it repeats.
 */
final class ProposalDockMemory
{
    /** @var list<array{name: string, detail: array<array-key, mixed>}> */
    public array $events = [];

    /** @var array<string, string> */
    public array $errors = [];

    /** @var list<PendingAction>|null */
    public ?array $steps = null;

    /** @var array<string, array<int, non-empty-list<ProposalConflict>>>|null */
    public ?array $overwrites = null;

    /** @var array<string, list<string>> */
    public array $editableCodes = [];
}
