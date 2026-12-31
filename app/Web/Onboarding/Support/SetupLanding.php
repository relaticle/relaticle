<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Support;

use App\Models\Workspace;
use Filament\Facades\Filament;

/**
 * Where the owner of a new workspace goes once it is set up: the setup chat when there is one, else Home.
 */
final readonly class SetupLanding
{
    public static function of(Workspace $workspace): string
    {
        $home = rtrim((string) Filament::getUrl($workspace), '/');
        $conversationId = $workspace->setupConversation()->value('id');

        return is_string($conversationId) ? "{$home}/chats/{$conversationId}" : $home;
    }
}
