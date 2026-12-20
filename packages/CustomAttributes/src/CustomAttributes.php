<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes;

use Closure;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Relaticle\CustomAttributes\Data\ValueAction;
use Relaticle\CustomAttributes\Data\ValueChange;
use Relaticle\CustomAttributes\Data\WriteContext;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeLink;
use Relaticle\CustomAttributes\Models\CustomAttributeOption;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class CustomAttributes
{
    private const string FIELD_FORM_SECTIONS = 'custom-attributes.field-form-sections';

    private const string SOURCE_CHECKS = 'custom-attributes.source-checks';

    private const string BADGES = 'custom-attributes.badges';

    private const string LOCKS = 'custom-attributes.locks';

    private const string HISTORY = 'custom-attributes.history';

    private const string VALUE_WRITER = 'custom-attributes.value-writer';

    private const string CONFIDENCE = 'custom-attributes.confidence';

    private const string VALUE_ACTIONS = 'custom-attributes.value-actions';

    /**
     * The custom attribute model that should be used by Custom Attributes.
     */
    public static string $customAttributeModel = CustomAttribute::class;

    /**
     * The custom attribute value model that should be used by Custom Attributes.
     */
    public static string $valueModel = CustomAttributeValue::class;

    /**
     * The custom attribute option model that should be used by Custom Attributes.
     */
    public static string $optionModel = CustomAttributeOption::class;

    /**
     * @var class-string<CustomAttributeRelationship>
     */
    public static string $relationshipModel = CustomAttributeRelationship::class;

    /**
     * @var class-string<CustomAttributeLink>
     */
    public static string $linkModel = CustomAttributeLink::class;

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
     * Get the name of the custom attribute model used by the application.
     *
     * @return class-string<CustomAttribute>
     */
    public static function customAttributeModel(): string
    {
        return self::$customAttributeModel;
    }

    /**
     * Get a new instance of the custom attribute model.
     */
    public static function newCustomAttributeModel(): mixed
    {
        $model = self::customAttributeModel();

        return new $model;
    }

    /**
     * Specify the custom attribute model that should be used by Custom Attributes.
     */
    public static function useCustomAttributeModel(string $model): static
    {
        self::$customAttributeModel = $model;

        return new self;
    }

    /**
     * Get the name of the custom attribute value model used by the application.
     *
     * @return class-string<CustomAttributeValue>
     */
    public static function valueModel(): string
    {
        return self::$valueModel;
    }

    /**
     * Get a new instance of the custom attribute value model.
     */
    public static function newValueModel(): mixed
    {
        $model = self::valueModel();

        return new $model;
    }

    /**
     * Specify the custom attribute value model that should be used by Custom Attributes.
     */
    public static function useValueModel(string $model): static
    {
        self::$valueModel = $model;

        return new self;
    }

    /**
     * Get the name of the custom attribute option model used by the application.
     *
     * @return class-string<CustomAttributeOption>
     */
    public static function optionModel(): string
    {
        return self::$optionModel;
    }

    /**
     * Get a new instance of the custom attribute option model.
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
     * Specify the custom attribute option model that should be used by Custom Attributes.
     */
    public static function useOptionModel(string $model): static
    {
        self::$optionModel = $model;

        return new self;
    }

    /**
     * Set the display format for date custom attributes.
     *
     * This format is used across all Filament components (forms, tables, infolists)
     * when rendering date custom attribute values.
     *
     * Example:
     * ```
     * CustomAttributes::useDateDisplayFormat('m/d/Y');
     * ```
     */
    public static function useDateDisplayFormat(?string $format): static
    {
        self::$dateDisplayFormat = $format;

        return new self;
    }

    /**
     * Set the display format for date-time custom attributes.
     *
     * This format is used across all Filament components (forms, tables, infolists)
     * when rendering date-time custom attribute values.
     *
     * Example:
     * ```
     * CustomAttributes::useDateTimeDisplayFormat('m/d/Y h:i A');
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
     * when they extend the CustomAttribute models with custom tenant handling.
     *
     * The resolver will be called whenever the package needs to determine
     * the current tenant context (validation, queries, scopes, etc.).
     *
     * Example:
     * ```
     * CustomAttributes::resolveTenantUsing(fn() => auth()->user()?->company_id);
     * ```
     *
     * @param  Closure(): (int|string|null)  $callback
     */
    public static function resolveTenantUsing(Closure $callback): void
    {
        TenantContextService::setTenantResolver($callback);
    }

    /**
     * Add a section to the custom attribute settings form. The package stores what it saves and never reads it.
     *
     * @param  Closure(): list<Component>  $callback
     */
    public static function registerFieldFormSection(Closure $callback): void
    {
        // The container dies with each application, so a provider that boots again never adds a second copy.
        app()->instance(self::FIELD_FORM_SECTIONS, [...self::fieldFormSectionCallbacks(), $callback]);
    }

    /** @return list<Component> */
    public static function fieldFormSections(): array
    {
        return array_merge(...array_map(static fn (Closure $callback): array => $callback(), self::fieldFormSectionCallbacks()));
    }

    /**
     * Declare when a source fills an attribute's values, read from settings the package stores and never interprets.
     *
     * @param  Closure(CustomAttribute): bool  $callback
     * @param  Closure(): string  $tooltip
     */
    public static function hasSourceWhen(WriteSource $source, Closure $callback, Closure $tooltip): void
    {
        app()->instance(self::SOURCE_CHECKS, [...self::sourceChecks(), [$source, $callback, $tooltip]]);
    }

    public static function hasSource(CustomAttribute $attribute, WriteSource $source): bool
    {
        return self::sourceTooltip($attribute, $source) !== null;
    }

    public static function sourceTooltip(CustomAttribute $attribute, WriteSource $source): ?string
    {
        $check = array_find(self::sourceChecks(), static fn (array $check): bool => $check[0] === $source && $check[1]($attribute) === true);

        return $check === null ? null : $check[2]();
    }

    /**
     * Read the changes to one value, newest first, for its edit history.
     *
     * @param  Closure(Model, CustomAttribute): list<ValueChange>  $callback
     */
    public static function resolveHistoryUsing(Closure $callback): void
    {
        app()->instance(self::HISTORY, $callback);
    }

    /** @return list<ValueChange> */
    public static function history(Model $record, CustomAttribute $attribute): array
    {
        return app()->bound(self::HISTORY) ? resolve(self::HISTORY)($record, $attribute) : [];
    }

    /**
     * Save one value a member pasted or cleared, through the app's own update path.
     *
     * @param  (Closure(Model, CustomAttribute, mixed): void)|null  $callback
     */
    public static function writeValuesUsing(?Closure $callback): void
    {
        if (! $callback instanceof Closure) {
            app()->forgetInstance(self::VALUE_WRITER);

            return;
        }

        app()->instance(self::VALUE_WRITER, $callback);
    }

    public static function writesValues(): bool
    {
        return app()->bound(self::VALUE_WRITER);
    }

    public static function writeValue(Model $record, CustomAttribute $attribute, mixed $value): void
    {
        throw_unless(self::writesValues(), LogicException::class, 'No custom attribute value writer is registered.');

        resolve(self::VALUE_WRITER)($record, $attribute, $value);
    }

    /**
     * Declare when a value's confidence, reasoning and citations show beside it.
     *
     * @param  Closure(CustomAttribute): bool  $callback
     */
    public static function showConfidenceWhen(Closure $callback): void
    {
        app()->instance(self::CONFIDENCE, $callback);
    }

    public static function showsConfidence(CustomAttribute $attribute): bool
    {
        return app()->bound(self::CONFIDENCE) && resolve(self::CONFIDENCE)($attribute) === true;
    }

    /**
     * Offer an action on the values a source fills, in the value menu, on a hovered cell and in the column menu.
     */
    public static function registerValueAction(ValueAction $action): void
    {
        app()->instance(self::VALUE_ACTIONS, [...self::valueActions(), $action->name => $action]);
    }

    /** @return array<string, ValueAction> */
    public static function valueActions(): array
    {
        return app()->bound(self::VALUE_ACTIONS) ? resolve(self::VALUE_ACTIONS) : [];
    }

    public static function valueActionFor(CustomAttribute $attribute): ?ValueAction
    {
        return array_find(self::valueActions(), static fn (ValueAction $action): bool => ($action->applies)($attribute) === true);
    }

    /**
     * @param  list<Model>  $records
     * @return list<string>
     */
    public static function runValueAction(string $name, CustomAttribute $attribute, array $records): array
    {
        $action = self::valueActions()[$name] ?? null;

        return $action === null || ($action->applies)($attribute) !== true ? [] : ($action->run)($attribute, $records);
    }

    /**
     * @param  list<string>  $records
     * @return list<string>
     */
    public static function pendingValues(CustomAttribute $attribute, array $records): array
    {
        $action = self::valueActionFor($attribute);

        return ! $action instanceof ValueAction || $records === [] ? [] : ($action->pending)($attribute, $records);
    }

    /**
     * Label an attribute on the settings page, beside the system badge. The callback returns the label, or null for none.
     *
     * @param  Closure(CustomAttribute): ?string  $callback
     */
    public static function registerBadge(Closure $callback): void
    {
        app()->instance(self::BADGES, [...self::badgeCallbacks(), $callback]);
    }

    /** @return list<string> */
    public static function badges(CustomAttribute $attribute): array
    {
        return array_values(array_filter(array_map(static fn (Closure $badge): ?string => $badge($attribute), self::badgeCallbacks()), filled(...)));
    }

    /**
     * Declare when an attribute is locked: its settings menu offers only Copy ID and Copy code.
     *
     * @param  Closure(CustomAttribute): bool  $callback
     */
    public static function lockWhen(Closure $callback): void
    {
        app()->instance(self::LOCKS, [...self::lockCallbacks(), $callback]);
    }

    public static function locked(CustomAttribute $attribute): bool
    {
        return array_any(self::lockCallbacks(), static fn (Closure $locked): bool => $locked($attribute));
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
     * Pin a record's own custom attribute definitions to its tenant, so saving them never depends on the bound tenant.
     *
     * @param  Closure(Model): (int|string|null)  $callback
     */
    public static function resolveEntityTenantUsing(Closure $callback): void
    {
        TenantContextService::resolveEntityTenantUsing($callback);
    }

    /**
     * @return class-string<CustomAttributeRelationship>
     */
    public static function relationshipModel(): string
    {
        return self::$relationshipModel;
    }

    public static function newRelationshipModel(): CustomAttributeRelationship
    {
        $model = self::relationshipModel();

        return new $model;
    }

    /**
     * @param  class-string<CustomAttributeRelationship>  $model
     */
    public static function useRelationshipModel(string $model): static
    {
        self::$relationshipModel = $model;

        return new self;
    }

    /**
     * @return class-string<CustomAttributeLink>
     */
    public static function linkModel(): string
    {
        return self::$linkModel;
    }

    public static function newLinkModel(): CustomAttributeLink
    {
        $model = self::linkModel();

        return new $model;
    }

    /**
     * @param  class-string<CustomAttributeLink>  $model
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
     * @param  list<string>  $citations
     * @return TReturn
     */
    public static function writing(WriteSource $source, Closure $callback, ?Model $actor = null, ?float $confidence = null, ?string $reasoning = null, array $citations = [], ?string $attributeCode = null): mixed
    {
        $previous = self::$writeContext;
        self::$writeContext = new WriteContext($source, $actor ?? self::authenticatedActor(), $confidence, $reasoning, $citations, $attributeCode);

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

    /** @return list<Closure(): list<Component>> */
    private static function fieldFormSectionCallbacks(): array
    {
        return app()->bound(self::FIELD_FORM_SECTIONS) ? resolve(self::FIELD_FORM_SECTIONS) : [];
    }

    /** @return list<array{WriteSource, Closure(CustomAttribute): bool, Closure(): string}> */
    private static function sourceChecks(): array
    {
        return app()->bound(self::SOURCE_CHECKS) ? resolve(self::SOURCE_CHECKS) : [];
    }

    /** @return list<Closure(CustomAttribute): bool> */
    private static function lockCallbacks(): array
    {
        return app()->bound(self::LOCKS) ? resolve(self::LOCKS) : [];
    }

    /** @return list<Closure(CustomAttribute): ?string> */
    private static function badgeCallbacks(): array
    {
        return app()->bound(self::BADGES) ? resolve(self::BADGES) : [];
    }

    private static function authenticatedActor(): ?Model
    {
        $user = auth()->user();

        return $user instanceof Model ? $user : null;
    }
}
