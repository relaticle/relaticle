<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Presenters;

use App\Models\Workspace;
use App\Support\Words;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Which files a workspace takes as its logo, and what the field says about them.
 */
final readonly class LogoUpload
{
    /**
     * @return array{types: list<string>, kilobytes: int}
     */
    public static function rules(): array
    {
        return ['types' => Workspace::LOGO_MIME_TYPES, 'kilobytes' => Workspace::LOGO_MAX_KILOBYTES];
    }

    /**
     * @return array<string, mixed>
     */
    public static function words(): array
    {
        $types = array_map(static fn (string $type): string => Str::upper(Str::after($type, '/')), Workspace::LOGO_MIME_TYPES);

        return [
            ...Words::of('uploads.logo'),
            'description' => __('uploads.logo.description', ['max' => Number::fileSize(Workspace::LOGO_MAX_KILOBYTES * 1024)]),
            'too_large' => __('uploads.errors.too_large', ['max' => intdiv(Workspace::LOGO_MAX_KILOBYTES, 1024)]),
            // The page puts the type in.
            'wrong_type' => __('uploads.errors.mime_not_allowed', ['mime' => ':type', 'allowed' => implode(', ', $types)]),
        ];
    }
}
