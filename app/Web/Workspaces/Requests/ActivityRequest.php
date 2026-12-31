<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Requests;

use App\Domain\Workspaces\Data\AuditFilters;
use App\Domain\Workspaces\Support\AuditLabels;
use App\Enums\CreationSource;
use App\Web\Frame\Support\RequestedPage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;

/**
 * The part of the audit trail the address asks for, in the words the old page wrote into it, so a kept link still works.
 * What it does not know, it leaves out.
 */
final class ActivityRequest extends FormRequest
{
    public const array PAGE_SIZES = [25, 50, 100];

    public function part(): RequestedPage
    {
        return RequestedPage::of($this, 'workspace.activity', self::PAGE_SIZES);
    }

    /**
     * @param  string  $zone  A day begins where the reader is.
     */
    public function toFilters(string $zone): AuditFilters
    {
        $asked = $this->asked();

        return new AuditFilters(
            search: $this->part()->search,
            event: $asked['event'],
            type: $asked['type'],
            causer: $asked['causer'],
            source: CreationSource::tryFrom((string) $asked['source']),
            from: $asked['from'] === null ? null : $this->startOf($asked['from'], $zone)->utc(),
            before: $asked['until'] === null ? null : $this->startOf($asked['until'], $zone)->addDay()->utc(),
            isOldestFirst: ($this->sort()['direction'] ?? null) === 'asc',
        );
    }

    /**
     * @return array{event: ?string, type: ?string, causer: ?string, source: ?string, from: ?string, until: ?string}
     */
    public function asked(): array
    {
        $event = $this->text('filters.event.value');
        $type = $this->text('filters.subject_type.value');

        return [
            'event' => isset(AuditLabels::events()[$event]) ? $event : null,
            'type' => isset(AuditLabels::types()[$type]) ? $type : null,
            'causer' => $this->text('filters.causer.value') ?: null,
            'source' => CreationSource::tryFrom($this->text('filters.source.value'))?->value,
            'from' => $this->day('from'),
            'until' => $this->day('until'),
        ];
    }

    /**
     * @return array{column: string, direction: string}|null
     */
    public function sort(): ?array
    {
        return match ($this->text('sort')) {
            'created_at:asc' => ['column' => 'created_at', 'direction' => 'asc'],
            'created_at:desc' => ['column' => 'created_at', 'direction' => 'desc'],
            default => null,
        };
    }

    private function day(string $field): ?string
    {
        $day = $this->text("filters.created_at.{$field}");

        return Date::canBeCreatedFromFormat($day, 'Y-m-d') ? $day : null;
    }

    private function startOf(string $day, string $zone): CarbonImmutable
    {
        return CarbonImmutable::parse($day, $zone)->startOfDay();
    }

    /** A key can also be sent as a list, and then it says nothing. */
    private function text(string $key): string
    {
        $value = $this->query($key) ?? data_get($this->query(), $key);

        return is_string($value) ? $value : '';
    }
}
