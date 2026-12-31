<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Relaticle\Chat\Queries\ConversationsQuery;

final class ChatConversation extends Page
{
    protected static string|null|BackedEnum $navigationIcon = 'lucide-messages-square';

    protected static ?string $slug = 'chats/{conversationId?}';

    protected static string|array $routeMiddleware = 'react.pages:'.ChatPageController::class.',show';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'chat::filament.pages.chat-conversation';

    public ?string $conversationId = null;

    public ?string $initialMessage = null;

    public ?string $initialModel = null;

    public ?string $conversationTitle = null;

    public function mount(?string $conversationId = null): void
    {
        $this->conversationId = $conversationId;

        if ($this->conversationId) {
            /** @var User $user */
            $user = Filament::auth()->user();

            $this->conversationTitle = new ConversationsQuery()
                ->find($user, $this->conversationId)?->title;
        }

        $this->initialMessage = null;
        $this->initialModel = null;
    }

    public function getTitle(): string
    {
        return $this->conversationTitle ?? __('New chat');
    }

    public function getHeading(): string
    {
        return $this->conversationTitle ?? __('New chat');
    }

    public function getHeadingEnd(): View
    {
        return view('chat::filament.app.chat-phone-actions');
    }

    public static function getNavigationLabel(): string
    {
        return __('Chat');
    }
}
