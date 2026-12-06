<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Support;

use App\Support\Locales;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The one place that knows how a content path maps onto a public URL.
 *
 * Both areas keep two segments (/help/{category}/{slug}, /developers/{category}/{slug}),
 * except that a developer page named `overview` owns its category URL
 * (/developers/{category}). Nav, search index, and every view resolve links through
 * here so that shape is stated once.
 */
final readonly class DocUrl
{
    public const string HELP = 'help';

    public const string DOCS = 'docs';

    public const string OVERVIEW = 'overview';

    public static function root(): string
    {
        return rtrim(Config::string('documentation.public_url'), '/');
    }

    public static function helpPage(string $category, string $slug): string
    {
        return self::area(self::HELP)."/{$category}/{$slug}";
    }

    public static function helpCategory(string $category): string
    {
        return self::area(self::HELP)."/{$category}";
    }

    public static function docsPage(string $slug): string
    {
        return self::area(self::DOCS)."/{$slug}";
    }

    public static function page(DocPage $page): string
    {
        return match (true) {
            $page->area === self::HELP => self::helpPage($page->category, $page->slug),
            $page->slug === self::OVERVIEW => self::docsPage($page->category),
            default => self::docsPage("{$page->category}/{$page->slug}"),
        };
    }

    /**
     * The `.md` variant every page and category answers to, which is what the
     * article's "copy page" action fetches and the HTML head points agents at.
     */
    public static function markdown(DocPage|DocCategory $doc): string
    {
        return ($doc instanceof DocPage ? self::page($doc) : self::category($doc)).'.md';
    }

    /** The per-area index is English only, so every locale points at the same file. */
    public static function llmsTxt(string $area): string
    {
        return Locales::within('en', fn (): string => self::area($area)).'/llms.txt';
    }

    public static function category(DocCategory $category): string
    {
        $slug = Str::after($category->path, '/');

        return $category->area === self::HELP ? self::helpCategory($slug) : self::docsPage($slug);
    }

    public static function area(string $area): string
    {
        return self::root().self::localePrefix().($area === self::HELP ? '/help' : '/developers');
    }

    public static function localePrefix(): string
    {
        $locale = app()->getLocale();

        return Route::has("{$locale}.help.index") ? "/{$locale}" : '';
    }

    public static function areaTitle(string $area): string
    {
        return $area === self::HELP ? __('Help center') : __('Developers');
    }
}
