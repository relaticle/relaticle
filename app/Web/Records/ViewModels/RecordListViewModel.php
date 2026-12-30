<?php

declare(strict_types=1);

namespace App\Web\Records\ViewModels;

use App\Domain\Records\Data\OpenedTable;
use App\Filament\Pages\Records;
use App\Filament\Pages\Workspace\CustomAttributes;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\Words;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Presenters\RecordTableProps;
use Inertia\Inertia;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\Documentation\Support\DocUrl;

final readonly class RecordListViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        private RecordPage $records,
        private User $user,
        private Workspace $workspace,
        private OpenedTable $opened,
        private int $page,
        private RecordTableProps $table,
        private RecordForm $form,
        private CanonicalRecordUrl $urls,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $entity = $this->records->entity();

        return [
            'entity' => $entity,
            'shape' => $this->records->shape(),
            'table' => fn (): array => $this->table->table($entity, $this->user, $this->workspace, $this->opened),
            'fields' => fn (): array => $this->table->fields($entity, $this->user, $this->workspace, $this->opened),
            'views' => fn (): array => $this->table->views($entity, $this->opened, $this->user->effectiveTimezone()),
            'rows' => Inertia::defer(fn (): array => $this->table->rows($entity, $this->user, $this->workspace, $this->opened, $this->page)),
            'limits' => $this->table->limits(...),
            'periodUnits' => $this->table->periodUnits(...),
            'icon' => $entity->iconPath(),
            'viewerId' => $this->user->getKey(),
            'can' => $this->can(...),
            'bulk' => fn (): array => $this->table->bulkActions($entity, $this->user, $this->workspace),
            'attributeTypes' => fn (): array => $this->table->attributeTypes($this->user, $this->workspace),
            'attributeTargets' => Entities::getLookupOptions(...),
            'urls' => $this->urls(),
            'strings' => $this->strings(...),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function can(): array
    {
        $model = $this->records->entity()->model();

        return [
            'create' => $this->user->can('create', $model),
            'import' => $this->records->importPage()::canAccess(),
            'export' => $this->user->can('exportAny', $model),
            'manageAttributes' => CustomAttributesPlugin::get()->isAuthorized(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function urls(): array
    {
        return [
            'list' => $this->urls->listPageUrl($this->records->entity(), $this->workspace),
            'import' => $this->records->importPage()::getUrl(),
            'editAttribute' => CustomAttributes::getUrl(['currentEntityType' => $this->records->entity()->value, 'action' => 'editField', 'actionComponent' => 'fields']),
            'back' => Records::getUrl(),
            'sortHelp' => DocUrl::helpPage('getting-started', 'find-anything-with-search-and-filters').'#sort-and-group-a-list',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function strings(): array
    {
        return [
            ...Words::of('filament/panel.tables'),
            'phone' => Words::of('filament/panel.phone'),
            'resource' => Words::of($this->records->entity()->words()),
            'export' => Words::of('filament-actions::export.modal'),
            'autofill' => Words::of('enrichment::enrichment.autofill'),
            'confidence' => Words::of('custom-attributes::custom-attributes.confidence'),
            'history' => Words::of('custom-attributes::custom-attributes.history'),
            'value_menu' => Words::of('custom-attributes::custom-attributes.value_menu'),
            'no_columns' => Words::of('filament-actions::export.notifications.no_columns'),
            'ui' => $this->table->interfaceStrings($this->records->entity()),
            'form' => $this->form->interfaceStrings(),
        ];
    }
}
