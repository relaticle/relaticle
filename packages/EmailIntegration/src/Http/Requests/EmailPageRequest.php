<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Relaticle\EmailIntegration\Data\EmailListState;
use Relaticle\EmailIntegration\Enums\EmailPageTab;
use Relaticle\EmailIntegration\Enums\OutboxTab;
use Relaticle\EmailIntegration\Http\Requests\Concerns\ReadsListAddress;

/**
 * The list the address asks for.
 */
final class EmailPageRequest extends FormRequest
{
    use ReadsListAddress;

    // Links in notifications that were sent already name the status this way.
    public const string STATUS = 'tableFilters.status_tab.value';

    private const string RETIRED_FAILED_TAB = 'failed';

    public function tab(): EmailPageTab
    {
        return $this->asksForRetiredTab() ? EmailPageTab::OUTBOX : (EmailPageTab::tryFrom($this->text('tab')) ?? EmailPageTab::DRAFTS);
    }

    public function toState(): EmailListState
    {
        return new EmailListState(
            $this->searched(),
            $this->sort(),
            $this->asksForRetiredTab() ? OutboxTab::FAILED : (OutboxTab::tryFrom($this->text(self::STATUS)) ?? OutboxTab::QUEUED),
            $this->page(),
            $this->perPage("emails.{$this->tab()->value}.per_page"),
        );
    }

    private function asksForRetiredTab(): bool
    {
        return $this->text('tab') === self::RETIRED_FAILED_TAB;
    }

    /**
     * @return array{column: string, direction: 'asc'|'desc'}|null
     */
    private function sort(): ?array
    {
        [$column, $direction] = [...explode(':', $this->text('sort'), 2), ''];

        if (! in_array($column, $this->tab()->sortable(), true) || ! in_array($direction, ['asc', 'desc'], true)) {
            return null;
        }

        return ['column' => $column, 'direction' => $direction];
    }
}
