<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Relaticle\EmailIntegration\Data\AccessRequestListState;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Http\Requests\Concerns\ReadsListAddress;

/**
 * The requests the address asks for. Links in notifications that were sent already name the filters this way.
 */
final class AccessRequestListRequest extends FormRequest
{
    use ReadsListAddress;

    public const string OUTGOING = 'outgoing';

    public function toState(): AccessRequestListState
    {
        $only = $this->text('request');

        if ($only !== '') {
            return new AccessRequestListState(isSent: true, only: $only);
        }

        return new AccessRequestListState(
            $this->text('tableFilters.direction.value') === self::OUTGOING,
            null,
            $this->searched(),
            EmailAccessRequestStatus::tryFrom($this->text('tableFilters.status.value')),
            match ($this->text('sort')) {
                'created_at:asc' => 'asc',
                'created_at:desc' => 'desc',
                default => null,
            },
            $this->page(),
            $this->perPage('emails.requests.per_page'),
        );
    }
}
