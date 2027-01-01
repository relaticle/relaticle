<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

use Illuminate\Support\Facades\Cookie;

/**
 * Drafts live in the browser, so signing out leaves a mark and the next sign-in page clears them.
 * A session that merely expired leaves none: the composer restores its drafts after sign-in.
 */
final readonly class SignedOutDrafts
{
    private const string COOKIE = 'chat_clear_drafts';

    private const int COOKIE_MINUTES = 60 * 24;

    public static function mark(): void
    {
        Cookie::queue(self::COOKIE, '1', self::COOKIE_MINUTES);
    }

    public static function takeMark(): bool
    {
        if (request()->cookie(self::COOKIE) === null) {
            return false;
        }

        Cookie::queue(Cookie::forget(self::COOKIE));

        return true;
    }
}
