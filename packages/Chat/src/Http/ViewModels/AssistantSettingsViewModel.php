<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\Chat\Enums\WebSearchPreference;
use Relaticle\Chat\Http\Presenters\WebSearchSetting;

final readonly class AssistantSettingsViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[CurrentUser] private User $user,
        #[ActiveWorkspace] private Workspace $workspace,
        private SettingsMenu $menu,
        private WebSearchSetting $setting,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $name = config()->string('chat.assistant_name');

        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'webSearch' => fn (): array => [
                'chosen' => WebSearchPreference::of($this->user),
                'choices' => array_map(static fn (WebSearchPreference $preference): array => ['value' => $preference, 'label' => $preference->getLabel()], WebSearchPreference::cases()),
                'isOpen' => $this->setting->isOpen($this->workspace),
                'hint' => $this->setting->hint($this->workspace),
            ],
            'strings' => [
                'title' => $name,
                'web_search' => __('Web search'),
                'question' => __('When :name wants to search the web', ['name' => $name]),
            ],
        ];
    }
}
