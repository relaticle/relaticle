<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Data\EmailListState;
use Relaticle\EmailIntegration\Enums\EmailPageTab;
use Relaticle\EmailIntegration\Enums\OutboxTab;

/**
 * The list the address asks for. An address nobody can make by hand still opens the page, so nothing here is refused.
 */
final class EmailPageRequest extends FormRequest
{
    public const array PAGE_SIZES = [25, 50, 100];

    // Links in notifications that were sent already name the status this way.
    public const string STATUS = 'tableFilters.status_tab.value';

    private const string RETIRED_FAILED_TAB = 'failed';

    private const int LONGEST_SEARCH = 1000;

    // The database cannot count to the rows of a page far beyond this one.
    private const int LAST_PAGE = 1_000_000;

    public function tab(): EmailPageTab
    {
        return $this->asksForRetiredTab() ? EmailPageTab::OUTBOX : (EmailPageTab::tryFrom($this->text('tab')) ?? EmailPageTab::DRAFTS);
    }

    public function toState(): EmailListState
    {
        return new EmailListState(
            Str::limit($this->text('search'), self::LONGEST_SEARCH, ''),
            $this->sort(),
            $this->asksForRetiredTab() ? OutboxTab::FAILED : (OutboxTab::tryFrom($this->text(self::STATUS)) ?? OutboxTab::QUEUED),
            min(self::LAST_PAGE, max(1, $this->integer('page', 1))),
            $this->perPage(),
        );
    }

    private function asksForRetiredTab(): bool
    {
        return $this->text('tab') === self::RETIRED_FAILED_TAB;
    }

    /** A key can also be sent as a list, and then it says nothing. */
    private function text(string $key): string
    {
        $value = $this->input($key);

        return is_string($value) ? $value : '';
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

    /** The size a member picked for a list stays until they sign out. */
    private function perPage(): int
    {
        $key = "emails.{$this->tab()->value}.per_page";

        if (in_array($this->integer('perPage'), self::PAGE_SIZES, true)) {
            $this->session()->put($key, $this->integer('perPage'));
        }

        return (int) $this->session()->get($key, self::PAGE_SIZES[0]);
    }
}
