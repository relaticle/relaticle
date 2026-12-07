<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

final readonly class DocsMcpLinks
{
    public const string NAME = 'relaticle-docs';

    public const string PATH = 'docs-mcp';

    public static function claudeCode(string $url): string
    {
        return sprintf('claude mcp add --transport http %s %s', self::NAME, $url);
    }

    // Format from https://cursor.com/docs/context/mcp/install-links: the server's own mcp.json entry, base64 then URL-encoded.
    public static function cursor(string $url): string
    {
        $config = base64_encode((string) json_encode(['url' => $url], JSON_UNESCAPED_SLASHES));

        return sprintf('cursor://anysphere.cursor-deeplink/mcp/install?name=%s&config=%s', self::NAME, rawurlencode($config));
    }
}
