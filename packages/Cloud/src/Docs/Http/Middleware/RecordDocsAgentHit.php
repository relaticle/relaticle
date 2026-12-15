<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Relaticle\Cloud\Docs\Actions\RecordAgentHit;
use Symfony\Component\HttpFoundation\Response;

final readonly class RecordDocsAgentHit
{
    public function __construct(private RecordAgentHit $recordAgentHit) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        $agent = $this->agent($request);

        if ($agent === null || ! $request->isMethod('GET') || ! $response instanceof Response || ! $response->isSuccessful()) {
            return $response;
        }

        $day = now()->toImmutable();
        $path = $request->path();
        $format = $this->format($response);

        defer(function () use ($day, $path, $agent, $format): void {
            $this->recordAgentHit->execute($day, $path, $agent, $format);
        });

        return $response;
    }

    private function agent(Request $request): ?string
    {
        $userAgent = (string) $request->userAgent();

        /** @var list<string> $agents */
        $agents = config('marketing.docs.agent_user_agents', []);

        return array_find($agents, fn (string $agent): bool => Str::contains($userAgent, $agent, ignoreCase: true));
    }

    private function format(Response $response): string
    {
        return Str::startsWith((string) $response->headers->get('Content-Type'), ['text/markdown', 'text/plain'])
            ? 'markdown'
            : 'html';
    }
}
