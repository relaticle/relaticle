<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Relaticle\Cloud\Docs\Support\DocResponder;
use Relaticle\Documentation\Http\Controllers\OpenApiSpecController;
use Relaticle\Documentation\Support\DocMarkdown;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

final readonly class ApiReferenceController
{
    public function __construct(
        private DocResponder $responder,
        private DocsRepository $repository,
        private DocMarkdown $docMarkdown,
    ) {}

    public function __invoke(Request $request): View|Response
    {
        return $this->responder->respond(
            $request,
            fn (): View => view('cloud::docs.api-reference', [
                'specExists' => OpenApiSpecController::specExists(),
                'guideUrl' => $this->guideUrl(),
            ]),
            $this->markdown(...),
        );
    }

    private function markdown(): string
    {
        return implode("\n\n", [
            $this->docMarkdown->indexLine(DocUrl::DOCS),
            '# '.__('API Reference'),
            __('cloud::docs.api_reference.markdown_intro'),
            implode("\n", [
                sprintf('- [%s](%s)', __('cloud::docs.api_reference.spec_json'), route('openapi.json')),
                sprintf('- [%s](%s)', __('cloud::docs.api_reference.spec_yaml'), route('openapi.yaml')),
                sprintf('- [%s](%s)', __('cloud::docs.api_reference.guide'), $this->guideUrl()),
            ]),
        ])."\n";
    }

    private function guideUrl(): string
    {
        $guide = $this->repository->find(DocUrl::DOCS.'/rest-api/'.DocUrl::OVERVIEW);

        return $guide instanceof DocPage ? DocUrl::page($guide) : DocUrl::area(DocUrl::DOCS);
    }
}
