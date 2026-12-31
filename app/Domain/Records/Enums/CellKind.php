<?php

declare(strict_types=1);

namespace App\Domain\Records\Enums;

use App\Enums\CustomAttributeType;

enum CellKind: string
{
    case Title = 'title';
    case Member = 'member';
    case Text = 'text';
    case Amount = 'amount';
    case Date = 'date';
    case DateTime = 'date_time';
    case Ago = 'ago';
    case Checkbox = 'checkbox';
    case Badges = 'badges';
    case Links = 'links';
    case RichText = 'rich_text';
    case Color = 'color';
    case Records = 'records';
    case Linked = 'linked';
    case Progress = 'progress';

    public static function forAttribute(CustomAttributeType $type): self
    {
        return match ($type) {
            CustomAttributeType::TEXT, CustomAttributeType::TEXTAREA, CustomAttributeType::NUMBER, CustomAttributeType::FILE_UPLOAD => self::Text,
            CustomAttributeType::CURRENCY => self::Amount,
            CustomAttributeType::DATE => self::Date,
            CustomAttributeType::DATE_TIME => self::DateTime,
            CustomAttributeType::CHECKBOX, CustomAttributeType::TOGGLE => self::Checkbox,
            CustomAttributeType::SELECT, CustomAttributeType::STATUS, CustomAttributeType::RADIO, CustomAttributeType::TOGGLE_BUTTONS,
            CustomAttributeType::MULTI_SELECT, CustomAttributeType::CHECKBOX_LIST, CustomAttributeType::TAGS_INPUT => self::Badges,
            CustomAttributeType::EMAIL, CustomAttributeType::PHONE, CustomAttributeType::LINK, CustomAttributeType::DOMAIN => self::Links,
            CustomAttributeType::RICH_EDITOR => self::RichText,
            CustomAttributeType::COLOR_PICKER => self::Color,
            CustomAttributeType::RECORD, CustomAttributeType::RELATIONSHIP => self::Records,
        };
    }

    public static function isSortable(CustomAttributeType $type): bool
    {
        return match (self::forAttribute($type)) {
            self::Links, self::Color => false,
            self::Badges => in_array($type, [CustomAttributeType::SELECT, CustomAttributeType::STATUS, CustomAttributeType::RADIO, CustomAttributeType::TOGGLE_BUTTONS], true),
            default => true,
        };
    }
}
