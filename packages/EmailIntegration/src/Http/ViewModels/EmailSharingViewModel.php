<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\ViewModels;

use App\Models\User;
use App\Support\IconPath;
use Illuminate\Contracts\Support\Arrayable;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\EmailSharingService;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class EmailSharingViewModel implements Arrayable
{
    public function __construct(private User $user, private Email $email, private EmailSharingService $sharing) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $teammates = $this->sharing->teammates($this->user);

        return [
            'tier' => $this->email->privacy_tier,
            'shares' => $this->sharing->rows($this->email),
            'tiers' => array_map(static fn (EmailPrivacyTier $tier): array => [
                'value' => $tier,
                'label' => $tier->getLabel(),
                'description' => $tier->getDescription(),
                'icon' => IconPath::for($tier->getIcon()),
            ], EmailPrivacyTier::cases()),
            'teammates' => array_map(static fn (string $id, string $name): array => ['id' => $id, 'label' => $name], array_keys($teammates), $teammates),
        ];
    }
}
