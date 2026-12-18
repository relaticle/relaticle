<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

use App\Models\People;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Enrichment\Contracts\Kind;
use Relaticle\Enrichment\Kinds\PeopleLinkedIn;

enum EnrichmentKind: string
{
    case PeopleLinkedIn = 'people.linkedin';

    public function handler(): Kind
    {
        return match ($this) {
            self::PeopleLinkedIn => resolve(PeopleLinkedIn::class),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::PeopleLinkedIn => __('enrichment::enrichment.page.people'),
        };
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::PeopleLinkedIn => People::class,
        };
    }
}
