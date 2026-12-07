<?php

declare(strict_types=1);

namespace App\Filament\CustomAttributes;

use App\Filament\RichEditor\ChecklistPlugin;
use App\Filament\RichEditor\SlashMenuPlugin;
use App\Models\CustomAttribute as AppCustomAttribute;
use App\Support\Media\RichContentAttachments;
use App\Support\Media\UploadAllowlist;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\RichEditor\ToolbarButtonGroup;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\RichEditorFieldType as PackageRichEditorFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class RichEditorFieldType extends BaseFieldType
{
    /** @var list<string> */
    private const array FLOATING_TOOLBAR = ['bold', 'italic', 'underline', 'strike', 'code', 'highlight', 'link'];

    // TipTap detaches a hidden floating toolbar, and Filament's dropdown then rewrites its trigger's ARIA
    // on every mutation it sees. That loops forever in WebKit, so a detached dropdown keeps its trigger.
    private const string KEEP_TRIGGER_WHILE_DETACHED = <<<'JS'
        const getTrigger = $data.getTrigger;
        $data.getTrigger = function () {
            return this.$el.isConnected || ! this.activeTrigger ? getTrigger.call(this) : this.activeTrigger;
        };
        JS;

    // The floating UI plugin keeps the open panel's positioning loop in a closure that re-attaching the
    // toolbar orphans, and the loop then throws on every scroll. Closing the panel on teardown stops it.
    private const string CLOSE_PANEL_ON_DESTROY = <<<'JS'
        const destroy = $data.destroy;
        $data.destroy = function () {
            this.$refs.panel?.close();
            return destroy.call(this);
        };
        JS;

    public function configure(): FieldSchema
    {
        return (new PackageRichEditorFieldType)->configure()
            ->formComponent(fn (CustomAttribute $customAttribute): RichEditor => RichEditorComponent::make($customAttribute->getFieldName())
                ->plugins($this->plugins($customAttribute))
                ->toolbarButtons([])
                // Filament decides attachments by whether `attachFiles` sits in the toolbar,
                // and there is no toolbar: without this, an uploaded image saves as null.
                ->fileAttachments(true)
                ->fileAttachmentsVisibility('private')
                ->fileAttachmentsMaxSize((int) (UploadAllowlist::maxBytes() / 1024))
                ->dehydrateStateUsing(fn (mixed $state): mixed => is_string($state)
                    ? $this->attachments()->canonicalize($state)
                    : $state)
                ->saveUploadedFileAttachmentUsing(fn (TemporaryUploadedFile $file): string => $this->attachments()->saveUploadedFileAttachment($file))
                ->getFileAttachmentUrlUsing(fn (mixed $file): ?string => $this->attachments()->getFileAttachmentUrl($file))
                // The defaults carry the table controls, unreachable otherwise without a toolbar.
                ->floatingToolbars(function (RichEditor $component): array {
                    $tools = $component->getTools();
                    $tools['paragraph']->label(__('filament/rich-editor.slash_menu.items.paragraph.label'));
                    $tools['h1']->label(__('filament/rich-editor.slash_menu.items.h1.label'));
                    $tools['h2']->label(__('filament/rich-editor.slash_menu.items.h2.label'));
                    $tools['h3']->label(__('filament/rich-editor.slash_menu.items.h3.label'));

                    return [
                        'paragraph' => $this->selectionToolbar(),
                        'heading' => $this->selectionToolbar(),
                        ...$component->getDefaultFloatingToolbars(),
                    ];
                })
                ->extraAttributes(fn (RichEditor $component): array => [
                    ...SlashMenuPlugin::attributes($component),
                    ...($customAttribute instanceof AppCustomAttribute && $customAttribute->isDocument() ? ['class' => 'fi-fo-rich-editor-seamless'] : []),
                ]))
            ->tableColumn(RichTextColumn::class)
            ->infolistEntry(RichContentEntry::class);
    }

    public function normalize(string $value, CustomAttribute $customAttribute): string
    {
        return RichContentRenderer::make($value)
            ->plugins($this->plugins($customAttribute))
            ->getEditor()
            ->getHTML();
    }

    /** @return list<RichContentPlugin> */
    private function plugins(CustomAttribute $customAttribute): array
    {
        $plugins = [SlashMenuPlugin::make()];

        if ($customAttribute instanceof AppCustomAttribute && $customAttribute->holdsChecklists()) {
            $plugins[] = ChecklistPlugin::make();
        }

        return $plugins;
    }

    private function attachments(): RichContentAttachments
    {
        return RichContentAttachments::forWorkspace((string) Filament::getTenant()?->getKey());
    }

    /** @return list<string | ToolbarButtonGroup> */
    private function selectionToolbar(): array
    {
        return [
            ToolbarButtonGroup::make(
                __('filament/rich-editor.selection_toolbar.text_style'),
                ['paragraph', 'h1', 'h2', 'h3'],
            )
                ->textualButtons()
                ->extraAttributes(['x-init' => self::KEEP_TRIGGER_WHILE_DETACHED.self::CLOSE_PANEL_ON_DESTROY]),
            ...self::FLOATING_TOOLBAR,
        ];
    }
}
