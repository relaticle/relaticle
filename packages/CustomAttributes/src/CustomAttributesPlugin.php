<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes;

use Closure;
use Filament\Actions\Action;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Filament\Management\Pages\CustomAttributesManagementPage;
use Relaticle\CustomAttributes\Http\Middleware\SetTenantContextMiddleware;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class CustomAttributesPlugin implements Plugin
{
    use EvaluatesClosures;

    private bool|Closure $authorizeUsing = true;

    /** @var class-string<CustomAttributesManagementPage>|null */
    private ?string $managementPage = null;

    /** @var array<string, string>|Closure(): array<string, string> */
    private array|Closure $optionColors = [];

    public function getId(): string
    {
        return 'custom-attributes';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->pages([
                $this->getManagementPage(),
            ])
            ->tenantMiddleware([SetTenantContextMiddleware::class], true)
            // Only a Livewire page has scopes. A page drawn another way brings its own menu.
            ->renderHook(PanelsRenderHook::BODY_END, static fn (array $scopes): string => $scopes === [] ? '' : Blade::render("@livewire('custom-attributes-value-menu')"));
    }

    public function boot(Panel $panel): void
    {
        if (FeatureManager::isEnabled(CustomAttributesFeature::SYSTEM_MULTI_TENANCY)) {
            Action::configureUsing(
                fn (Action $action): Action => $action->before(
                    function (Action $action): Action {
                        TenantContextService::setFromFilamentTenant();

                        return $action;
                    }
                )
            );
        }
    }

    public static function make(): static
    {
        return resolve(self::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(resolve(self::class)->getId());

        return $plugin;
    }

    public function authorize(bool|Closure $callback = true): static
    {
        $this->authorizeUsing = $callback;

        return $this;
    }

    public function isAuthorized(): bool
    {
        return $this->evaluate($this->authorizeUsing) === true;
    }

    /**
     * @param  array<string, string>|Closure(): array<string, string>  $colors  hex value => label
     */
    public function optionColors(array|Closure $colors): static
    {
        $this->optionColors = $colors;

        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getOptionColors(): array
    {
        return $this->evaluate($this->optionColors);
    }

    /**
     * Register your own management page in place of the packaged one, so the host
     * application controls the things Filament reads off the page class itself:
     * slug, sub-navigation, cluster, heading. The subclass keeps all packaged
     * behaviour; only the page registered on the panel changes.
     *
     * @param  class-string<CustomAttributesManagementPage>  $page
     */
    public function managementPage(string $page): static
    {
        // is_a() rather than is_subclass_of(), so passing the packaged page
        // itself is an explicit no-op rather than an error.
        if (! is_a($page, CustomAttributesManagementPage::class, allow_string: true)) {
            throw new InvalidArgumentException(sprintf(
                '[%s] must extend [%s] to be used as the management page.',
                $page,
                CustomAttributesManagementPage::class,
            ));
        }

        $this->managementPage = $page;

        return $this;
    }

    /**
     * @return class-string<CustomAttributesManagementPage>
     */
    public function getManagementPage(): string
    {
        return $this->managementPage ?? CustomAttributesManagementPage::class;
    }
}
