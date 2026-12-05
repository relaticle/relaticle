<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Spatie\MarkdownResponse\Actions\DetectsMarkdownRequest;
use Spatie\MarkdownResponse\Enums\DetectionMethod;
use Spatie\MarkdownResponse\Support\Config;

final readonly class DocResponder
{
    /**
     * @param  Closure(): View  $html
     * @param  Closure(): string  $markdown
     */
    public function respond(Request $request, Closure $html, Closure $markdown, bool $noindex = false): View|Response
    {
        if (! config('markdown-response.enabled', true) || ! $this->asksForMarkdown($request)) {
            return $html();
        }

        return response($markdown(), 200, array_filter([
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Link' => '<'.$request->url().'>; rel="canonical"',
            'Content-Signal' => $this->contentSignal(),
            'X-Robots-Tag' => $noindex ? 'noindex, follow' : null,
        ]));
    }

    // The configured detector declines HEAD to protect the package's response cache, which docs never use.
    private function asksForMarkdown(Request $request): bool
    {
        $probe = $request;

        if ($request->isMethod('HEAD')) {
            $probe = $request->duplicate();
            $probe->setMethod('GET');
        }

        return Config::getAction('detection.detector', DetectsMarkdownRequest::class)($probe) instanceof DetectionMethod;
    }

    private function contentSignal(): string
    {
        /** @var array<string, string> $signals */
        $signals = config('markdown-response.content_signals', []);

        return collect($signals)
            ->map(fn (string $value, string $key): string => "{$key}={$value}")
            ->implode(', ');
    }
}
