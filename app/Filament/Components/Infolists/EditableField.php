<?php

declare(strict_types=1);

namespace App\Filament\Components\Infolists;

use App\Actions\Company\UpdateCompany;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\People\UpdatePeople;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Relaticle\CustomAttributes\Facades\CustomAttributes;

final readonly class EditableField
{
    public const string ACTION = 'editField';

    private const string CUSTOM_PREFIX = 'custom_attributes.';

    private const array NATIVE = [
        Company::class => ['accountOwner.name' => 'account_owner_id'],
        People::class => ['company.name' => 'company_id'],
        Opportunity::class => ['company.name' => 'company_id', 'contact.name' => 'contact_id'],
    ];

    public function __construct(
        public string $key,
        public ?string $column,
        public ?CustomAttribute $customAttribute,
    ) {}

    public static function resolve(Company|People|Opportunity $record, string $key): ?self
    {
        $column = self::NATIVE[$record::class][$key] ?? null;

        if ($column !== null) {
            return new self($key, $column, null);
        }

        if (! str_starts_with($key, self::CUSTOM_PREFIX)) {
            return null;
        }

        $code = substr($key, strlen(self::CUSTOM_PREFIX));

        $customAttribute = resolve(WorkspaceCustomAttributes::class)
            ->forEntity((string) $record->workspace_id, $record->getMorphClass())
            ->first(fn (CustomAttribute $field): bool => $field->active && $field->code === $code && ! $field->settings->read_only);

        return $customAttribute === null ? null : new self($key, null, $customAttribute);
    }

    public static function canEdit(Company|People|Opportunity $record): bool
    {
        return Gate::allows('update', $record);
    }

    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    public function component(Schema $schema, string $resource): Component
    {
        if ($this->customAttribute instanceof CustomAttribute) {
            return CustomAttributes::form()->only([$this->customAttribute->code])->build();
        }

        return $this->nativeField($schema, $resource);
    }

    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    private function nativeField(Schema $schema, string $resource): Field
    {
        return $resource::form(Schema::make($schema->getLivewire()))->getFlatFields(withHidden: true)[$this->column];
    }

    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    public function label(Schema $schema, string $resource): Htmlable|string
    {
        return $this->customAttribute instanceof CustomAttribute
            ? $this->customAttribute->name
            : $this->nativeField($schema, $resource)->getLabel() ?? '';
    }

    public function statePath(): string
    {
        return $this->customAttribute instanceof CustomAttribute
            ? self::CUSTOM_PREFIX.$this->customAttribute->code
            : (string) $this->column;
    }

    public function currentValue(Company|People|Opportunity $record): mixed
    {
        return $this->customAttribute instanceof CustomAttribute
            ? $record->getCustomAttributeValue($this->customAttribute)
            : $record->{$this->column};
    }

    public function save(User $user, Company|People|Opportunity $record, mixed $value, ?CarbonImmutable $expectedUpdatedAt): Company|People|Opportunity
    {
        $data = $this->customAttribute instanceof CustomAttribute
            ? ['custom_attributes' => [$this->customAttribute->code => $value]]
            : [(string) $this->column => $value];

        return self::update($user, $record, $data, $expectedUpdatedAt);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(User $user, Company|People|Opportunity $record, array $data, ?CarbonImmutable $expectedUpdatedAt = null): Company|People|Opportunity
    {
        $action = match ($record::class) {
            Company::class => UpdateCompany::class,
            People::class => UpdatePeople::class,
            Opportunity::class => UpdateOpportunity::class,
        };

        return resolve($action)->execute($user, $record, $data, $expectedUpdatedAt);
    }
}
