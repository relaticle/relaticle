<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Enums;

use Filament\Support\Contracts\HasLabel;

enum ImportStatus: string implements HasLabel
{
    case Uploading = 'uploading';
    case Mapping = 'mapping';
    case Reviewing = 'reviewing';
    case Previewing = 'previewing';
    case Importing = 'importing';
    case Completed = 'completed';
    case Failed = 'failed';

    /**
     * The import runs or ran, so nothing of the file changes any more.
     *
     * @return list<self>
     */
    public static function started(): array
    {
        return [self::Importing, self::Completed, self::Failed];
    }

    public function isStarted(): bool
    {
        return in_array($this, self::started(), true);
    }

    /**
     * The steps a member can open from here. Only a saved mapping leads to the last two.
     *
     * @return list<self>
     */
    public function reachable(): array
    {
        return match ($this) {
            self::Uploading, self::Mapping => [self::Mapping],
            self::Reviewing, self::Previewing => [self::Mapping, self::Reviewing, self::Previewing],
            self::Importing, self::Completed, self::Failed => [],
        };
    }

    public function getLabel(): string
    {
        return __('enums/import-status.'.$this->value);
    }
}
