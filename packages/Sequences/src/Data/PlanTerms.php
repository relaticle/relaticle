<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

final readonly class PlanTerms
{
    /**
     * @param  array{id: string, number: int}  $version
     * @param  list<array<string, mixed>>  $steps
     * @param  array{days: list<int>, starts_at: string, ends_at: string, timezone: string}  $schedule
     * @param  array{reply: bool, meeting: bool, stages: list<string>}  $exits
     * @param  list<array{user_id: string, mailbox_id: string, address: string}>  $senders
     */
    public function __construct(
        public array $version,
        public array $steps,
        public array $schedule,
        public array $exits,
        public bool $acceptsStarts,
        public array $senders,
    ) {}

    /** @param  array<string, mixed>  $stored */
    public static function fromArray(array $stored): self
    {
        return new self(
            $stored['version'] ?? ['id' => '', 'number' => 0],
            array_values($stored['steps'] ?? []),
            $stored['schedule'] ?? ['days' => [], 'starts_at' => '', 'ends_at' => '', 'timezone' => ''],
            $stored['exits'] ?? ['reply' => false, 'meeting' => false, 'stages' => []],
            ($stored['accepts_starts'] ?? false) === true,
            array_values($stored['senders'] ?? []),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [...$this->work(), 'accepts_starts' => $this->acceptsStarts, 'senders' => $this->senders];
    }

    public function digest(): string
    {
        return hash('sha256', $this->canonical($this->toArray()));
    }

    public function sameWork(self $current): bool
    {
        return $this->canonical($this->work()) === $this->canonical($current->work());
    }

    public function names(string $userId, string $mailboxId): bool
    {
        return array_any($this->senders, static fn (array $sender): bool => $sender['user_id'] === $userId && $sender['mailbox_id'] === $mailboxId);
    }

    // The senders list the default mailbox of each person first, so no choice means the default one.
    public function mailboxOf(string $userId, ?string $chosenId = null): ?string
    {
        return array_find($this->senders, static fn (array $sender): bool => $sender['user_id'] === $userId
            && ($chosenId === null || $sender['mailbox_id'] === $chosenId))['mailbox_id'] ?? null;
    }

    /** @param  array<array-key, mixed>  $value */
    private function canonical(array $value): string
    {
        $sorted = static function (array $value) use (&$sorted): array {
            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map(static fn (mixed $item): mixed => is_array($item) ? $sorted($item) : $item, $value);
        };

        return json_encode($sorted($value), JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function work(): array
    {
        return ['version' => $this->version, 'steps' => $this->steps, 'schedule' => $this->schedule, 'exits' => $this->exits];
    }
}
