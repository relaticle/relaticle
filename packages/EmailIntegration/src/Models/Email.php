<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Models;

use App\Filament\Pages\Dashboard;
use App\Models\Company;
use App\Models\Concerns\HasWorkspace;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Database\Factories\EmailFactory;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Config;
use Relaticle\EmailIntegration\Enums\EmailCategory;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPriority;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Enums\OutboxTab;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\EmailIntegration\Observers\EmailObserver;
use Relaticle\EmailIntegration\Policies\EmailPolicy;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\WorkspaceMemberDirectory;
use Relaticle\EmailIntegration\Support\EmailHtmlSanitizer;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $user_id
 * @property string $connected_account_id
 * @property string|null $rfc_message_id
 * @property string|null $provider_message_id
 * @property string|null $thread_id
 * @property string|null $in_reply_to
 * @property string $subject
 * @property string|null $snippet
 * @property CarbonInterface|null $sent_at
 * @property EmailDirection $direction
 * @property EmailFolder|null $folder
 * @property EmailStatus $status
 * @property EmailPrivacyTier $privacy_tier
 * @property bool $privacy_tier_customized
 * @property bool $has_attachments
 * @property bool $is_internal
 * @property EmailCreationSource $creation_source
 * @property string|null $batch_id
 * @property CarbonInterface|null $scheduled_for
 * @property string|null $last_error
 * @property int $attempts
 * @property CarbonInterface|null $linked_at
 * @property EmailPriority $priority
 * @property string|null $oauth_client_id
 * @property int|null $personal_access_token_id
 */
#[UsePolicy(EmailPolicy::class)]
#[ObservedBy(EmailObserver::class)]
#[ScopedBy([ActiveAccountScope::class])]
#[Fillable([
    'workspace_id',
    'user_id',
    'connected_account_id',
    'rfc_message_id',
    'provider_message_id',
    'thread_id',
    'in_reply_to',
    'subject',
    'snippet',
    'sent_at',
    'direction',
    'folder',
    'status',
    'privacy_tier',
    'privacy_tier_customized',
    'has_attachments',
    'is_internal',
    'creation_source',
    'batch_id',
    'scheduled_for',
    'last_error',
    'attempts',
    'linked_at',
    'priority',
])]
#[UseFactory(EmailFactory::class)]
final class Email extends Model
{
    public const int SUBJECT_MAX_LENGTH = 255;

    /**
     * @use HasFactory<EmailFactory>
     */
    use HasFactory, HasUlids, HasWorkspace, SoftDeletes;

    protected $attributes = [
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'privacy_tier_customized' => false,
        'status' => EmailStatus::SYNCED,
        'has_attachments' => false,
        'is_internal' => false,
        'creation_source' => EmailCreationSource::SYNC,
    ];

    /**
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    #[Scope]
    protected function forWorkspace(Builder $query, string $workspaceId): Builder
    {
        return $query->where('workspace_id', $workspaceId);
    }

    /**
     * A user's mail includes what teammates sent through the user's mailboxes, disconnected ones too.
     *
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    #[Scope]
    protected function ownedBy(Builder $query, User|Workspace $owner): Builder
    {
        if ($owner instanceof Workspace) {
            return $query->where('workspace_id', $owner->getKey());
        }

        return $query->where(fn (Builder $emails): Builder => $emails
            ->where('user_id', $owner->getKey())
            ->orWhereIn('connected_account_id', ConnectedAccount::query()
                ->withoutGlobalScopes()
                ->where('user_id', $owner->getKey())
                ->select('id')));
    }

    /**
     * Scope to mail that has actually been sent (excludes queued/sending/failed outbound
     * mail, which lives in the Outbox and has no sent_at yet).
     *
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    #[Scope]
    protected function sent(Builder $query): Builder
    {
        return $query->where('direction', EmailDirection::OUTBOUND)
            ->whereNotNull('sent_at');
    }

    /**
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    #[Scope]
    protected function composedBy(Builder $query, User $user): Builder
    {
        return $query
            ->where($query->qualifyColumn('user_id'), $user->getKey())
            ->where($query->qualifyColumn('workspace_id'), $user->current_workspace_id)
            ->where($query->qualifyColumn('direction'), EmailDirection::OUTBOUND)
            ->whereNot($query->qualifyColumn('status'), EmailStatus::SYNCED);
    }

    /**
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    #[Scope]
    protected function draftedBy(Builder $query, User $user): Builder
    {
        return $query
            ->where($query->qualifyColumn('user_id'), $user->getKey())
            ->where($query->qualifyColumn('workspace_id'), $user->current_workspace_id)
            ->where($query->qualifyColumn('status'), EmailStatus::DRAFT);
    }

    /**
     * An undo window and an assistant's hold are not scheduled sends, so the queued tab shows both at once, matching the
     * outbox badge.
     *
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    #[Scope]
    protected function inOutboxTab(Builder $query, OutboxTab $tab): Builder
    {
        $dueCutoff = now()->addSeconds(Config::integer('email-integration.outbox.undo_send_window_seconds'));

        return match ($tab) {
            OutboxTab::SCHEDULED => $query->where('status', EmailStatus::QUEUED)
                ->where('scheduled_for', '>', $dueCutoff)
                ->whereNot(fn (Builder $held): Builder => $held->createdOverMcp()),
            OutboxTab::QUEUED => $query->where('status', EmailStatus::QUEUED)
                ->where(fn (Builder $due): Builder => $due
                    ->whereNull('scheduled_for')
                    ->orWhere('scheduled_for', '<=', $dueCutoff)
                    ->orWhere(fn (Builder $held): Builder => $held->createdOverMcp())),
            OutboxTab::SENDING => $query->where('status', EmailStatus::SENDING),
            OutboxTab::FAILED => $query->where('status', EmailStatus::FAILED),
            OutboxTab::SENT => $query->where('status', EmailStatus::SENT)->where('sent_at', '>=', now()->subDay()),
        };
    }

    /**
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    #[Scope]
    protected function createdOverMcp(Builder $query): Builder
    {
        return $query->where('creation_source', EmailCreationSource::MCP);
    }

    /**
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    #[Scope]
    protected function inbox(Builder $query): Builder
    {
        return $query->where('direction', EmailDirection::INBOUND);
    }

    /**
     * Expose a per-viewer `is_read` boolean so list rows can render unread state
     * for the authenticated user (not the owner's global state).
     *
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    #[Scope]
    protected function withReadStateFor(Builder $query, string $userId): Builder
    {
        return $query->withExists(['reads as is_read' => fn (Builder $readQuery): Builder => $readQuery->where('user_id', $userId)]);
    }

    // Relations

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<ConnectedAccount, $this>
     */
    public function connectedAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedAccount::class);
    }

    /**
     * @return HasOne<EmailBody, $this>
     */
    public function body(): HasOne
    {
        return $this->hasOne(EmailBody::class);
    }

    /**
     * @return HasMany<EmailParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(EmailParticipant::class);
    }

    /**
     * @return HasMany<EmailParticipant, $this>
     */
    public function from(): HasMany
    {
        return $this->hasMany(EmailParticipant::class)->where('role', 'from');
    }

    public function fromParticipant(): ?EmailParticipant
    {
        return $this->participants->firstWhere('role', EmailParticipantRole::FROM);
    }

    /**
     * @return EloquentCollection<int, EmailParticipant>
     */
    public function toParticipants(): EloquentCollection
    {
        return $this->participants->where('role', EmailParticipantRole::TO);
    }

    /**
     * @return EloquentCollection<int, EmailParticipant>
     */
    public function ccParticipants(): EloquentCollection
    {
        return $this->participants->where('role', EmailParticipantRole::CC);
    }

    /**
     * The rule-based category stamped at sync. StoreEmailAction writes
     * `source = system`. The unmatched Other fallback is stored, not shown.
     */
    public function categoryLabel(): ?EmailLabel
    {
        $label = $this->labels->firstWhere('source', 'system');

        if (! $label instanceof EmailLabel) {
            return null;
        }

        $category = EmailCategory::tryFrom($label->label);

        if (! $category instanceof EmailCategory || ! $category->isVisible()) {
            return null;
        }

        return $label;
    }

    /**
     * Name of the mailbox that imported this email, for list-row "via …" copy.
     * Prefer the provider display name on the connected account, then the
     * teammate who linked that mailbox, then the address itself.
     */
    public function mailboxViaName(): ?string
    {
        $account = $this->connectedAccount;

        if ($account !== null) {
            if (filled($account->display_name)) {
                return $account->display_name;
            }

            if (filled($account->user?->name)) {
                return $account->user->name;
            }

            return $account->email_address ?: null;
        }

        return $this->user?->name;
    }

    public function senderMemberAvatarUrl(): ?string
    {
        if ($this->direction === EmailDirection::OUTBOUND) {
            return $this->user?->profile_photo_url;
        }

        $address = $this->fromParticipant()?->email_address;

        if (blank($address)) {
            return null;
        }

        return resolve(WorkspaceMemberDirectory::class)->find((string) $this->workspace_id, $address)['avatar'] ?? null;
    }

    /**
     * Connected mailboxes that hold a visible copy of this message. Email is
     * the mailbox address, never the Relaticle login.
     *
     * @var list<array{name: string, mailbox_email: string}>
     */
    public array $accessMailboxes = [];

    /**
     * @return EloquentCollection<int, EmailAttachment>
     */
    public function inlineAttachments(): EloquentCollection
    {
        return $this->attachments->where('is_inline', true);
    }

    /**
     * @return EloquentCollection<int, EmailAttachment>
     */
    public function downloadAttachments(): EloquentCollection
    {
        return $this->attachments->where('is_inline', false);
    }

    public function sentAtForViewer(): ?CarbonInterface
    {
        return $this->sent_at?->setTimezone(FilamentTimezone::get());
    }

    public function sanitizedBodyHtml(): ?string
    {
        return EmailHtmlSanitizer::sanitize($this->body?->body_html, $this->inlineAttachments());
    }

    /**
     * HTML to append when this message is replied to or forwarded. Prefers the
     * stored HTML. A plain-text-only body is escaped so the original is not dropped.
     */
    public function quotedBodyHtml(): ?string
    {
        $html = $this->body?->body_html;

        if (filled($html)) {
            return $html;
        }

        $text = $this->body?->body_text;

        if (blank($text)) {
            return null;
        }

        return nl2br(e($text), false);
    }

    public function quotedBelow(string $bodyHtml, bool $asForward): string
    {
        $quotedBodyHtml = $this->quotedBodyHtml();

        if (blank($quotedBodyHtml)) {
            return $bodyHtml;
        }

        return $bodyHtml.($asForward
            ? '<br><p><strong>---------- Forwarded message ----------</strong></p>'.$quotedBodyHtml
            : '<br><blockquote style="border-left:3px solid #ccc;margin-left:0;padding-left:1rem">'.$quotedBodyHtml.'</blockquote>');
    }

    /**
     * @return list<string>
     */
    public function replyRecipients(): array
    {
        return array_values($this->replyParticipants()
            ->map(fn (EmailParticipant $participant): string => (string) $participant->email_address)
            ->filter(fn (string $address): bool => $address !== '')
            ->all());
    }

    /**
     * @return EloquentCollection<int, EmailParticipant>
     */
    private function replyParticipants(): EloquentCollection
    {
        if ($this->direction === EmailDirection::OUTBOUND) {
            return $this->participants->where('role', EmailParticipantRole::TO);
        }

        $replyTo = $this->participants->where('role', EmailParticipantRole::REPLY_TO);

        return $replyTo->isNotEmpty()
            ? $replyTo
            : $this->participants->where('role', EmailParticipantRole::FROM);
    }

    /**
     * Reply-all recipient addresses: the reply recipients PLUS the to/cc recipients
     * (never bcc), excluding the replying user's own account address. De-duplicated
     * case-insensitively. Operates on the loaded `participants` relation.
     *
     * @return list<non-empty-string>
     */
    public function replyAllRecipients(?string $excludeAddress = null): array
    {
        $normalizedExclude = $excludeAddress !== null ? strtolower($excludeAddress) : null;

        return array_values(collect($this->replyRecipients())
            ->merge($this->participants
                ->whereIn('role', [EmailParticipantRole::TO, EmailParticipantRole::CC])
                ->map(fn (EmailParticipant $participant): string => (string) $participant->email_address))
            ->filter(fn (string $address): bool => $address !== '' && strtolower($address) !== $normalizedExclude)
            ->unique(fn (string $address): string => strtolower($address))
            ->all());
    }

    /**
     * @return HasMany<EmailAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class);
    }

    /**
     * @return HasMany<EmailShare, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(EmailShare::class);
    }

    /**
     * @return HasMany<EmailAccessRequest, $this>
     */
    public function accessRequests(): HasMany
    {
        return $this->hasMany(EmailAccessRequest::class);
    }

    public function displaySubject(): string
    {
        return filled($this->subject) ? $this->subject : __('filament/pages/email-inbox.subject.none');
    }

    public function isSharingBlocked(): bool
    {
        return resolve(EmailVisibilityService::class)->isHiddenFromTeammate($this);
    }

    public function accessContext(User $viewer): string
    {
        $outbound = $this->direction === EmailDirection::OUTBOUND;
        $participant = $outbound ? $this->toParticipants()->first() : $this->fromParticipant();
        $direction = $outbound ? 'to' : 'from';

        return collect([
            $participant === null ? null : __("filament/notifications/email-access-requested.{$direction}", [
                'name' => $participant->name ?: $participant->email_address,
            ]),
            $this->sent_at?->setTimezone($viewer->effectiveTimezone())->isoFormat(__('formats.iso.date_at_time')),
        ])->filter()->implode(' · ');
    }

    public function appUrlFor(User $viewer): string
    {
        return $this->appUrl($viewer->can('viewBody', $this));
    }

    public function appUrl(bool $openReader): string
    {
        return Dashboard::getUrl(
            $openReader ? ['email' => $this->getKey()] : [],
            panel: 'app',
            tenant: $this->workspace,
        );
    }

    public function hasPendingAccessRequestFrom(User $viewer): bool
    {
        return $this->accessRequests()->openFrom($viewer)->exists();
    }

    public function canBeRequestedBy(User $user): bool
    {
        if ($user->cannot('requestAccess', $this)) {
            return false;
        }

        if ($this->relationLoaded('accessRequests')) {
            return ! $this->accessRequests->contains(fn (EmailAccessRequest $request): bool => $request->requester_id === $user->getKey() && $request->isOpen());
        }

        return ! $this->hasPendingAccessRequestFrom($user);
    }

    /**
     * @return HasMany<EmailRead, $this>
     */
    public function reads(): HasMany
    {
        return $this->hasMany(EmailRead::class);
    }

    /**
     * @return HasMany<EmailLabel, $this>
     */
    public function labels(): HasMany
    {
        return $this->hasMany(EmailLabel::class);
    }

    /**
     * @return MorphToMany<People, $this>
     */
    public function people(): MorphToMany
    {
        return $this->morphedByMany(People::class, 'emailable');
    }

    /**
     * @return MorphToMany<Company, $this>
     */
    public function companies(): MorphToMany
    {
        return $this->morphedByMany(Company::class, 'emailable');
    }

    /**
     * @return MorphToMany<Opportunity, $this>
     */
    public function opportunities(): MorphToMany
    {
        return $this->morphedByMany(Opportunity::class, 'emailable');
    }

    /**
     * @return BelongsTo<EmailBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(EmailBatch::class, 'batch_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'direction' => EmailDirection::class,
            'folder' => EmailFolder::class,
            'status' => EmailStatus::class,
            'privacy_tier' => EmailPrivacyTier::class,
            'privacy_tier_customized' => 'boolean',
            'creation_source' => EmailCreationSource::class,
            'has_attachments' => 'boolean',
            'is_internal' => 'boolean',
            'scheduled_for' => 'datetime',
            'attempts' => 'integer',
            'linked_at' => 'datetime',
            'priority' => EmailPriority::class,
        ];
    }
}
