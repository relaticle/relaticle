<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

use Laravel\Ai\Enums\Lab;

final readonly class OpenRouterFallback
{
    public static function covers(?string $provider): bool
    {
        return $provider === Lab::OpenAI->value && filled(config('ai.providers.openrouter.key'));
    }

    public static function modelTag(string $model): string
    {
        return "openai/{$model}";
    }

    /**
     * The Security page promises that a request sent this way reaches OpenAI and nobody else.
     *
     * @return array{provider?: array{only: list<string>, data_collection: string}}
     */
    public static function requestOptions(Lab|string $provider): array
    {
        $name = $provider instanceof Lab ? $provider->value : $provider;

        return $name === Lab::OpenRouter->value
            ? ['provider' => ['only' => ['openai'], 'data_collection' => 'deny']]
            : [];
    }
}
