<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Enums\CustomAttributes\PeopleField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use Illuminate\Database\Eloquent\Collection;
use Relaticle\EmailIntegration\Support\PersonRecipientFormatter;

final readonly class MassSendRecipientResolver
{
    /**
     * @param  Collection<int, People>  $people
     */
    public function resolveFromPeople(Collection $people): MassSendRecipientResult
    {
        if ($people->isEmpty()) {
            return new MassSendRecipientResult([], 0);
        }

        $workspaceId = (string) $people->first()->workspace_id;
        /** @var list<string> $peopleIds */
        $peopleIds = array_values($people
            ->map(fn (People $person): string => (string) $person->getKey())
            ->all());

        $emailByPersonId = [];

        foreach ($this->primaryEmailEntriesForPeople($peopleIds, $workspaceId) as $entry) {
            $emailByPersonId[$entry['person_id']] = $entry['email'];
        }

        /** @var list<array{person: People, email: string}> $recipients */
        $recipients = [];
        $skipped = 0;
        /** @var array<lowercase-string, true> $seenEmails */
        $seenEmails = [];

        foreach ($people as $person) {
            $email = $emailByPersonId[(string) $person->getKey()] ?? null;

            if ($email === null) {
                $skipped++;

                continue;
            }

            $normalizedEmail = strtolower($email);

            if (isset($seenEmails[$normalizedEmail])) {
                continue;
            }

            $seenEmails[$normalizedEmail] = true;
            $recipients[] = ['person' => $person, 'email' => $email];
        }

        return new MassSendRecipientResult($recipients, $skipped);
    }

    /**
     * @param  Collection<int, Company>  $companies
     */
    public function resolveFromCompanies(Collection $companies): MassSendRecipientResult
    {
        if ($companies->isEmpty()) {
            return new MassSendRecipientResult([], 0);
        }

        $workspaceId = (string) $companies->first()->workspace_id;
        $companyIds = $companies->pluck('id')->all();

        $people = People::query()
            ->where('workspace_id', $workspaceId)
            ->whereIn('company_id', $companyIds)
            ->get();

        return $this->resolveFromPeople($people);
    }

    /**
     * @param  list<string>  $peopleIds
     * @return list<array{person_id: string, email: string}>
     */
    private function primaryEmailEntriesForPeople(array $peopleIds, string $workspaceId): array
    {
        if ($peopleIds === []) {
            return [];
        }

        $emailField = CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', 'people')
            ->where('code', PeopleField::EMAILS->value)
            ->first();

        if (! $emailField instanceof CustomAttribute) {
            return [];
        }

        $entries = [];

        foreach (CustomAttributeValue::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', 'people')
            ->where('custom_attribute_id', $emailField->getKey())
            ->whereIn('entity_id', $peopleIds)
            ->get(['entity_id', 'json_value']) as $value) {
            $email = $this->primaryEmailFromValue($value->json_value);

            if ($email !== null) {
                $entries[] = [
                    'person_id' => (string) $value->entity_id,
                    'email' => $email,
                ];
            }
        }

        return $entries;
    }

    private function primaryEmailFromValue(mixed $value): ?string
    {
        return PersonRecipientFormatter::primaryEmailFromValue($value);
    }
}
