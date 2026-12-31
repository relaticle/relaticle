<?php

declare(strict_types=1);

namespace App\Web\Account\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Domain\Account\Queries\ConnectedAppsQuery;
use App\Domain\Account\Support\TokenPermission;
use App\Features\Billing;
use App\Features\Documentation;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Models\Workspace;
use App\Support\IconPath;
use App\Support\Words;
use App\Web\Settings\Presenters\SettingsMenu;
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Laravel\Jetstream\Jetstream;
use Laravel\Passport\Client;
use Laravel\Pennant\Feature;
use Relaticle\Documentation\Support\DocUrl;

/**
 * @phpstan-type Moment array{text: string, full: string}
 */
final readonly class AccessTokensViewModel implements ProvidesInertiaProperties
{
    private const int DEFAULT_DAYS = 180;

    public function __construct(
        #[CurrentUser] private User $user,
        #[ActiveWorkspace] private Workspace $workspace,
        private SettingsMenu $menu,
        private ConnectedAppsQuery $apps,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'fresh' => fn (): array => ['name' => '', 'workspace_id' => $this->workspace->getKey(), 'expiration' => (string) self::DEFAULT_DAYS, 'permissions' => Jetstream::$defaultPermissions],
            'workspaces' => fn (): array => array_values($this->user->allWorkspaces()->map(fn (Workspace $workspace): array => [
                'value' => $workspace->getKey(),
                'label' => $workspace->name,
                'permissions' => $this->permissions($workspace->getKey()),
            ])->all()),
            'tokens' => $this->tokens(...),
            'apps' => fn (): array => array_values($this->apps->of($this->user)->orderBy('id')->get()->map(fn (Client $client): array => [
                'id' => $client->getKey(),
                'name' => $client->name,
                'workspace' => $client->getAttribute('bound_workspace'),
                'tokens' => (int) $client->getAttribute('active_tokens_count'),
                'created' => $this->since($client->created_at),
            ])->all()),
            'links' => $this->links(...),
            'expirations' => fn (): array => array_map(
                static fn (int|string $days, string $label): array => ['value' => (string) $days, 'label' => $label],
                array_keys((array) __('access-tokens.expirations')),
                array_values((array) __('access-tokens.expirations')),
            ),
            'strings' => [
                ...array_replace_recursive(Words::of('access-tokens'), [
                    'form' => ['choose' => __('access-tokens.form.expiration_placeholder')],
                    'actions' => ['delete' => __('filament-actions::delete.single.modal.actions.delete.label')],
                ]),
                'search' => __('filament-tables::table.fields.search.label'),
                'no_results' => __('filament-panels::global-search.no_results_message'),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tokens(): array
    {
        return array_values(PersonalAccessToken::query()->whereMorphedTo('tokenable', $this->user)->with('workspace')->orderBy('id')->get()->map(fn (PersonalAccessToken $token): array => [
            'id' => $token->getKey(),
            'name' => $token->name,
            'workspace' => $token->workspace?->name,
            'permissions' => array_map(TokenPermission::label(...), $token->abilities ?? []),
            'granted' => $token->abilities ?? [],
            'grantable' => $this->permissions($token->workspace_id),
            'expires' => $token->expires_at?->setTimezone($this->user->effectiveTimezone())->isoFormat('ll'),
            'lastUsed' => $this->since($token->last_used_at),
            'created' => $this->since($token->created_at),
        ])->all());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function permissions(?string $workspaceId): array
    {
        return array_map(
            static fn (string $permission): array => ['value' => $permission, 'label' => TokenPermission::label($permission)],
            $this->user->grantableTokenPermissions($workspaceId),
        );
    }

    /**
     * @return Moment|null
     */
    private function since(?CarbonInterface $at): ?array
    {
        return $at instanceof CarbonInterface ? [
            'text' => $at->diffForHumans(),
            'full' => $at->toImmutable()->setTimezone($this->user->effectiveTimezone())->isoFormat('lll'),
        ] : null;
    }

    /**
     * @return list<array{icon: string, title: string, text: string, url: string}>
     */
    private function links(): array
    {
        $hasDocs = Feature::active(Documentation::class);

        return array_values(array_filter([
            $this->link('api', 'lucide-code', route('scribe')),
            $hasDocs ? $this->link('mcp', 'lucide-cpu', DocUrl::docsPage('mcp')) : null,
            $hasDocs && Feature::active(Billing::class) ? $this->link('forms', 'lucide-clipboard-list', DocUrl::helpPage('import', 'capture-leads-from-a-web-form')) : null,
        ]));
    }

    /**
     * @return array{icon: string, title: string, text: string, url: string}
     */
    private function link(string $name, string $icon, string $url): array
    {
        return [
            'icon' => IconPath::for($icon),
            'title' => __("access-tokens.integrations.{$name}_link"),
            'text' => __("access-tokens.integrations.{$name}_description"),
            'url' => $url,
        ];
    }
}
