<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Enums\PhoneTab;
use App\Enums\WorkspaceCapability;
use App\Filament\Pages\Records;
use App\Filament\Pages\Workspace\CustomAttributes;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\Words;
use App\Web\Records\Enums\RecordPage;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\Documentation\Support\DocUrl;

/**
 * What a list and a board of the same records share.
 */
final readonly class RecordCollectionProps
{
    public function __construct(
        private RecordTableProps $table,
        private RecordForm $form,
        private CanonicalRecordUrl $urls,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function of(RecordPage $records, User $user, Workspace $workspace): array
    {
        $entity = $records->entity();

        return [
            'entity' => $entity,
            'shape' => $records->shape(),
            'opensInForm' => $records->opensInForm(),
            'limits' => $this->table->limits(...),
            'periodUnits' => $this->table->periodUnits(...),
            'icon' => $entity->iconPath(),
            'viewerId' => $user->getKey(),
            'can' => fn (): array => $this->can($records, $user, $workspace),
            'attributeTypes' => fn (): array => $this->table->attributeTypes($user, $workspace),
            'attributeTargets' => Entities::getLookupOptions(...),
            'urls' => $this->urls($records, $workspace),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function strings(RecordPage $records): array
    {
        return [
            ...Words::of('filament/panel.tables'),
            'phone' => [...Words::of('filament/panel.phone'), 'layout' => __('filament/pages/boards.phone.layout')],
            'resource' => Words::of($records->entity()->words()),
            'export' => Words::of('filament-actions::export.modal'),
            'no_columns' => Words::of('filament-actions::export.notifications.no_columns'),
            'ui' => $this->table->interfaceStrings($records->entity()),
            'form' => $this->form->interfaceStrings(),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function can(RecordPage $records, User $user, Workspace $workspace): array
    {
        $model = $records->entity()->model();

        return [
            'create' => $user->can('create', $model),
            'update' => $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::RecordsUpdate),
            'import' => $records->importPage()::canAccess(),
            'export' => $user->can('exportAny', $model),
            'manageAttributes' => CustomAttributesPlugin::get()->isAuthorized(),
        ];
    }

    /**
     * @return array<string, ?string>
     */
    private function urls(RecordPage $records, Workspace $workspace): array
    {
        $list = $this->urls->listPageUrl($records->entity(), $workspace);

        return [
            'list' => $list,
            'import' => $records->importPage()::getUrl(),
            'editAttribute' => CustomAttributes::getUrl(['currentEntityType' => $records->entity()->value, 'action' => 'editField', 'actionComponent' => 'fields']),
            'back' => PhoneTab::forUrl($list) === PhoneTab::Records ? Records::getUrl() : null,
            'sortHelp' => DocUrl::helpPage('getting-started', 'find-anything-with-search-and-filters').'#sort-and-group-a-list',
        ];
    }
}
