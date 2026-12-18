<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use Filament\Notifications\Notification;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;

final readonly class ReviewNotice
{
    private const array COMPANY_WORDING = ['restricted', 'removed', 'no_match', 'waiting', 'unchanged', 'saved'];

    public static function message(string $code, EnrichmentKind $kind = EnrichmentKind::PeopleLinkedIn): string
    {
        $key = match ($code) {
            'restricted', 'not_eligible' => 'restricted',
            'allowance', 'budget', 'ceiling', 'failed', 'no_match', 'waiting', 'unchanged', 'invalid', 'removed' => $code,
            'rate_limited', EnrichmentStatus::Queued->value, EnrichmentStatus::Running->value => 'waiting',
            EnrichmentStatus::Applied->value => 'saved',
            default => 'stale',
        };
        $company = $kind === EnrichmentKind::CompaniesProfile && in_array($key, self::COMPANY_WORDING, true);

        return __('enrichment::enrichment.'.($company ? "companies.{$key}" : $key));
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
    public static function applied(array $before, array $after, EnrichmentKind $kind = EnrichmentKind::PeopleLinkedIn): bool
    {
        $wrote = count($after['written'] ?? []) > count($before['written'] ?? []);
        if (isset($after['error']) || ($after['status'] ?? null) !== EnrichmentStatus::Applied->value) {
            Notification::make()->warning()->title(self::message($after['error'] ?? 'stale', $kind))->send();

            return $wrote;
        }

        Notification::make()->success()->title(self::message($wrote ? EnrichmentStatus::Applied->value : 'unchanged', $kind))->send();

        return $wrote;
    }
}
