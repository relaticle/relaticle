<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use Illuminate\Support\Facades\Cache;
use Relaticle\Sequences\Contracts\WordingAssistant;

final readonly class WordingRequest
{
    public const int TTL_MINUTES = 15;

    // German takes the most tokens: a rewrite of this length used 3,251 of the 4,000 SequenceWriter allows.
    public const int TEXT_MAX_LENGTH = 5000;

    /** @var array<string, list<string>> */
    public const array FIELDS = ['email' => ['subject', 'body', 'notes'], 'note' => ['body'], 'call' => ['notes'], 'task' => ['notes'], 'update' => []];

    /** @param  list<string>  $variables */
    public function __construct(
        public string $id,
        public string $workspaceId,
        public string $userId,
        public string $sequenceId,
        public string $stepId,
        public string $kind,
        public string $field,
        public string $revision,
        public string $instruction,
        public string $text,
        public array $variables,
    ) {}

    public static function revisionOf(int $sequenceRevision, string $fieldText): string
    {
        return $sequenceRevision.':'.hash('sha256', $fieldText);
    }

    public function cacheKey(): string
    {
        return self::keyFor($this->id);
    }

    public static function keyFor(string $id): string
    {
        return "sequences:wording:$id";
    }

    // False once the person closed, dropped or lost the request: nobody will read a result.
    public function awaited(): bool
    {
        $waiting = Cache::get($this->cacheKey());

        return is_array($waiting) && ($waiting['state'] ?? null) === WordingAssistant::PENDING;
    }

    /** @return array{workspace_id: string, user_id: string, sequence_id: string, step_id: string, field: string, revision: string} */
    public function names(): array
    {
        return ['workspace_id' => $this->workspaceId, 'user_id' => $this->userId, 'sequence_id' => $this->sequenceId,
            'step_id' => $this->stepId, 'field' => $this->field, 'revision' => $this->revision];
    }
}
