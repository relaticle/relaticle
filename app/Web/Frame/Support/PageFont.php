<?php

declare(strict_types=1);

namespace App\Web\Frame\Support;

use Filament\Support\Assets\Font;
use Filament\Support\Facades\FilamentAsset;

/**
 * The text font, which `php artisan filament:assets` publishes.
 */
final readonly class PageFont
{
    /**
     * The Latin file, asked for before the stylesheet names it.
     *
     * @return list<string>
     */
    public static function preloads(): array
    {
        $font = array_find(FilamentAsset::getFonts(['filament/filament']), static fn (Font $font): bool => $font->getId() === 'inter');
        $files = glob($font?->getPath().'/*-latin-wght-normal-*.woff2') ?: [];

        return $font === null || $files === [] ? [] : [asset($font->getRelativePublicPath().'/'.basename($files[0]))];
    }
}
