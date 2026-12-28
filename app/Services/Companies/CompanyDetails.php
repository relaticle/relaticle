<?php

declare(strict_types=1);

namespace App\Services\Companies;

use App\Data\TableColumn;
use App\Enums\CellKind;
use App\Enums\CrmEntity;
use App\Filament\Components\Infolists\RecordOverview;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use App\Models\User;
use App\Models\Workspace;
use App\Support\IconPath;
use Carbon\CarbonInterface;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\BadgeComponent;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Services\Relationships\MissingRelationshipDefinitions;
use Relaticle\EmailIntegration\Filament\Infolists\CommunicationIntelligenceInfolist;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

/**
 * @phpstan-type Detail array{name: string, label: string, icon: string, kind: string, cell: array<string, mixed>}
 */
final readonly class CompanyDetails
{
    private const string OWNER = 'accountOwner.name';

    public function __construct(
        private CompanyColumns $columns,
        private CompanyCells $cells,
        private EmailVisibilityService $visibility,
        private MissingRelationshipDefinitions $missingDefinitions,
    ) {}

    /**
     * @return array{fields: list<Detail>, palettes: object}
     */
    public function all(Company $company, Workspace $workspace, string $zone): array
    {
        $columns = $this->shown($workspace);

        return [
            'fields' => array_values($columns->map(function (TableColumn $column) use ($company, $zone): array {
                ['kind' => $kind, 'cell' => $cell] = $this->cells->detail($company, $column, $zone);

                return $this->line($column->name, $column->label, $column->name === self::OWNER ? 'lucide-circle-user' : $column->icon, $kind, $cell);
            })->all()),
            'palettes' => (object) $this->cells->palettes(array_values($columns->all())),
        ];
    }

    /**
     * The cards at the top of the overview, by the name of the detail each one repeats.
     *
     * @return list<string|Detail>
     */
    public function highlights(Company $company, string $zone): array
    {
        $lastInteraction = CommunicationIntelligenceInfolist::lastInteractionAt($company);

        return array_values(array_map(fn (string $name): string|array => match ($name) {
            RecordOverview::NEXT_TASK => $this->line($name, __('filament/record-page.overview.next_task'), CrmEntity::Task->icon(), CellKind::Text, []),
            RecordOverview::LAST_INTERACTION => $this->line($name, __('filament/record-page.overview.last_interaction'), 'lucide-messages-square', CellKind::Ago, array_filter([
                'text' => $lastInteraction?->diffForHumans(),
                'title' => $this->cells->dateTime($lastInteraction, $zone),
            ])),
            default => $name,
        }, ViewCompany::highlightNames()));
    }

    /**
     * @return list<Detail>
     */
    public function recordInfo(Company $company, string $zone): array
    {
        $creator = $company->isSystemCreated() ? null : $company->creator;

        return [
            $this->line('creator', __('filament/record-page.fields.created_by'), 'lucide-circle-user', $creator instanceof User ? CellKind::Member : CellKind::Text, $creator instanceof User
                ? array_filter(['text' => $creator->name, 'image' => $creator->getFilamentAvatarUrl()])
                : ['text' => $company->created_by]),
            $this->line('created_at', __('filament/record-page.fields.created_at'), 'lucide-calendar', CellKind::DateTime, ['text' => $this->cells->dateTime($company->created_at, $zone)]),
            $this->line('updated_at', __('filament/record-page.fields.updated_at'), 'lucide-refresh-cw', CellKind::DateTime, ['text' => $this->cells->dateTime($company->updated_at, $zone)]),
        ];
    }

    /**
     * @return list<Detail>
     */
    public function communicationIntelligence(Company $company, User $viewer, string $zone): array
    {
        $metrics = $this->visibility->visibleCommunicationIntelligence($company, $viewer);
        $color = FilamentColor::getComponentClasses(BadgeComponent::class, $metrics->connectionStrength->getColor());

        $line = fn (string $field, string $icon, ?string $text): array => $this->line($field, __("filament/communication-intelligence.fields.{$field}.label"), $icon, CellKind::Text, $text === null
            ? ['placeholder' => __("filament/communication-intelligence.fields.{$field}.placeholder")]
            : ['text' => $text]);
        $date = static fn (?CarbonInterface $at): ?string => $at?->translatedFormat(__('formats.php.date'));

        return [
            $line('first_interaction', 'lucide-clock', $date($metrics->firstInteractionAt())),
            $line('last_interaction', 'lucide-clock', $date($metrics->lastInteractionAt())),
            $this->line('connection_strength', __('filament/communication-intelligence.fields.connection_strength.label'), 'lucide-signal', CellKind::Badges, [
                'badges' => [['label' => $metrics->connectionStrength->getLabel(), 'color' => null, 'classes' => implode(' ', $color)]],
            ]),
            $line('strongest_connection', 'lucide-user', $metrics->strongestConnectionName),
            $line('first_email', 'lucide-mail', $date($metrics->firstEmailAt)),
            $line('last_email', 'lucide-mail', $date($metrics->lastEmailAt)),
            $line('first_calendar', 'lucide-calendar', $date($metrics->firstMeetingAt)),
            $line('last_calendar', 'lucide-calendar', $date($metrics->lastMeetingAt)),
            $line('next_calendar', 'lucide-calendar', $this->cells->dateTime($metrics->nextMeetingAt, $zone)),
        ];
    }

    /**
     * @return Collection<string, TableColumn>
     */
    private function shown(Workspace $workspace): Collection
    {
        return collect($this->columns->for($workspace))->filter(function (TableColumn $column): bool {
            if (! $column->attribute instanceof CustomAttribute) {
                return $column->name === self::OWNER;
            }

            if ($column->kind !== CellKind::Records || $column->attribute->relationshipDefinition() instanceof CustomAttributeRelationship) {
                return true;
            }

            $this->missingDefinitions->report($column->attribute);

            return false;
        });
    }

    /**
     * @param  array<string, mixed>  $cell
     * @return Detail
     */
    private function line(string $name, string $label, string $icon, CellKind $kind, array $cell): array
    {
        return ['name' => $name, 'label' => $label, 'icon' => IconPath::for($icon), 'kind' => $kind->value, 'cell' => $cell];
    }
}
