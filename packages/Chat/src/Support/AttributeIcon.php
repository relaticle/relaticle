<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Filament\Tables\FilterBar\FilterFieldCatalog;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\IconPath;
use Relaticle\Chat\Enums\ProposalEntity;

// Rows carry the icon name, not its path, so a broadcast stays small; the page holds the table.
final readonly class AttributeIcon
{
    public const string KEY = 'attribute_icon';

    public const string KEEPS_LABEL = 'keeps_label';

    // Emails, invitations, custom attributes and saved views write these rows with no code.
    private const array LABEL_ICONS_BY_KEY = [
        'From' => 'lucide-at-sign',
        'To' => 'lucide-mail',
        'Email' => 'lucide-mail',
        'Subject' => 'lucide-type',
        'Message' => 'lucide-text-align-start',
        'Signature' => 'lucide-pen-line',
        'Send at' => 'lucide-clock',
        'Scheduled for' => 'lucide-clock',
        'In reply to' => 'lucide-reply',
        'Quoted email' => 'lucide-quote',
        'Attachments' => 'lucide-paperclip',
        'Role' => 'lucide-shield',
        'Record type' => 'lucide-shapes',
        'Type' => 'lucide-blocks',
        'Options' => 'lucide-list',
        'Code' => 'lucide-hash',
        'Links to' => 'lucide-link',
        'Layout' => 'lucide-layout-grid',
        'Filters' => 'lucide-funnel',
    ];

    public function __construct(private WorkspaceCustomAttributes $attributes) {}

    /**
     * @param  array<array-key, mixed>  $display
     * @return array<array-key, mixed>
     */
    public function annotate(ProposalEntity $entity, Workspace|string $workspace, array $display): array
    {
        if (is_array($display['fields'] ?? null)) {
            $display['fields'] = $this->rows($entity, $workspace, $display['fields']);
        }

        if (is_array($display['items'] ?? null)) {
            $display['items'] = array_map(
                fn (mixed $item): mixed => is_array($item) && is_array($item['fields'] ?? null)
                    ? [...$item, 'fields' => $this->rows($entity, $workspace, $item['fields'])]
                    : $item,
                $display['items'],
            );
        }

        return $display;
    }

    /**
     * @template TRow
     *
     * @param  array<array-key, TRow>  $rows
     * @return array<array-key, TRow|array<array-key, mixed>>
     */
    public function rows(ProposalEntity $entity, Workspace|string $workspace, array $rows): array
    {
        $crmEntity = CrmEntity::tryFrom($entity->value);
        $byCode = [
            ...$crmEntity instanceof CrmEntity
                ? $this->attributes->forEntity($workspace, $crmEntity->value)
                    ->mapWithKeys(fn (CustomAttribute $field): array => [$field->code => CustomAttributeType::tryFrom($field->type)?->icon()])
                    ->all()
                : [],
            $entity->titleKey() => $entity === ProposalEntity::WorkspaceInvitation
                ? 'lucide-mail'
                : FilterFieldCatalog::columnIcon('title'),
            'account_owner_id' => FilterFieldCatalog::columnIcon('accountOwner.name'),
        ];
        $byLabel = $this->labelIcons($entity);
        // A chip, a yes or no, or a person's name does not say which field it fills, so its label stays.
        $labelKeepers = ['account_owner_id', __('Assignees')];

        return array_map(function (mixed $row) use ($byCode, $byLabel, $labelKeepers): mixed {
            if (! is_array($row)) {
                return $row;
            }

            if (is_string($row['icon'] ?? null) && $row['icon'] !== '') {
                return $row;
            }

            $icon = is_string($row['code'] ?? null)
                ? $byCode[$row['code']] ?? null
                : $byLabel[(string) ($row['label'] ?? '')] ?? null;

            return $icon === null ? $row : [
                ...$row,
                self::KEY => $icon,
                self::KEEPS_LABEL => in_array($row['type'] ?? null, ['badges', 'boolean'], true) || in_array($row['code'] ?? $row['label'] ?? null, $labelKeepers, true),
            ];
        }, $rows);
    }

    /**
     * @return array<string, string>
     */
    public static function paths(): array
    {
        return once(static function (): array {
            $names = array_unique([
                FilterFieldCatalog::columnIcon('title'),
                FilterFieldCatalog::columnIcon('assignees.name'),
                FilterFieldCatalog::columnIcon('accountOwner.name'),
                ...array_map(static fn (CrmEntity $entity): string => $entity->icon(), CrmEntity::cases()),
                ...array_map(static fn (CustomAttributeType $type): string => $type->icon(), CustomAttributeType::cases()),
                ...array_values(self::LABEL_ICONS_BY_KEY),
            ]);

            return array_combine($names, array_map(IconPath::for(...), $names));
        });
    }

    public static function path(string $name): ?string
    {
        return self::paths()[$name] ?? null;
    }

    /**
     * @return array<string, string>
     */
    private function labelIcons(ProposalEntity $entity): array
    {
        return [
            $entity->titleLabel() => FilterFieldCatalog::columnIcon('title'),
            ...array_combine(array_map(__(...), array_keys(self::LABEL_ICONS_BY_KEY)), self::LABEL_ICONS_BY_KEY),
            __('Company') => CrmEntity::Company->icon(),
            __('Linked companies') => CrmEntity::Company->icon(),
            __('Point of Contact') => CrmEntity::People->icon(),
            __('Linked people') => CrmEntity::People->icon(),
            __('Linked opportunities') => CrmEntity::Opportunity->icon(),
            __('Assignees') => FilterFieldCatalog::columnIcon('assignees.name'),
        ];
    }
}
