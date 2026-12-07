<?php

declare(strict_types=1);

namespace App\Enums\CustomFields;

use App\Enums\CustomFieldType;
use App\Enums\OptionColor;
use App\Support\ChecklistHtml;
use Relaticle\CustomAttributes\Enums\OptionCategory;

enum TaskField: string
{
    public const string DONE_LABEL_KEY = 'enums/custom-fields.task.status.options.done';

    public const string CHECKLIST_INPUT_FORMAT = 'bulleted markdown items "- [ ]" and "- [x]" become a checklist, while numbered items such as "1. [ ]" stay a numbered list';

    public const string CHECKLIST_HTML_READ_FORMAT = 'read back as '.ChecklistHtml::ITEM.' with data-checked="true" or "false"';

    use CustomFieldTrait;

    /**
     * Task status tracking
     */
    case STATUS = 'status';

    /**
     * Task priority level
     */
    case PRIORITY = 'priority';

    /**
     * Detailed task description
     */
    case DESCRIPTION = 'description';

    /**
     * Task due date and time
     */
    case DUE_DATE = 'due_date';

    /**
     * Get the display name for the field
     *
     * @return string The human-readable field name
     */
    public function getDisplayName(): string
    {
        return match ($this) {
            self::STATUS => __('enums/custom-fields.task.status.name'),
            self::PRIORITY => __('enums/custom-fields.task.priority.name'),
            self::DESCRIPTION => __('enums/custom-fields.task.description.name'),
            self::DUE_DATE => __('enums/custom-fields.task.due_date.name'),
        };
    }

    /**
     * Get the field type
     *
     * @return string The type of form control to use
     */
    public function getFieldType(): string
    {
        return match ($this) {
            self::STATUS => CustomFieldType::STATUS->value,
            self::PRIORITY => CustomFieldType::SELECT->value,
            self::DESCRIPTION => CustomFieldType::RICH_EDITOR->value,
            self::DUE_DATE => CustomFieldType::DATE_TIME->value,
        };
    }

    /**
     * Get whether this field is system defined
     *
     * @return bool True if the field is system defined
     */
    public function isSystemDefined(): bool
    {
        return match ($this) {
            self::STATUS, self::PRIORITY => true,
            default => false,
        };
    }

    /**
     * @return array<string, string>|null
     */
    public function optionKeyColors(): ?array
    {
        return match ($this) {
            self::STATUS => [
                'enums/custom-fields.task.status.options.to_do' => OptionColor::Purple->value,
                'enums/custom-fields.task.status.options.in_progress' => OptionColor::Blue->value,
                self::DONE_LABEL_KEY => OptionColor::Green->value,
            ],
            self::PRIORITY => [
                'enums/custom-fields.task.priority.options.low' => OptionColor::Gray->value,
                'enums/custom-fields.task.priority.options.medium' => OptionColor::Amber->value,
                'enums/custom-fields.task.priority.options.high' => OptionColor::Red->value,
            ],
            default => null,
        };
    }

    /** @return array<string, OptionCategory>|null */
    public function getOptionCategories(): ?array
    {
        return match ($this) {
            self::STATUS => [
                __('enums/custom-fields.task.status.options.to_do') => OptionCategory::Unstarted,
                __('enums/custom-fields.task.status.options.in_progress') => OptionCategory::Started,
                __(self::DONE_LABEL_KEY) => OptionCategory::Completed,
            ],
            default => null,
        };
    }

    /**
     * Get field description (tooltip)
     *
     * @return string The field description
     */
    public function getDescription(): string
    {
        return match ($this) {
            self::STATUS => 'Current status of the task',
            self::PRIORITY => 'Priority level for this task',
            self::DESCRIPTION => 'Detailed description of what needs to be done',
            self::DUE_DATE => 'When this task needs to be completed by',
        };
    }
}
