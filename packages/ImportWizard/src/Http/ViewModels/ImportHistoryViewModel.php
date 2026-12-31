<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\ViewModels;

use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CustomAttributes\PhoneValue;
use App\Support\IconPath;
use App\Support\PageLinks;
use App\Support\Words;
use App\Web\Records\Presenters\RecordTableProps;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\ImportWizard\Data\HistorySelection;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Queries\ImportHistoryQuery;

final readonly class ImportHistoryViewModel implements ProvidesInertiaProperties
{
    private const array COUNTS = ['total', 'created', 'updated', 'skipped', 'failed'];

    public function __construct(
        private User $user,
        private Workspace $workspace,
        private HistorySelection $selection,
        private ImportHistoryQuery $imports,
        private SettingsMenu $menu,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'selection' => $this->selection,
            'sizes' => HistorySelection::PAGE_SIZES,
            'types' => array_map(static fn (ImportEntityType $type): array => ['id' => $type->value, 'label' => $type->label()], ImportEntityType::cases()),
            'statuses' => array_map(static fn (ImportStatus $status): array => ['id' => $status->value, 'label' => $status->getLabel()], ImportStatus::started()),
            'imports' => $this->imports(...),
            'strings' => $this->strings(...),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function imports(): array
    {
        $page = $this->imports->paginate($this->workspace, $this->selection);

        return ['data' => array_map($this->row(...), array_values($page->items())), ...PageLinks::of($page)];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Import $import): array
    {
        $zone = $this->user->effectiveTimezone();
        $counts = array_combine(self::COUNTS, array_map(static fn (string $count): int => (int) $import->getAttribute("{$count}_rows"), self::COUNTS));

        return [
            'id' => $import->id,
            'type' => ['label' => $import->entity_type->label(), 'icon' => IconPath::for($import->entity_type->icon())],
            'file' => $import->file_name,
            'status' => ['value' => $import->status, 'label' => $import->status->getLabel()],
            'counts' => array_map(static fn (int $count): string => (string) Number::format($count), $counts),
            'summary' => collect($counts)
                ->filter()
                ->map(static fn (int $count, string $name): string => __("import-wizard-new::history.columns.{$name}").' '.Number::format($count))
                ->implode(' · '),
            'member' => $import->user?->name,
            'created' => [
                'ago' => $import->created_at?->diffForHumans(),
                'full' => $import->created_at?->setTimezone($zone)->translatedFormat(__('formats.php.date_time')),
                'short' => PhoneValue::date($import, 'created_at', null, $zone),
            ],
            'failedRowsUrl' => $import->getAttribute('failed_rows_exists')
                ? URL::temporarySignedRoute('import-history.failed-rows.download', now()->addHour(), ['import' => $import])
                : null,
            'isStalled' => $import->isStalled(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function strings(): array
    {
        return [
            'ui' => resolve(RecordTableProps::class)->interfaceStrings(CrmEntity::Company),
            'history' => [
                ...Words::of('import-wizard-new::history'),
                'status' => __('Status'),
                'empty' => __('filament-tables::table.empty.heading', ['model' => Str::lower(__('Imports'))]),
                'actions_label' => trans_choice('filament-tables::table.columns.actions.label', 2),
                'confirm' => __('filament-actions::modal.actions.confirm.label'),
            ],
            'filtering' => [
                'search' => Words::of('filament-tables::table.fields.search'),
                'filters' => Words::of('filament-tables::table.filters'),
                'open' => __('filament-tables::table.actions.filter.label'),
            ],
        ];
    }
}
