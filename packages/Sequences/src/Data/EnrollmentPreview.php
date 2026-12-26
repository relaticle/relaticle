<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

final readonly class EnrollmentPreview
{
    /**
     * @param  array<string, string>  $targets
     * @param  array<string, string>  $people
     * @param  list<string>  $addresses
     * @param  array<string, CarbonImmutable>  $dates
     * @param  list<Step>  $steps
     * @param  list<string>  $reasons
     * @param  array<string, PreparedStep>  $rendered
     * @param  array<string, array{value: mixed, text: ?string}>  $baselines
     * @param  list<string>  $notices
     */
    public function __construct(
        public string $name,
        public Company|Opportunity|People|null $target,
        public ?People $recipient,
        public ?string $address,
        public ?User $owner,
        public array $targets,
        public array $people,
        public array $addresses,
        public array $dates,
        public array $steps,
        public array $reasons,
        public ?string $sender = null,
        public ?string $existingId = null,
        public ?string $restartId = null,
        public bool $overlap = false,
        public bool $duplicate = false,
        public array $rendered = [],
        public array $baselines = [],
        public array $notices = [],
        public ?string $mailboxId = null,
        public bool $addressChosen = false,
    ) {}

    // Nobody picked an address or chose to have none, and the recipient offers several or none to send to.
    public function lacksAddress(bool $sendsMail = false): bool
    {
        return $this->recipient instanceof People && $this->address === null && ! $this->addressChosen
            && (count($this->addresses) > 1 || ($sendsMail && $this->addresses === []));
    }

    public function onlyPerson(): ?string
    {
        return $this->recipient instanceof People || count($this->people) !== 1 ? null : array_key_first($this->people);
    }

    // Why a person has to look before this record starts, or null when nothing is left to choose.
    public function unclear(Definition $definition): ?string
    {
        return match (true) {
            $this->lacksAddress($definition->sendsMail()) => 'recipient',
            $this->restartId !== null => 'restart',
            $definition->needsRecipient() && ! $this->recipient => 'recipient',
            $this->reasons !== [], ! $this->target, ! $this->owner, $this->dates === [] => 'preview',
            $this->overlap => 'overlap',
            default => null,
        };
    }

    public function refused(string ...$reasons): self
    {
        return $reasons === [] ? $this : clone($this, ['reasons' => array_values(array_unique([...$this->reasons, ...$reasons]))]);
    }

    public function noticed(string $notice): self
    {
        return clone($this, ['notices' => [...$this->notices, $notice]]);
    }

    public function duplicate(string $id): self
    {
        return clone($this, ['existingId' => $id ?: null, 'duplicate' => true]);
    }

    public function needsRestart(?string $id): self
    {
        return clone($this, ['restartId' => $id, 'reasons' => [...$this->reasons, __('sequences::progress.ended')]]);
    }

    public function withOverlap(bool $overlap): self
    {
        return clone($this, ['overlap' => $overlap]);
    }

    /** @return array<string, string|null> */
    public function protectedValues(): array
    {
        return ['target' => $this->target?->name, 'recipient' => $this->recipient?->name, 'address' => $this->address];
    }

    public function approval(string $versionId): string
    {
        // A note can arrive with Start. EnrollmentInput::intent still pins it for replay.
        $steps = array_map(static fn (Step $step): array => Arr::except($step->toArray(), 'notes'), $this->steps);

        return hash('sha256', json_encode([
            $versionId, $this->target?->getMorphClass(), $this->target?->getKey(), $this->recipient?->id, $this->owner?->id,
            $this->protectedValues(), $steps, $this->dates, $this->reasons === [], $this->restartId, $this->existingId, $this->overlap, $this->duplicate,
            ...($this->baselines === [] ? [] : [Arr::pluck($this->baselines, 'value')]),
            ...($this->mailboxId === null ? [] : ['mailbox' => $this->mailboxId]),
        ], JSON_THROW_ON_ERROR));
    }

    public function disposition(): string
    {
        if ($this->targets === [] || $this->existingId || $this->duplicate) {
            return 'skip';
        }

        return $this->reasons === [] && ! $this->overlap && ! $this->restartId ? 'start' : 'review';
    }
}
