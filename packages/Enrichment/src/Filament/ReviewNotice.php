<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use Filament\Notifications\Notification;
use Relaticle\Enrichment\Enums\EnrichmentStatus;

final readonly class ReviewNotice
{
    public static function message(string $code): string
    {
        return __('enrichment::enrichment.'.match ($code) {
            'restricted', 'not_eligible' => 'restricted',
            'allowance', 'budget', 'ceiling', 'failed', 'no_match', 'waiting', 'unchanged', 'invalid' => $code,
            'rate_limited', EnrichmentStatus::Queued->value, EnrichmentStatus::Running->value => 'waiting',
            EnrichmentStatus::Applied->value => 'saved',
            default => 'stale',
        });
    }

    /** @return array{action: string, id?: string}|null */
    public static function company(?string $waiting, mixed $choice): ?array
    {
        return match (true) {
            $waiting === null => null,
            $choice === 'create' && $waiting === '' => ['action' => 'create'],
            $choice === 'link' && $waiting !== '' => ['action' => 'link', 'id' => $waiting],
            default => ['action' => 'none'],
        };
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public static function applied(array $before, array $after): bool
    {
        $wrote = count($after['written'] ?? []) > count($before['written'] ?? []);
        if (isset($after['error']) || ($after['status'] ?? null) !== EnrichmentStatus::Applied->value) {
            Notification::make()->warning()->title(self::message($after['error'] ?? 'stale'))->send();

            return $wrote;
        }

        Notification::make()->success()->title(self::message($wrote ? EnrichmentStatus::Applied->value : 'unchanged'))->send();

        return $wrote;
    }
}
