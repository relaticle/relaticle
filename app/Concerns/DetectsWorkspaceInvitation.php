<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

trait DetectsWorkspaceInvitation
{
    protected function getWorkspaceInvitationFromSession(): ?WorkspaceInvitation
    {
        $token = $this->getIntendedUrlSegmentAfter('invitations');

        if ($token === null) {
            return null;
        }

        return WorkspaceInvitation::findByRawToken($token);
    }

    /**
     * The workspace the visitor can still join, which a deleted one and an expired link are not.
     */
    protected function getInvitingWorkspace(): ?Workspace
    {
        $invitation = $this->getWorkspaceInvitationFromSession();

        if (! $invitation instanceof WorkspaceInvitation || $invitation->isExpired() || $invitation->workspace->isScheduledForDeletion()) {
            return null;
        }

        return $invitation->workspace;
    }

    protected function getWorkspaceInvitationSubheading(): ?Htmlable
    {
        $workspace = $this->getInvitingWorkspace();

        return $workspace instanceof Workspace ? $this->renderInvitationBanner($workspace->name) : null;
    }

    protected function getInvitationContentHtml(): string
    {
        $subheading = $this->getWorkspaceInvitationSubheading();

        if ($subheading === null) {
            return '';
        }

        return '<p class="text-center text-sm text-gray-500 dark:text-gray-400">'.$subheading->toHtml().'</p>';
    }

    private function getIntendedUrlSegmentAfter(string $needle): ?string
    {
        $intendedUrl = session('url.intended', '');

        if (! str_contains((string) $intendedUrl, "/{$needle}/")) {
            return null;
        }

        $path = parse_url((string) $intendedUrl, PHP_URL_PATH);

        if (! is_string($path)) {
            return null;
        }

        $segments = explode('/', trim($path, '/'));
        $index = array_search($needle, $segments, true);

        if ($index === false || ! isset($segments[$index + 1])) {
            return null;
        }

        $value = $segments[$index + 1];

        return $value === '' ? null : $value;
    }

    private function renderInvitationBanner(string $workspaceName): HtmlString
    {
        return new HtmlString(
            __('You\'ve been invited to join <strong>:workspace</strong>', [
                'workspace' => e($workspaceName),
            ])
        );
    }
}
