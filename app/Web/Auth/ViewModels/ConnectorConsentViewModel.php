<?php

declare(strict_types=1);

namespace App\Web\Auth\ViewModels;

use App\Domain\Auth\Data\ConnectorConsent;
use App\Models\Workspace;
use App\Support\Words;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Laravel\Passport\Client;

final readonly class ConnectorConsentViewModel implements ProvidesInertiaProperties
{
    public function __construct(private ConnectorConsent $consent, private Client $client, private string $authToken, private ?string $redirectHost) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'client' => $this->client->name,
            'workspaces' => array_values($this->consent->workspaces->map($this->workspace(...))->all()),
            'choosesWorkspace' => $this->consent->choosesWorkspace,
            'selected' => $this->consent->selectedWorkspaceId,
            'permissions' => array_map(
                static fn (string $name, array $lines): array => ['name' => $name, 'lines' => $lines],
                array_keys($this->consent->permissionGroups),
                array_values($this->consent->permissionGroups),
            ),
            'proof' => [
                'state' => (string) $context->request->string('state'),
                'client_id' => (string) $this->client->getKey(),
                'auth_token' => $this->authToken,
            ],
            'urls' => ['approve' => route('passport.authorizations.approve'), 'deny' => route('passport.authorizations.deny')],
            'email' => (string) $context->request->user()?->email,
            'redirectHost' => $this->redirectHost,
            'strings' => Words::of('mcp.consent'),
        ];
    }

    /**
     * @return array{id: string, name: string, note: ?string, isPaused: bool, abilities: list<string>}
     */
    private function workspace(Workspace $workspace): array
    {
        $id = (string) $workspace->getKey();
        $isPaused = in_array($id, $this->consent->pausedWorkspaceIds, true);

        return [
            'id' => $id,
            'name' => $workspace->name,
            'note' => match (true) {
                $isPaused => (string) __('mcp.consent.workspace.paused'),
                $workspace->personal_workspace => (string) __('mcp.consent.workspace.personal'),
                default => null,
            },
            'isPaused' => $isPaused,
            'abilities' => $this->consent->abilitiesByWorkspace[$id] ?? [],
        ];
    }
}
