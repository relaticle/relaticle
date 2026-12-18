<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\People;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Enrichment\Actions\WriteEnrichedValues;
use Relaticle\Enrichment\Contracts\Kind;
use Relaticle\Enrichment\Kinds\CompanyProfile;
use Relaticle\Enrichment\Kinds\PeopleLinkedIn;
use Relaticle\Enrichment\Models\Enrichment;
use UnexpectedValueException;

enum EnrichmentKind: string
{
    case PeopleLinkedIn = 'people.linkedin';
    case CompaniesProfile = 'companies.profile';

    public static function lookingUp(Model $record): self
    {
        return match (true) {
            $record instanceof People => self::PeopleLinkedIn,
            $record instanceof Company => self::CompaniesProfile,
            default => throw new UnexpectedValueException,
        };
    }

    public static function forEntityType(string $entityType): ?self
    {
        return match ($entityType) {
            CrmEntity::People->value => self::PeopleLinkedIn,
            CrmEntity::Company->value => self::CompaniesProfile,
            default => null,
        };
    }

    public function entityType(): string
    {
        return match ($this) {
            self::PeopleLinkedIn => CrmEntity::People->value,
            self::CompaniesProfile => CrmEntity::Company->value,
        };
    }

    public function handler(): Kind
    {
        return match ($this) {
            self::PeopleLinkedIn => resolve(PeopleLinkedIn::class),
            self::CompaniesProfile => resolve(CompanyProfile::class),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::PeopleLinkedIn => __('enrichment::enrichment.page.people'),
            self::CompaniesProfile => __('enrichment::enrichment.page.companies'),
        };
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::PeopleLinkedIn => People::class,
            self::CompaniesProfile => Company::class,
        };
    }

    /** @return list<string> */
    public function attributeTargets(): array
    {
        $targets = match ($this) {
            self::PeopleLinkedIn => PeopleLinkedIn::TARGETS,
            self::CompaniesProfile => CompanyProfile::TARGETS,
        };

        return array_values(array_diff($targets, array_keys(WriteEnrichedValues::COLUMNS), array_keys(Enrichment::IMAGES)));
    }

    /** @return list<string> */
    public static function targets(): array
    {
        return array_values(array_unique([...PeopleLinkedIn::TARGETS, ...CompanyProfile::TARGETS]));
    }
}
