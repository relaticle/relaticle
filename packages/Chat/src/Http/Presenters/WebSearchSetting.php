<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Presenters;

use App\Contracts\Entitlements;
use App\Models\Workspace;
use Relaticle\Chat\Enums\WebAccess;

/**
 * Whether a member has a choice about web search here, and why not.
 */
final readonly class WebSearchSetting
{
    public function __construct(private Entitlements $entitlements) {}

    public function isOpen(Workspace $workspace): bool
    {
        return $workspace->ai_settings->webSearch && WebAccess::availableOnThisInstall();
    }

    public function hint(Workspace $workspace): string
    {
        return match (true) {
            ! WebAccess::availableOnThisInstall() => __('No model on this install can search the web.'),
            ! $workspace->ai_settings->webSearch => __('Your workspace owner turned web search off.'),
            $this->entitlements->metersCredits($workspace) => __('Search queries go to the AI provider\'s web search. Each search uses :count credits.', ['count' => (int) config('chat.web_search_credit_cost')]),
            default => __('Search queries go to the AI provider\'s web search.'),
        };
    }
}
