<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Database\Eloquent\Model;
use Relaticle\EmailIntegration\Queries\PersonByEmailQuery;
use Relaticle\EmailIntegration\Support\PersonRecipientFormatter;

/**
 * @phpstan-type MassRecipient array{personId: string, email: string, name: string}
 * @phpstan-type PersonOption array{type: 'person', id: string, label: string, description: string, email: string, avatarUrl: string|null, iconPath: string|null, circular: bool}
 * @phpstan-type CompanyTeamOption array{type: 'company_team', id: string, label: string, description: string, count: int, countLabel: string, emails: list<string>, avatarUrl: string|null, iconPath: string|null, circular: bool}
 */
final readonly class ComposerRecipients
{
    private const int PEOPLE_OFFERED = 300;

    public function __construct(private PersonByEmailQuery $personByEmail) {}

    /**
     * @return list<PersonOption|CompanyTeamOption>
     */
    public function options(User $user): array
    {
        $workspaceId = (string) $user->current_workspace_id;
        $people = People::query()
            ->where('workspace_id', $workspaceId)
            ->orderBy('name')
            ->limit(self::PEOPLE_OFFERED)
            ->with('media')
            ->get(['id', 'name', 'company_id']);
        $emails = $this->emailsOf($people->modelKeys(), $workspaceId);
        $options = [];

        foreach ($people as $person) {
            $email = $emails[(string) $person->getKey()] ?? null;

            if ($email !== null) {
                $options[] = [
                    'type' => 'person',
                    'id' => (string) $person->getKey(),
                    'label' => PersonRecipientFormatter::displayName($person, $email),
                    'description' => $email,
                    'email' => $email,
                    ...$this->appearance($person),
                ];
            }
        }

        return [...$options, ...$this->companyTeams($workspaceId)];
    }

    /**
     * @return list<MassRecipient>
     */
    public function person(User $user, string $personId): array
    {
        return $this->reachable($user, 'id', $personId);
    }

    /**
     * @return list<MassRecipient>
     */
    public function companyTeam(User $user, string $companyId): array
    {
        return $this->reachable($user, 'company_id', $companyId);
    }

    /**
     * The people of the workspace behind these addresses. An address nobody has is left out.
     *
     * @param  list<string>  $addresses
     * @return list<MassRecipient>
     */
    public function fromAddresses(User $user, array $addresses): array
    {
        $recipients = [];

        foreach ($addresses as $address) {
            $email = PersonRecipientFormatter::primaryEmailFromValue($address);
            $person = $email === null ? null : $this->personByEmail->first($email, (string) $user->current_workspace_id);

            if ($email !== null && $person instanceof People) {
                $recipients[(string) $person->getKey()] ??= $this->recipient($person, $email);
            }
        }

        return array_values($recipients);
    }

    /**
     * @param  'id'|'company_id'  $column
     * @return list<MassRecipient>
     */
    private function reachable(User $user, string $column, string $id): array
    {
        $workspaceId = (string) $user->current_workspace_id;
        $people = People::query()->where('workspace_id', $workspaceId)->where($column, $id)->get(['id', 'name']);
        $emails = $this->emailsOf($people->modelKeys(), $workspaceId);
        $recipients = [];

        foreach ($people as $person) {
            $email = $emails[(string) $person->getKey()] ?? null;

            if ($email !== null) {
                $recipients[] = $this->recipient($person, $email);
            }
        }

        return $recipients;
    }

    /**
     * @return MassRecipient
     */
    private function recipient(People $person, string $email): array
    {
        return ['personId' => (string) $person->getKey(), 'email' => $email, 'name' => PersonRecipientFormatter::displayName($person, $email)];
    }

    /**
     * @return list<CompanyTeamOption>
     */
    private function companyTeams(string $workspaceId): array
    {
        $people = People::query()->where('workspace_id', $workspaceId)->whereNotNull('company_id')->orderBy('name')->get(['id', 'company_id']);
        $emails = $this->emailsOf($people->modelKeys(), $workspaceId);
        $byCompany = [];

        foreach ($people as $person) {
            $email = $emails[(string) $person->getKey()] ?? null;

            if ($email !== null) {
                $byCompany[(string) $person->company_id][] = $email;
            }
        }

        if ($byCompany === []) {
            return [];
        }

        $options = [];

        foreach (Company::query()->where('workspace_id', $workspaceId)->whereKey(array_keys($byCompany))->with('media')->orderBy('name')->get(['id', 'name']) as $company) {
            $addresses = $byCompany[(string) $company->getKey()];
            $options[] = [
                'type' => 'company_team',
                'id' => (string) $company->getKey(),
                'label' => $company->name,
                'description' => __('filament/emails/composer.fields.company_team'),
                'count' => count($addresses),
                'countLabel' => trans_choice('filament/emails/composer.fields.company_team_people', count($addresses)),
                'emails' => $addresses,
                ...$this->appearance($company),
            ];
        }

        return $options;
    }

    /**
     * @return array{avatarUrl: string|null, iconPath: string|null, circular: bool}
     */
    private function appearance(Model $record): array
    {
        $entity = CrmEntity::tryFromModel($record);

        return [
            'avatarUrl' => $record instanceof HasAvatar ? $record->getFilamentAvatarUrl() : null,
            'iconPath' => $entity?->iconPath(),
            'circular' => $entity !== CrmEntity::Company,
        ];
    }

    /**
     * @param  array<int, int|string>  $personIds
     * @return array<array-key, string>
     */
    private function emailsOf(array $personIds, string $workspaceId): array
    {
        if ($personIds === []) {
            return [];
        }

        $attribute = CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', 'people')
            ->where('code', 'emails')
            ->first();

        if (! $attribute instanceof CustomAttribute) {
            return [];
        }

        $emails = [];

        foreach (CustomAttributeValue::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', 'people')
            ->where('custom_attribute_id', $attribute->getKey())
            ->whereIn('entity_id', $personIds)
            ->get(['entity_id', 'json_value']) as $value) {
            $email = PersonRecipientFormatter::primaryEmailFromValue($value->json_value);

            if ($email !== null) {
                $emails[(string) $value->entity_id] ??= $email;
            }
        }

        return $emails;
    }
}
