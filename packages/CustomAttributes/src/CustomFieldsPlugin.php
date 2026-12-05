<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes;

use Closure;
use Filament\Actions\Action;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use InvalidArgumentException;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Filament\Management\Pages\CustomFieldsManagementPage;
use Relaticle\CustomAttributes\Http\Middleware\SetTenantContextMiddleware;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class CustomFieldsPlugin implements Plugin
{
    use EvaluatesClosures;

    private bool|Closure $authorizeUsing = true;

    private ?string $dateDisplayFormat = null;

    private ?string $dateTimeDisplayFormat = null;

    /** @var class-string<CustomFieldsManagementPage>|null */
    private ?string $managementPage = null;

    public function getId(): string
    {
        return 'custom-fields';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->pages([
                $this->getManagementPage(),
            ])
            ->tenantMiddleware([SetTenantContextMiddleware::class], true);
    }

    public function boot(Panel $panel): void
    {
        if ($this->dateDisplayFormat !== null) {
            CustomFields::useDateDisplayFormat($this->dateDisplayFormat);
        }

        if ($this->dateTimeDisplayFormat !== null) {
            CustomFields::useDateTimeDisplayFormat($this->dateTimeDisplayFormat);
        }

        if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY)) {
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

    public function registerFieldTypes(array|Closure $fieldTypes): static
    {
        CustomFieldsType::register($fieldTypes);

        return $this;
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

    public function dateDisplayFormat(?string $format): static
    {
        $this->dateDisplayFormat = $format;

        return $this;
    }

    public function dateTimeDisplayFormat(?string $format): static
    {
        $this->dateTimeDisplayFormat = $format;

        return $this;
    }

    /**
     * Register your own management page in place of the packaged one, so the host
     * application controls the things Filament reads off the page class itself:
     * slug, sub-navigation, cluster, heading. The subclass keeps all packaged
     * behaviour; only the page registered on the panel changes.
     *
     * @param  class-string<CustomFieldsManagementPage>  $page
     */
    public function managementPage(string $page): static
    {
        // is_a() rather than is_subclass_of(), so passing the packaged page
        // itself is an explicit no-op rather than an error.
        if (! is_a($page, CustomFieldsManagementPage::class, allow_string: true)) {
            throw new InvalidArgumentException(sprintf(
                '[%s] must extend [%s] to be used as the management page.',
                $page,
                CustomFieldsManagementPage::class,
            ));
        }

        $this->managementPage = $page;

        return $this;
    }

    /**
     * @return class-string<CustomFieldsManagementPage>
     */
    public function getManagementPage(): string
    {
        return $this->managementPage ?? CustomFieldsManagementPage::class;
    }
}
