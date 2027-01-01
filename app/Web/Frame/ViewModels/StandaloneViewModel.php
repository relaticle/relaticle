<?php

declare(strict_types=1);

namespace App\Web\Frame\ViewModels;

use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Frame\Presenters\MemberSession;
use App\Web\Workspaces\Presenters\InvitationCard;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

/**
 * What a page without the frame still has around it, for a visitor and for a member.
 */
final readonly class StandaloneViewModel implements ProvidesInertiaProperties
{
    public function __construct(private MemberSession $session, private InvitationCard $invitation, private CurrentWorkspace $current) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        // A step inside something else, such as the code after a password: no banner, no dialog and no request of its own.
        if (str_starts_with($context->component, 'Steps/')) {
            return [
                'home' => ['url' => url('/'), 'name' => config('app.name')],
                'session' => ['url' => null, 'strings' => $this->session->words()],
                'invitation' => null,
            ];
        }

        $user = $context->request->user();
        // A member without an open workspace still has a stored one, which this page is not about.
        $workspace = $context->request->route('workspace') === null ? null : $this->current->get();

        return [
            'session' => fn (): array => [
                ...$user instanceof User ? $this->session->props($context->request, $user, $workspace) : [],
                'url' => $workspace instanceof Workspace ? rtrim(route('app.home', $workspace), '/').'/frame' : null,
                'strings' => $this->session->words(),
            ],
            // A member whose account is about to go first says whether they stay.
            'invitation' => fn (): ?array => $user instanceof User && ! $user->isScheduledForDeletion() ? $this->invitation->for($user, $workspace) : null,
        ];
    }
}
