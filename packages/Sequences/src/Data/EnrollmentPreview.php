<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class EnrollmentPreview
{
    /**
     * @param  array<string, string>  $targets
     * @param  array<string, string>  $people
     * @param  list<string>  $addresses
     * @param  array<string, CarbonImmutable>  $dates
     * @param  list<Step>  $steps
     * @param  list<string>  $reasons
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
    ) {}

    public function disposition(): string
    {
        if ($this->targets === []) {
            return 'skip';
        }

        return $this->reasons === [] ? 'start' : 'review';
    }
}
