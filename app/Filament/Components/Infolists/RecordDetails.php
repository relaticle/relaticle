<?php

declare(strict_types=1);

namespace App\Filament\Components\Infolists;

use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Filament\Infolists\Components\Entry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Icon;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Relaticle\CustomAttributes\Facades\CustomAttributes;

final readonly class RecordDetails
{
    private const int VISIBLE_DETAIL_COUNT = 8;

    /**
     * @param  array<int, Entry>  $nativeEntries
     */
    public static function section(Company|People|Opportunity $record, array $nativeEntries, bool $editable = false, ?string $lockedReason = null): Section
    {
        $entries = self::entries($record, $nativeEntries, $editable)
            ->values()
            ->map(fn (Entry $entry): Entry => $entry
                ->inlineLabel()
                ->columnSpan(['default' => 'full', 'lg' => 'full']));

        $visible = $entries->take(self::VISIBLE_DETAIL_COUNT)->all();
        $overflow = $entries->skip(self::VISIBLE_DETAIL_COUNT)->all();

        return Section::make(__('filament/record-page.sections.details'))
            ->description(self::lockedNotice($lockedReason))
            ->contained(false)
            ->collapsible()
            ->persistCollapsed()
            ->id('record-details')
            ->schema([
                Group::make([
                    ...$visible,
                    ...self::overflowDetails($overflow),
                ])
                    ->dense()
                    ->extraAttributes(['x-data' => '{ showAllDetails: false }']),
            ])
            ->extraAttributes(['class' => 'fi-record-rail-section']);
    }

    /**
     * @param  array<int, Entry>  $entries
     */
    public static function highlights(array $entries, bool $canUpdate): Section
    {
        return Section::make(new HtmlString(sprintf(
            '<span class="max-sm:hidden">%s</span><span class="sm:hidden">%s</span>',
            e(__('filament/record-page.overview.highlights')),
            e(__('filament/record-page.sections.details')),
        )))
            ->contained(false)
            ->schema([
                Grid::make(['default' => 1, 'sm' => 2, 'xl' => 3])->schema(array_map(
                    fn (Entry $entry): Entry => $entry
                        ->columnSpan(1)
                        ->extraEntryWrapperAttributes(['class' => 'fi-record-highlight'], merge: true),
                    $entries,
                )),
                View::make('filament.app.phone-record-details-link')->viewData(['canUpdate' => $canUpdate]),
            ])
            ->extraAttributes(['class' => 'fi-record-overview-section fi-record-highlights']);
    }

    public static function recordInfo(): Section
    {
        return Section::make(__('filament/record-page.sections.record_info'))
            ->contained(false)
            ->collapsible()
            ->collapsed()
            ->dense()
            ->inlineLabel()
            ->schema([
                RecordChipEntry::make('creator.name')
                    ->label(__('filament/record-page.fields.created_by'))
                    ->beforeLabel(Icon::make('lucide-circle-user'))
                    ->visible(fn (Company|People|Opportunity $record): bool => self::hasMemberCreator($record)),
                TextEntry::make('created_by')
                    ->label(__('filament/record-page.fields.created_by'))
                    ->beforeLabel(Icon::make('lucide-circle-user'))
                    ->hidden(fn (Company|People|Opportunity $record): bool => self::hasMemberCreator($record)),
                TextEntry::make('created_at')
                    ->label(__('filament/record-page.fields.created_at'))
                    ->beforeLabel(Icon::make('lucide-calendar'))
                    ->dateTime(),
                TextEntry::make('updated_at')
                    ->label(__('filament/record-page.fields.updated_at'))
                    ->beforeLabel(Icon::make('lucide-refresh-cw'))
                    ->dateTime(),
            ])
            ->extraAttributes(['class' => 'fi-record-rail-section']);
    }

    /**
     * @param  array<int, Entry>  $nativeEntries
     * @return Collection<string, Entry>
     */
    public static function entries(Company|People|Opportunity $record, array $nativeEntries, bool $editable = false): Collection
    {
        $customAttributes = CustomAttributes::infolist()->forModel($record);

        $customAttributeIcons = resolve(WorkspaceCustomAttributes::class)
            ->forEntity((string) $record->getAttribute('workspace_id'), $record->getMorphClass())
            ->mapWithKeys(fn (CustomAttribute $field): array => [$field->getFieldName() => CustomAttributeType::tryFrom($field->type)?->icon()]);

        $nativeKeys = array_map(fn (Entry $entry): string => $entry->getName(), $nativeEntries);

        return collect($nativeEntries)
            ->concat($customAttributes->values()->map(fn (Entry $entry): Entry => $entry
                ->beforeLabel(Icon::make($customAttributeIcons->get($entry->getName()) ?? 'lucide-layout-grid'))))
            ->map(fn (Entry $entry): Entry => $entry->placeholder(__('filament/record-page.empty')))
            ->map(fn (Entry $entry): Entry => $editable ? EditableField::decorate($entry, $record, $nativeKeys) : $entry)
            ->keyBy(fn (Entry $entry): string => $entry->getName());
    }

    /**
     * @param  array<int, Entry>  $overflow
     * @return array<int, Component>
     */
    private static function overflowDetails(array $overflow): array
    {
        if ($overflow === []) {
            return [];
        }

        return [
            Group::make($overflow)->dense()->extraAttributes([
                'x-show' => 'showAllDetails',
                'x-cloak' => true,
            ]),
            View::make('filament.app.record-details-toggle'),
        ];
    }

    private static function lockedNotice(?string $reason): ?HtmlString
    {
        if ($reason === null) {
            return null;
        }

        return new HtmlString('<span class="fi-record-locked">'.svg('lucide-lock', 'size-3.5 shrink-0')->toHtml().'<span>'.e($reason).'</span></span>');
    }

    private static function hasMemberCreator(Company|People|Opportunity $record): bool
    {
        return ! $record->isSystemCreated() && $record->creator !== null;
    }
}
