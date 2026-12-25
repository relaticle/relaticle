<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use App\Enums\CrmEntity;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
final class BatchInput extends Data
{
    /** @param array<string, string> $sources the type of each selected record, by its id */
    public function __construct(
        public readonly array $sources,
        public readonly ?string $startsOn = null,
        public readonly ?string $mailboxId = null,
    ) {}

    public function onlyPeople(): bool
    {
        return array_unique(array_values($this->sources)) === [CrmEntity::People->value];
    }

    public function record(string $id, string $ownerId, int $previewAt, ?string $recipientId = null, ?string $target = null, ?string $approval = null): EnrollmentInput
    {
        return new EnrollmentInput(CrmEntity::from($this->sources[$id]), $id, $target, $recipientId, ownerId: $ownerId,
            previewAt: $previewAt, approval: $approval, mailboxId: $this->mailboxId, startsOn: $this->startsOn);
    }
}
