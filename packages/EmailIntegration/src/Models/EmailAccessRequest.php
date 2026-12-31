<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Models;

use App\Models\User;
use App\Models\Workspace;
use App\Support\LikePattern;
use Carbon\CarbonImmutable;
use Database\Factories\EmailAccessRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Requests\AccessRequestListRequest;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\EmailIntegration\Services\EmailSearchService;

/**
 * @property EmailAccessRequestStatus $status
 * @property CarbonImmutable|null $expires_at
 */
#[Fillable([
    'requester_id',
    'owner_id',
    'email_id',
    'emailable_type',
    'emailable_id',
    'tier_requested',
    'status',
    'workspace_id',
    'decided_at',
    'decided_by',
    'expires_at',
])]
#[UseFactory(EmailAccessRequestFactory::class)]
final class EmailAccessRequest extends Model
{
    /**
     * @use HasFactory<EmailAccessRequestFactory>
     */
    use HasFactory, HasUlids;

    public const int EXPIRES_AFTER_DAYS = 30;

    protected function casts(): array
    {
        return [
            'status' => EmailAccessRequestStatus::class,
            'decided_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query
            ->where('status', EmailAccessRequestStatus::PENDING)
            ->where(fn (Builder $deadline): Builder => $deadline
                ->where('expires_at', '>', now())
                ->orWhere(fn (Builder $undated): Builder => $undated
                    ->whereNull('expires_at')
                    ->where('created_at', '>', now()->subDays(self::EXPIRES_AFTER_DAYS))));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function openFrom(Builder $query, User $requester): Builder
    {
        return $query->where('requester_id', $requester->getKey())->open();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function overdue(Builder $query): Builder
    {
        return $query
            ->where('status', EmailAccessRequestStatus::PENDING)
            ->where(fn (Builder $deadline): Builder => $deadline
                ->where('expires_at', '<=', now())
                ->orWhere(fn (Builder $undated): Builder => $undated
                    ->whereNull('expires_at')
                    ->where('created_at', '<=', now()->subDays(self::EXPIRES_AFTER_DAYS))));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function pendingIncomingFor(Builder $query, User $owner, Workspace $workspace): Builder
    {
        return $query
            ->where('owner_id', $owner->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->open()
            ->whereHas('email');
    }

    /**
     * The requests a member got or sent in the open workspace. One that ran out leaves the list until it is marked as expired.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function listedFor(Builder $query, User $user, bool $isSent): Builder
    {
        return $query
            ->with(['requester', 'owner', 'email' => function (BelongsTo $email) use ($user): void {
                $email->with(['shares', 'participants'])->withExists([
                    'accessRequests as viewer_has_pending_access_request' => fn (Builder $requests): Builder => $requests->scopes(['openFrom' => [$user]]),
                ]);
            }])
            ->where('workspace_id', $user->current_workspace_id)
            ->whereHas('email', fn (Builder $email): Builder => $email->where('workspace_id', $user->current_workspace_id))
            ->where(fn (Builder $listed): Builder => $listed
                ->open()
                ->orWhere('status', '!=', EmailAccessRequestStatus::PENDING))
            ->where($isSent ? 'requester_id' : 'owner_id', $user->getKey());
    }

    /**
     * Finds a subject only for a member who may read it.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function subjectContains(Builder $query, User $viewer, string $search): Builder
    {
        return $query->whereHas('email', function (Builder $email) use ($viewer, $search): void {
            /** @var Builder<Email> $email */
            $email->where('subject', 'ilike', '%'.LikePattern::escape($search).'%');
            resolve(EmailSearchService::class)->whereSubjectVisibleTo($email, $viewer);
        });
    }

    public static function countPendingIncomingFor(User $owner, ?Workspace $workspace): int
    {
        if (! $workspace instanceof Workspace) {
            return 0;
        }

        return self::query()->pendingIncomingFor($owner, $workspace)->count();
    }

    /**
     * The requests a member sent, or one of them alone.
     */
    public static function sentUrl(Workspace $workspace, ?string $requestId = null): string
    {
        return route('app.workspace.email.access-requests', [
            'workspace' => $workspace,
            ...$requestId === null ? ['tableFilters' => ['direction' => ['value' => AccessRequestListRequest::OUTGOING]]] : ['request' => $requestId],
        ]);
    }

    public function deadline(): ?CarbonImmutable
    {
        return $this->expires_at ?? $this->created_at?->addDays(self::EXPIRES_AFTER_DAYS);
    }

    public function requiresReview(): bool
    {
        return $this->tier_requested === EmailPrivacyTier::FULL->value;
    }

    public function accessLabel(): string
    {
        return __("filament/notifications/email-access-requested.level.{$this->tier_requested}");
    }

    public function visibleSubject(User $viewer): string
    {
        $email = $this->email;

        if (! $email instanceof Email || $viewer->cannot('view', $email)) {
            return __('filament/pages/email-access-requests.request.email_unavailable');
        }

        return $viewer->can('viewSubject', $email) ? $email->displaySubject() : __('filament/pages/email-inbox.subject.hidden');
    }

    public function visibleContext(User $viewer): ?string
    {
        $email = $this->email;

        return $email instanceof Email && $viewer->can('view', $email) ? $email->accessContext($viewer) : null;
    }

    public function withdrawalQuestion(User $viewer): string
    {
        return collect([
            __('filament/pages/email-access-requests.actions.cancel.modal_description', [
                'name' => $this->owner->name ?? __('filament/pages/email-access-requests.actions.fallback_user'),
            ]),
            $this->visibleSubject($viewer),
            $this->visibleContext($viewer),
        ])->filter(filled(...))->implode("\n");
    }

    public function approvalLabel(): string
    {
        return $this->requiresReview()
            ? __('filament/notifications/email-access-requested.review')
            : __('filament/notifications/email-access-requested.share');
    }

    public function isOpen(): bool
    {
        $deadline = $this->deadline();

        return $this->status === EmailAccessRequestStatus::PENDING
            && (! $deadline instanceof CarbonImmutable || $deadline->isFuture());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<Email, $this>
     */
    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }

    /**
     * @return BelongsTo<Email, $this>
     */
    public function emailIncludingHidden(): BelongsTo
    {
        return $this->email()->withTrashed()->withoutGlobalScope(ActiveAccountScope::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function emailable(): MorphTo
    {
        return $this->morphTo();
    }
}
