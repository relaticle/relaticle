<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\Documentation\Events\DocsSearchMissed;
use Relaticle\Documentation\Queries\DocsSearchQuery;
use Relaticle\Documentation\Support\DocUrl;

/**
 * Phase 2 of the No Dead Ends contract. GuideToPageTool escorts the user to a
 * page they can act on; this answers the question outright from Relaticle's own
 * help center and developer guides, so "how do I connect my own agent" stops
 * being a dead end for a capability the product ships.
 */
final readonly class SearchDocsTool implements Tool
{
    public function __construct(private DocsSearchQuery $query) {}

    public function description(): string
    {
        return 'Search Relaticle\'s own product documentation, both the help center and the developer guides, '
            .'and get back the matching sections plus a link to each. Covers connecting external AI assistants '
            .'and MCP clients (Claude, ChatGPT, Cursor, Codex), access tokens, the REST API, self-hosting, '
            .'billing and plans, AI credits, imports, exports, custom attributes (custom fields), and every in-app feature. '
            .'Call this for any "how do I", "can Relaticle", or setup question instead of replying that you '
            .'only handle CRM data or have no information.';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()
                ->required()
                ->description('What the user wants to know, as English keywords. Translate a question asked in another language.'),
            'limit' => $schema->integer()
                ->description('Max documentation sections to return (default '.DocsSearchQuery::DEFAULT_RESULTS.', max '.DocsSearchQuery::MAX_RESULTS.').')
                ->default(DocsSearchQuery::DEFAULT_RESULTS),
        ];
    }

    public function handle(Request $request): string
    {
        $query = (string) $request->string('query');
        $results = $this->query->search(
            $query,
            (int) ($request['limit'] ?? DocsSearchQuery::DEFAULT_RESULTS),
            app()->getLocale(),
        );

        if ($results === []) {
            event(new DocsSearchMissed($query, 'rela', app()->getLocale()));

            return (string) json_encode([
                'results' => [],
                'note' => 'The documentation has no section on this. Tell the user it is not covered and '
                    .'link the help center: '.DocUrl::area(DocUrl::HELP),
            ], JSON_UNESCAPED_SLASHES);
        }

        return (string) json_encode([
            'results' => $results,
            'note' => 'First-party Relaticle documentation. Answer from it and cite the url as a markdown link.',
        ], JSON_UNESCAPED_SLASHES);
    }
}
