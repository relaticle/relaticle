@use(App\Filament\Actions\PreviewRecordAction)

<div
    data-company-dialogs
    x-data
    x-init="$wire.$on('deselectAllTableRecords', () => $dispatch('companies-deselected'))"
    x-effect="
        const open = $wire.mountedActions.at(-1)
        $dispatch('company-previewed', open?.name === @js(PreviewRecordAction::getDefaultName()) ? open.context.recordKey : null)
    "
>
    <x-filament-actions::modals />
</div>
