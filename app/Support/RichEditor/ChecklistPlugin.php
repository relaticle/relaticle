<?php

declare(strict_types=1);

namespace App\Support\RichEditor;

use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Tiptap\Core\Extension;
use Tiptap\Nodes\TaskList;

/**
 * Lets the server read and write the checklists of a rich text value.
 */
final readonly class ChecklistPlugin implements RichContentPlugin
{
    public static function make(): self
    {
        return resolve(self::class);
    }

    /** @return array<Extension> */
    public function getTipTapPhpExtensions(): array
    {
        return [new TaskList, new TaskItem];
    }

    /** @return array<string> */
    public function getTipTapJsExtensions(): array
    {
        return [];
    }

    /** @return array<RichEditorTool> */
    public function getEditorTools(): array
    {
        return [];
    }

    /** @return array<Action> */
    public function getEditorActions(): array
    {
        return [];
    }
}
