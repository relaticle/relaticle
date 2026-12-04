<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

use Relaticle\Cloud\Marketing\Enums\ConnectableAssistant;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

/**
 * @phpstan-type HubQuestion array{question: string, search: string, path: string, url: string}
 * @phpstan-type AgentLink array{title: string, description: string, url: string, icon: ?string, topic: ?string}
 */
final readonly class DocsHub
{
    // Each key names its strings under cloud::docs.hub.questions.{area}.{key}.
    private const array QUESTIONS = [
        DocUrl::HELP => [
            'custom_attribute' => 'help/custom-fields/add-and-manage-fields',
            'roles' => 'help/workspace/manage-members-and-roles',
            'restore' => 'help/records/restore-deleted-records',
            'approval' => 'help/ai-assistant/approve-what-the-assistant-changes',
        ],
        DocUrl::DOCS => [
            'docker' => 'docs/self-hosting/overview',
            'upgrade' => 'docs/self-hosting/overview',
            'authentication' => 'docs/rest-api/authentication',
            'rate_limits' => 'docs/rest-api/rate-limits',
        ],
    ];

    private const array START_HERE = [
        'help/getting-started/create-your-first-company',
        'help/getting-started/add-your-first-person',
        'help/getting-started/track-a-deal-through-the-pipeline',
        'help/getting-started/import-your-existing-data',
        'help/getting-started/invite-your-team',
    ];

    private const string ASSISTANT_GUIDE = 'help/ai-assistant/connect-claude-or-chatgpt';

    private const string MCP_GUIDE = 'docs/mcp/overview';

    public function __construct(private DocsRepository $repository) {}

    /** @return list<HubQuestion> */
    public function questions(string $area): array
    {
        $questions = [];

        foreach (self::QUESTIONS[$area] ?? [] as $key => $path) {
            $page = $this->repository->find($path);

            if ($page instanceof DocPage) {
                $questions[] = [
                    'question' => __("cloud::docs.hub.questions.{$area}.{$key}.question", ['name' => config()->string('chat.assistant_name')]),
                    'search' => __("cloud::docs.hub.questions.{$area}.{$key}.search"),
                    'path' => $path,
                    'url' => DocUrl::page($page),
                ];
            }
        }

        return $questions;
    }

    /** @return list<DocPage> */
    public function startHere(): array
    {
        return $this->pages(self::START_HERE);
    }

    /** @return list<AgentLink> */
    public function agentLinks(): array
    {
        $links = [];

        foreach ($this->pages([self::ASSISTANT_GUIDE]) as $guide) {
            foreach (ConnectableAssistant::cases() as $assistant) {
                $links[] = [
                    'title' => $assistant->label(),
                    'description' => $assistant->connectSummary(),
                    'url' => DocUrl::page($guide),
                    'icon' => $assistant->icon(),
                    'topic' => null,
                ];
            }
        }

        foreach ($this->pages([self::MCP_GUIDE]) as $guide) {
            $links[] = [
                'title' => $guide->title,
                'description' => $guide->description,
                'url' => DocUrl::page($guide),
                'icon' => null,
                'topic' => "{$guide->area}/{$guide->category}",
            ];
        }

        return $links;
    }

    /**
     * @param  list<string>  $paths
     * @return list<DocPage>
     */
    private function pages(array $paths): array
    {
        return array_values(array_filter(
            array_map($this->repository->find(...), $paths),
            fn (?DocPage $page): bool => $page instanceof DocPage,
        ));
    }
}
