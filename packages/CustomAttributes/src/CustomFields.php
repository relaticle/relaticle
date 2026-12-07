<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Data\WriteContext;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldLink;
use Relaticle\CustomAttributes\Models\CustomFieldOption;
use Relaticle\CustomAttributes\Models\CustomFieldRelationship;
use Relaticle\CustomAttributes\Models\CustomFieldValue;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class CustomFields
{
    /**
     * The custom field model that should be used by Custom Fields.
     */
    public static string $customFieldModel = CustomField::class;

    /**
     * The custom field value model that should be used by Custom Fields.
     */
    public static string $valueModel = CustomFieldValue::class;

    /**
     * The custom field option model that should be used by Custom Fields.
     */
    public static string $optionModel = CustomFieldOption::class;

    /**
     * @var class-string<CustomFieldRelationship>
     */
    public static string $relationshipModel = CustomFieldRelationship::class;

    /**
     * @var class-string<CustomFieldLink>
     */
    public static string $linkModel = CustomFieldLink::class;

    private static ?WriteContext $writeContext = null;

    /**
     * The display format for date fields (e.g., 'm/d/Y', 'Y-m-d', 'd.m.Y').
     *
     * When null, each component uses its own default format.
     */
    public static ?string $dateDisplayFormat = null;

    /**
     * The display format for date-time fields (e.g., 'm/d/Y h:i A', 'Y-m-d H:i:s').
     *
     * When null, each component uses its own default format.
     */
    public static ?string $dateTimeDisplayFormat = null;

    /**
     * Get the name of the custom field model used by the application.
     *
     * @return class-string<CustomField>
     */
    public static function customFieldModel(): string
    {
        return self::$customFieldModel;
    }

    /**
     * Get a new instance of the custom field model.
     */
    public static function newCustomFieldModel(): mixed
    {
        $model = self::customFieldModel();

        return new $model;
    }

    /**
     * Specify the custom field model that should be used by Custom Fields.
     */
    public static function useCustomFieldModel(string $model): static
    {
        self::$customFieldModel = $model;

        return new self;
    }

    /**
     * Get the name of the custom field value model used by the application.
     *
     * @return class-string<CustomFieldValue>
     */
    public static function valueModel(): string
    {
        return self::$valueModel;
    }

    /**
     * Get a new instance of the custom field value model.
     */
    public static function newValueModel(): mixed
    {
        $model = self::valueModel();

        return new $model;
    }

    /**
     * Specify the custom field value model that should be used by Custom Fields.
     */
    public static function useValueModel(string $model): static
    {
        self::$valueModel = $model;

        return new self;
    }

    /**
     * Get the name of the custom field option model used by the application.
     *
     * @return class-string<CustomFieldOption>
     */
    public static function optionModel(): string
    {
        return self::$optionModel;
    }

    /**
     * Get a new instance of the custom field option model.
     */
    public static function newOptionModel(): mixed
    {
        $model = self::optionModel();

        return new $model;
    }

    public static function optionModelUsesStringKeys(): bool
    {
        $optionModel = self::newOptionModel();

        return $optionModel->getKeyType() === 'string';
    }

    /**
     * Specify the custom field option model that should be used by Custom Fields.
     */
    public static function useOptionModel(string $model): static
    {
        self::$optionModel = $model;

        return new self;
    }

    /**
     * Set the display format for date custom fields.
     *
     * This format is used across all Filament components (forms, tables, infolists)
     * when rendering date custom field values.
     *
     * Example:
     * ```
     * CustomFields::useDateDisplayFormat('m/d/Y');
     * ```
     */
    public static function useDateDisplayFormat(?string $format): static
    {
        self::$dateDisplayFormat = $format;

        return new self;
    }

    /**
     * Set the display format for date-time custom fields.
     *
     * This format is used across all Filament components (forms, tables, infolists)
     * when rendering date-time custom field values.
     *
     * Example:
     * ```
     * CustomFields::useDateTimeDisplayFormat('m/d/Y h:i A');
     * ```
     */
    public static function useDateTimeDisplayFormat(?string $format): static
    {
        self::$dateTimeDisplayFormat = $format;

        return new self;
    }

    /**
     * Get the configured date display format, or null for component defaults.
     */
    public static function dateDisplayFormat(): ?string
    {
        return self::$dateDisplayFormat;
    }

    /**
     * Get the configured date-time display format, or null for component defaults.
     */
    public static function dateTimeDisplayFormat(): ?string
    {
        return self::$dateTimeDisplayFormat;
    }

    /**
     * Register a custom tenant resolver callback.
     *
     * This allows developers to provide their own tenant resolution logic
     * when they extend the CustomField models with custom tenant handling.
     *
     * The resolver will be called whenever the package needs to determine
     * the current tenant context (validation, queries, scopes, etc.).
     *
     * Example:
     * ```
     * CustomFields::resolveTenantUsing(fn() => auth()->user()?->company_id);
     * ```
     *
     * @param  Closure(): (int|string|null)  $callback
     */
    public static function resolveTenantUsing(Closure $callback): void
    {
        TenantContextService::setTenantResolver($callback);
    }

    /**
     * Declare when a query with no tenant bound reads every tenant instead of none.
     *
     * @param  Closure(): bool  $callback
     */
    public static function readAcrossTenantsWhen(Closure $callback): void
    {
        TenantContextService::readAcrossTenantsWhen($callback);
    }

    /**
     * Pin a record's own custom field definitions to its tenant, so saving them never depends on the bound tenant.
     *
     * @param  Closure(Model): (int|string|null)  $callback
     */
    public static function resolveEntityTenantUsing(Closure $callback): void
    {
        TenantContextService::resolveEntityTenantUsing($callback);
    }

    /**
     * @return class-string<CustomFieldRelationship>
     */
    public static function relationshipModel(): string
    {
        return self::$relationshipModel;
    }

    public static function newRelationshipModel(): CustomFieldRelationship
    {
        $model = self::relationshipModel();

        return new $model;
    }

    /**
     * @param  class-string<CustomFieldRelationship>  $model
     */
    public static function useRelationshipModel(string $model): static
    {
        self::$relationshipModel = $model;

        return new self;
    }

    /**
     * @return class-string<CustomFieldLink>
     */
    public static function linkModel(): string
    {
        return self::$linkModel;
    }

    public static function newLinkModel(): CustomFieldLink
    {
        $model = self::linkModel();

        return new $model;
    }

    /**
     * @param  class-string<CustomFieldLink>  $model
     */
    public static function useLinkModel(string $model): static
    {
        self::$linkModel = $model;

        return new self;
    }

    /**
     * Stamp every write made inside the callback with where it came from.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function writing(WriteSource $source, Closure $callback, ?Model $actor = null, ?float $confidence = null): mixed
    {
        $previous = self::$writeContext;
        self::$writeContext = new WriteContext($source, $actor ?? self::authenticatedActor(), $confidence);

        try {
            return $callback();
        } finally {
            self::$writeContext = $previous;
        }
    }

    public static function writeContext(): WriteContext
    {
        return self::$writeContext ?? new WriteContext(WriteSource::User, self::authenticatedActor());
    }

    private static function authenticatedActor(): ?Model
    {
        $user = auth()->user();

        return $user instanceof Model ? $user : null;
    }
}
