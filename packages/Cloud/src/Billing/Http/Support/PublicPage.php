<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Support;

use Relaticle\Cloud\Marketing\Support\LocalizedUrl;

/**
 * A page of the website in the language of the member. The app may live on another host.
 */
final readonly class PublicPage
{
    /**
     * @param  array<string, string>  $parameters
     */
    public static function url(string $name, array $parameters = []): string
    {
        return url()->getPublicUrl(LocalizedUrl::route($name, $parameters, absolute: false));
    }
}
