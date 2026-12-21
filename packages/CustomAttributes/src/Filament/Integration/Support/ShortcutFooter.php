<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Support;

use Filament\Actions\Action;
use Filament\Support\Enums\Alignment;

final class ShortcutFooter
{
    public static function apply(Action $action): Action
    {
        return $action
            ->modalFooterActionsAlignment(Alignment::End)
            ->modalCancelAction(fn (Action $action): Action => $action->extraAttributes(['data-shortcut' => 'ESC']))
            ->modalSubmitAction(fn (Action $action): Action => $action->keyBindings(['mod+enter'])->extraAttributes([
                'x-data' => '',
                'x-bind:data-shortcut' => "/Mac|iP/.test(navigator.platform) ? '⌘ ⏎' : 'Ctrl ⏎'",
            ]));
    }
}
