<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\VisibleEmailScope;

final readonly class EmailSearchService
{
    /**
     * Match only fields the viewer is allowed to see. Subject and snippet stay
     * out of metadata-only rows. Participant search skips other people's BCC rows.
     *
     * @param  Builder<Email>|Relation<Email, *, *>  $query
     * @return Builder<Email>|Relation<Email, *, *>
     */
    public function applyToQuery(Builder|Relation $query, User $viewer, string $search): Builder|Relation
    {
        $needle = '%'.$search.'%';
        $viewerId = $viewer->getKey();

        return $query->where(function (Builder $outer) use ($needle, $viewerId): void {
            $outer->whereHas('participants', function (Builder $participantQuery) use ($needle, $viewerId): void {
                $participantQuery
                    ->where(function (Builder $roleGate) use ($viewerId): void {
                        $roleGate
                            ->where('role', '!=', EmailParticipantRole::BCC)
                            ->orWhereHas(
                                'email',
                                fn (Builder $ownedEmail): Builder => $ownedEmail->where('user_id', $viewerId),
                            );
                    })
                    ->where(function (Builder $match) use ($needle): void {
                        $match->where('name', 'ilike', $needle)
                            ->orWhere('email_address', 'ilike', $needle);
                    });
            });

            $outer->orWhere(function (Builder $subjectQuery) use ($needle, $viewerId): void {
                $subjectQuery
                    ->where('subject', 'ilike', $needle)
                    ->where(fn (Builder $access): Builder => $this->whereViewerCanSeeSubject($access, $viewerId));
            });

            $outer->orWhere(function (Builder $snippetQuery) use ($needle, $viewerId): void {
                $snippetQuery
                    ->where('snippet', 'ilike', $needle)
                    ->where(fn (Builder $access): Builder => $this->whereViewerCanSeeBody($access, $viewerId));
            });
        });
    }

    /**
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    public function whereSubjectVisibleTo(Builder $query, User $viewer): Builder
    {
        return $this->whereViewerCanSeeSubject(
            $query->withGlobalScope('visible', new VisibleEmailScope($viewer)),
            $viewer->getKey(),
        );
    }

    /**
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    private function whereViewerCanSeeSubject(Builder $query, string $viewerId): Builder
    {
        return $this->whereViewerHasAccessAtTiers($query, $viewerId, [
            EmailPrivacyTier::SUBJECT->value,
            EmailPrivacyTier::FULL->value,
        ]);
    }

    /**
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    private function whereViewerCanSeeBody(Builder $query, string $viewerId): Builder
    {
        return $this->whereViewerHasAccessAtTiers($query, $viewerId, [
            EmailPrivacyTier::FULL->value,
        ]);
    }

    /**
     * Match PrivacyService: a per-viewer share overrides the email default.
     *
     * @param  Builder<Email>  $query
     * @param  list<string>  $tiers
     * @return Builder<Email>
     */
    private function whereViewerHasAccessAtTiers(Builder $query, string $viewerId, array $tiers): Builder
    {
        return $query->where(function (Builder $access) use ($viewerId, $tiers): void {
            $access
                ->where('user_id', $viewerId)
                ->orWhereHas('shares', fn (Builder $shareQuery): Builder => $shareQuery
                    ->where('shared_with', $viewerId)
                    ->whereIn('tier', $tiers))
                ->orWhere(function (Builder $byDefault) use ($viewerId, $tiers): void {
                    $byDefault
                        ->whereIn('privacy_tier', $tiers)
                        ->whereDoesntHave('shares', fn (Builder $shareQuery): Builder => $shareQuery
                            ->where('shared_with', $viewerId));
                });
        });
    }
}
