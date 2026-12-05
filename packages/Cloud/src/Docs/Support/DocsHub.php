<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\Documentation\Support\HeadingAnchors;

/**
 * @phpstan-import-type NavSection from DocsNavigation
 *
 * @phpstan-type HubQuestion array{question: string, search: string, path: string, url: string}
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

    // The English anchor a question opens; a translation's anchor is the heading at the same position.
    private const array SECTIONS = [
        'docker' => 'quick-start',
        'upgrade' => 'upgrade',
    ];

    private const array START_HERE = [
        'help/getting-started/create-your-first-company',
        'help/getting-started/add-your-first-person',
        'help/getting-started/track-a-deal-through-the-pipeline',
        'help/getting-started/import-your-existing-data',
        'help/getting-started/invite-your-team',
    ];

    private const array PATHS = ['docs/mcp', 'docs/rest-api', 'docs/self-hosting'];

    private const string ASSISTANT_GUIDE = 'help/ai-assistant/connect-claude-or-chatgpt';

    public function __construct(
        private DocsRepository $repository,
        private DocsNavigation $navigation,
        private HeadingAnchors $anchors,
    ) {}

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
                    'url' => $this->sectionUrl($page, self::SECTIONS[$key] ?? null),
                ];
            }
        }

        return $questions;
    }

    /** @return list<DocPage> */
    public function startHere(): array
    {
        return array_values(array_filter(
            array_map($this->repository->find(...), self::START_HERE),
            fn (?DocPage $page): bool => $page instanceof DocPage,
        ));
    }

    /** @return list<NavSection> */
    public function paths(): array
    {
        $sections = array_column($this->navigation->forArea(DocUrl::DOCS), null, 'path');

        return array_values(array_filter(array_map(fn (string $path): ?array => $sections[$path] ?? null, self::PATHS)));
    }

    public function assistantGuide(): ?DocPage
    {
        return $this->repository->find(self::ASSISTANT_GUIDE);
    }

    private function sectionUrl(DocPage $page, ?string $englishAnchor): string
    {
        $english = $englishAnchor === null ? null : $this->repository->find($page->path, 'en');
        $position = $english instanceof DocPage ? array_search($englishAnchor, ($this->anchors)($english->body), true) : false;
        $anchor = is_int($position) ? (($this->anchors)($page->body)[$position] ?? null) : null;

        return DocUrl::page($page).($anchor === null ? '' : "#{$anchor}");
    }
}
