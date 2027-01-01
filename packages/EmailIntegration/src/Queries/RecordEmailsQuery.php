<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Queries;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\VisibleEmailScope;
use Relaticle\EmailIntegration\Services\EmailSearchService;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\PreferredEmailCopyService;

/**
 * The emails of a record a viewer may see. One that several members synced comes once, as the copy most open to the viewer.
 */
final readonly class RecordEmailsQuery
{
    public const int PER_PAGE = 20;

    public function __construct(
        private EmailSearchService $search,
        private PreferredEmailCopyService $copies,
        private EmailVisibilityService $visibility,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Email&object{pivot: MorphPivot}>
     */
    public function paginate(User $viewer, Company|Opportunity|People $record, string $search, int $page): LengthAwarePaginator
    {
        if ($this->visibility->hidesRecordMailbox($record)) {
            return new LengthAwarePaginator([], 0, self::PER_PAGE);
        }

        $query = $record->emails()
            ->with([
                'from', 'labels', 'participants', 'shares', 'user', 'connectedAccount.user',
                'accessRequests' => fn (HasMany $requests): HasMany => $requests
                    ->where('workspace_id', $viewer->current_workspace_id)
                    ->scopes(['openFrom' => [$viewer]]),
            ])
            ->withReadStateFor($viewer->getKey());

        if (filled($search)) {
            $this->search->applyToQuery($query, $viewer, $search);
        }

        $this->copies->restrictToVisiblePreferredCopies($query->getQuery(), $viewer);

        $emails = $query->latest('sent_at')->paginate(self::PER_PAGE, ['*'], 'page', $page);

        $this->copies->hydrateMailboxAccess($emails->getCollection(), $viewer, $record);

        return $emails;
    }

    public function hasAny(User $viewer, Company|Opportunity|People $record): bool
    {
        return ! $this->visibility->hidesRecordMailbox($record) && $this->visible($viewer, $record)->exists();
    }

    public function find(User $viewer, Company|Opportunity|People $record, string $id): ?Email
    {
        if ($this->visibility->hidesRecordMailbox($record)) {
            return null;
        }

        return $this->visible($viewer, $record)
            ->with(['body', 'participants', 'labels', 'attachments', 'from'])
            ->whereKey($id)
            ->first();
    }

    /**
     * @return MorphToMany<Email, covariant Company|Opportunity|People>
     */
    private function visible(User $viewer, Company|Opportunity|People $record): MorphToMany
    {
        return $record->emails()->withGlobalScope('visible', new VisibleEmailScope($viewer));
    }
}
