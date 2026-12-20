<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Filament\Tables\FilterBar\FilterFieldCatalog;
use App\Models\CustomAttribute;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\IconPath;
use Relaticle\Chat\Enums\ProposalEntity;

/**
 * The icon a proposal row draws before its label, matching the record page's detail rows.
 * Rows carry the icon name, so a broadcast stays small; the page holds the name to path table.
 */
final readonly class AttributeIcon
{
    public const string KEY = 'attribute_icon';

    /** Rows of emails, invitations, custom attributes and saved views, by the English label their tools write. */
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
    public function annotate(ProposalEntity $entity, string $workspaceId, array $display): array
    {
        if (is_array($display['fields'] ?? null)) {
            $display['fields'] = $this->rows($entity, $workspaceId, $display['fields']);
        }

        if (is_array($display['items'] ?? null)) {
            $display['items'] = array_map(
                fn (mixed $item): mixed => is_array($item) && is_array($item['fields'] ?? null)
                    ? [...$item, 'fields' => $this->rows($entity, $workspaceId, $item['fields'])]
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
    public function rows(ProposalEntity $entity, string $workspaceId, array $rows): array
    {
        $crmEntity = CrmEntity::tryFrom($entity->value);
        $byCode = [
            ...$crmEntity instanceof CrmEntity
                ? $this->attributes->forEntity($workspaceId, $crmEntity->value)
                    ->mapWithKeys(fn (CustomAttribute $field): array => [$field->code => CustomAttributeType::tryFrom($field->type)?->icon()])
                    ->all()
                : [],
            $entity->titleKey() => $entity === ProposalEntity::WorkspaceInvitation
                ? 'lucide-mail'
                : FilterFieldCatalog::columnIcon('title'),
            'account_owner_id' => FilterFieldCatalog::columnIcon('accountOwner.name'),
        ];
        $byLabel = $this->labelIcons($entity);

        return array_map(function (mixed $row) use ($byCode, $byLabel): mixed {
            if (! is_array($row)) {
                return $row;
            }

            if (is_string($row['icon'] ?? null) && $row['icon'] !== '') {
                return $row;
            }

            $icon = is_string($row['code'] ?? null)
                ? $byCode[$row['code']] ?? null
                : $byLabel[(string) ($row['label'] ?? '')] ?? null;

            return $icon === null ? $row : [...$row, self::KEY => $icon];
        }, $rows);
    }

    /**
     * Every icon a row can name, as name to path, for the Alpine receipts.
     *
     * @return array<string, string>
     */
    public static function paths(): array
    {
        $names = [
            FilterFieldCatalog::columnIcon('title'),
            FilterFieldCatalog::columnIcon('assignees.name'),
            FilterFieldCatalog::columnIcon('accountOwner.name'),
            ...array_map(static fn (CrmEntity $entity): string => $entity->icon(), CrmEntity::cases()),
            ...array_map(static fn (CustomAttributeType $type): string => $type->icon(), CustomAttributeType::cases()),
            ...array_values(self::LABEL_ICONS_BY_KEY),
        ];

        $paths = [];

        foreach (array_unique($names) as $name) {
            $paths[$name] = IconPath::for($name);
        }

        return $paths;
    }

    public static function path(string $name): ?string
    {
        static $paths = null;
        $paths ??= self::paths();

        return $paths[$name] ?? null;
    }

    /**
     * The rows tools write without a code, keyed by the label they write.
     *
     * @return array<string, string>
     */
    private function labelIcons(ProposalEntity $entity): array
    {
        $icons = [];

        foreach (self::LABEL_ICONS_BY_KEY as $label => $icon) {
            $icons[__($label)] = $icon;
        }

        return [
            $entity->titleLabel() => FilterFieldCatalog::columnIcon('title'),
            ...$icons,
            __('Company') => CrmEntity::Company->icon(),
            __('Linked companies') => CrmEntity::Company->icon(),
            __('Point of Contact') => CrmEntity::People->icon(),
            __('Linked people') => CrmEntity::People->icon(),
            __('Linked opportunities') => CrmEntity::Opportunity->icon(),
            __('Assignees') => FilterFieldCatalog::columnIcon('assignees.name'),
            __('Account Owner') => FilterFieldCatalog::columnIcon('accountOwner.name'),
        ];
    }
}
