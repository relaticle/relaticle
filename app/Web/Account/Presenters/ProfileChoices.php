<?php

declare(strict_types=1);

namespace App\Web\Account\Presenters;

use DateTimeZone;
use Illuminate\Support\Facades\Date;
use Locale;

final readonly class ProfileChoices
{
    /**
     * IANA identifiers labelled with their current UTC offset, so the list is
     * scannable without knowing every region name by heart.
     *
     * @return array<string, string>
     */
    public static function timezones(): array
    {
        return array_map(
            static fn (string $identifier): string => "{$identifier} (UTC".Date::now($identifier)->format('P').')',
            array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()),
        );
    }

    /**
     * @return array<string, string>
     */
    public static function locales(): array
    {
        /** @var list<string> $codes */
        $codes = config('app.available_locales');

        return array_map(
            static fn (string $code): string => mb_ucfirst((string) Locale::getDisplayLanguage($code, $code)),
            array_combine($codes, $codes),
        );
    }
}
