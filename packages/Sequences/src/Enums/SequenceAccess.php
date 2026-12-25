<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Enums;

enum SequenceAccess: string
{
    case Edit = 'edit';
    case Enroll = 'enroll';
    case View = 'view';
    case None = 'none';

    public function covers(self $level): bool
    {
        return $this->rank() >= $level->rank();
    }

    public function label(): string
    {
        return (string) __("sequences::library.access.$this->value");
    }

    /** @return list<self> what one member can be given: more than nothing, because a member row only adds */
    public static function grantable(): array
    {
        return [self::Edit, self::Enroll, self::View];
    }

    /** What a person added by name gets first: one level more than everyone has. */
    public function next(): self
    {
        return match ($this) {
            self::None => self::View,
            self::View => self::Enroll,
            self::Enroll, self::Edit => self::Edit,
        };
    }

    private function rank(): int
    {
        return match ($this) {
            self::Edit => 3,
            self::Enroll => 2,
            self::View => 1,
            self::None => 0,
        };
    }
}
