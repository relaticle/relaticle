<?php

declare(strict_types=1);

namespace App\Web\Auth\ViewModels;

use App\Enums\SocialiteProvider;
use App\Support\IconPath;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class LinkSuggestionViewModel implements ProvidesInertiaProperties
{
    public function __construct(private SocialiteProvider $provider, private string $email) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $provider = ['provider' => $this->provider->label()];

        return [
            'icon' => IconPath::for($this->provider->icon()),
            'email' => $this->email,
            'action' => route('auth.link-suggestion.store'),
            'strings' => [
                'heading' => __('auth.link.suggestion.heading', $provider),
                'description' => __('auth.link.suggestion.description', $provider),
                'connect' => __('auth.link.suggestion.connect'),
                'skip' => __('auth.link.suggestion.skip'),
            ],
        ];
    }
}
