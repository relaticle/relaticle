<?php

declare(strict_types=1);

namespace App\Web\Frame\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Chats\Presenters\SidebarChats;
use App\Web\Frame\Presenters\PageFrame;
use App\Web\Frame\Presenters\SidebarFavorites;
use App\Web\Onboarding\Presenters\SidebarGuide;
use App\Web\Workspaces\Presenters\InvitationCard;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\Chat\Services\ChatContextService;

/**
 * What every React page draws around itself.
 */
final readonly class FrameViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[CurrentUser] private User $user,
        #[ActiveWorkspace] private Workspace $workspace,
        private PageFrame $frame,
        private SidebarFavorites $favorites,
        private SidebarChats $chats,
        private SidebarGuide $guide,
        private InvitationCard $invitation,
        private ChatContextService $chatContext,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'frame' => fn (): array => $this->frame->props($context->request, $this->user, $this->workspace),
            'favorites' => fn (): array => $this->favorites->tree($this->user, $this->workspace),
            'chats' => fn (): array => $this->chats->recent($this->user),
            'guide' => fn (): ?array => $this->guide->for($this->user, $this->workspace),
            'invitation' => fn (): ?array => $this->invitation->for($this->user, $this->workspace),
            'chatRecord' => fn (): array => $this->chatRecord($context->request->fullUrl()),
        ];
    }

    /**
     * The record the assistant takes as "this".
     *
     * @return array{type: ?string, id: ?string, label: ?string}
     */
    private function chatRecord(string $url): array
    {
        ['record_type' => $type, 'record_id' => $id, 'record_name' => $label] = $this->chatContext->getContextForUrl($url);

        return ['type' => $type, 'id' => $id, 'label' => $label];
    }
}
