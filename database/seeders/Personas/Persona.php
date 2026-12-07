<?php

declare(strict_types=1);

namespace Database\Seeders\Personas;

use App\Enums\BillingStatus;
use App\Enums\OnboardingUseCase;

/**
 * One local login and the workspace state it exists to reproduce.
 *
 * Every persona is addressable by slug (`local:seed --only=paused`) and carries
 * the billing status it must render, so the seeder asserts what it produced
 * instead of hoping.
 */
final readonly class Persona
{
    /**
     * @param  string  $purpose  What this login is for, shown in the local persona switcher.
     * @param  ?string  $workspace  Null for a signup that has not made a workspace yet.
     * @param  array<string, mixed>  $workspaceAttributes  Attributes force-filled onto the workspace.
     * @param  ?OnboardingUseCase  $useCase  Drives which fixture set onboarding seeds; null leaves the workspace empty.
     * @param  ?string  $stripe  A Stripe test payment method, when this persona bills for real.
     * @param  array<int, array{email: string, role: string, name?: string}>  $members
     * @param  ?class-string<WorkspaceFixture>  $fixture  Writes the workspace's records itself, replacing the onboarding sample.
     */
    public function __construct(
        public string $slug,
        public string $email,
        public string $name,
        public ?string $workspace,
        public string $purpose,
        public ?BillingStatus $expect,
        public array $workspaceAttributes = [],
        public ?OnboardingUseCase $useCase = null,
        public ?string $stripe = null,
        public bool $pastDue = false,
        public array $members = [],
        public ?string $fixture = null,
    ) {}

    /**
     * Whether this persona bills against the Stripe sandbox rather than getting
     * its state force-filled onto the workspace.
     */
    public function needsStripe(): bool
    {
        return $this->stripe !== null;
    }

    public function label(): string
    {
        return "{$this->name} <{$this->email}>";
    }
}
