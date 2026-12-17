<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Models\People;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;

/**
 * @extends Factory<Enrichment>
 */
final class EnrichmentFactory extends Factory
{
    protected $model = Enrichment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'record_type' => CrmEntity::People->value,
            'record_id' => People::factory(),
            'kind' => EnrichmentKind::PeopleLinkedIn,
            'status' => EnrichmentStatus::Pending,
            'source' => CreationSource::WEB,
            'inputs_fingerprint' => hash('sha256', fake()->uuid()),
        ];
    }

    public function forPerson(People $person): static
    {
        return $this->state(fn (): array => [
            'workspace_id' => $person->workspace_id,
            'record_id' => $person->getKey(),
        ]);
    }

    public function status(EnrichmentStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }
}
