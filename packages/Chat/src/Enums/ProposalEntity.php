<?php

declare(strict_types=1);

namespace Relaticle\Chat\Enums;

use App\Enums\CrmEntity;
use App\Filament\Pages\Workspace\CustomAttributes;
use App\Support\IconPath;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

enum ProposalEntity: string
{
    case Company = 'company';
    case People = 'people';
    case Opportunity = 'opportunity';
    case Task = 'task';
    case Note = 'note';
    case Email = 'emails';
    case EmailDraft = 'email_drafts';
    case EmailDraftSend = 'email_draft_sends';
    case EmailDraftDelete = 'email_draft_deletes';
    case EmailCancel = 'email_cancels';
    case EmailReschedule = 'email_reschedules';
    case EmailRetry = 'email_retries';
    case WorkspaceInvitation = 'workspace_invitations';
    case CustomAttribute = 'custom_attribute';
    case SavedView = 'saved_view';
    case SampleData = 'sample_data';
    case Sequence = 'sequence';
    case SequencePublication = 'sequence_publications';
    case SequenceEnabling = 'sequence_enablings';
    case SequenceDisabling = 'sequence_disablings';
    case SequenceCopy = 'sequence_copies';
    case SequenceArchiving = 'sequence_archivings';
    case SequenceRestoring = 'sequence_restorings';
    case SequenceDeletion = 'sequence_deletions';
    case SequenceEnrollment = 'sequence_enrollments';
    case SequenceRunUpdate = 'sequence_run_updates';
    case WebAccess = 'web_access';

    public function inlineName(): string
    {
        return __("enums/proposal-entity.noun.{$this->value}");
    }

    public function icon(): string
    {
        return match ($this) {
            self::Company => CrmEntity::Company->icon(),
            self::People => CrmEntity::People->icon(),
            self::Opportunity => CrmEntity::Opportunity->icon(),
            self::Task => CrmEntity::Task->icon(),
            self::Note => CrmEntity::Note->icon(),
            self::Email, self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry => 'lucide-mail',
            self::WorkspaceInvitation => 'lucide-user-plus',
            self::CustomAttribute => CustomAttributes::NAVIGATION_ICON,
            // A batch that mixes table and board views has no one layout to show.
            self::SavedView => 'lucide-layout-grid',
            self::SampleData => 'lucide-database',
            self::WebAccess => 'lucide-globe',
            self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => 'lucide-send-horizontal',
        };
    }

    public function iconPath(): string
    {
        return IconPath::for($this->icon());
    }

    public function isRecord(): bool
    {
        // The transcript draws what these write as a named record chip.
        return match ($this) {
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::CustomAttribute, self::SavedView => true,
            self::Email, self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::WorkspaceInvitation, self::SampleData, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => false,
        };
    }

    public function createLabel(): string
    {
        return __("enums/proposal-entity.create_label.{$this->value}");
    }

    public function deleteTitle(): string
    {
        return __("enums/proposal-entity.delete_title.{$this->value}");
    }

    public function deleteSummary(string $name): string
    {
        return __("enums/proposal-entity.delete_summary.{$this->value}", ['name' => $name]);
    }

    public function plural(int $count): string
    {
        return trans_choice("enums/proposal-entity.plural.{$this->value}", $count);
    }

    /**
     * @return array{label: string, value: string, group: string}
     */
    public function recordTypeRow(): array
    {
        return ['label' => __('Record type'), 'value' => Str::ucfirst($this->inlineName()), 'group' => Str::ucfirst($this->plural(2))];
    }

    public function titleKey(): string
    {
        return match ($this) {
            self::Company => CrmEntity::Company->titleColumn(),
            self::People => CrmEntity::People->titleColumn(),
            self::Opportunity => CrmEntity::Opportunity->titleColumn(),
            self::Task => CrmEntity::Task->titleColumn(),
            self::Note => CrmEntity::Note->titleColumn(),
            self::Email, self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry => 'subject',
            self::WorkspaceInvitation => 'email',
            self::CustomAttribute, self::SavedView, self::SampleData, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => 'name',
            self::WebAccess => 'query',
        };
    }

    public function titleLabel(): string
    {
        return __("enums/proposal-entity.title_label.{$this->titleLabelKey()}");
    }

    /** @return list<string> */
    public function titleLabels(): array
    {
        return array_values(array_unique([
            $this->titleLabel(),
            __("enums/proposal-entity.title_label.{$this->titleLabelKey()}", [], 'en'),
        ]));
    }

    private function titleLabelKey(): string
    {
        return match ($this) {
            self::Company, self::People, self::Opportunity, self::CustomAttribute, self::SavedView, self::SampleData, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => 'name',
            self::Task, self::Note => 'title',
            self::Email, self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry => 'subject',
            self::WorkspaceInvitation => 'email',
            self::WebAccess => 'search',
        };
    }

    /** @return list<string> */
    public function coreKeys(): array
    {
        return match ($this) {
            self::Company => [$this->titleKey(), 'account_owner_id'],
            self::WorkspaceInvitation => [$this->titleKey(), 'role'],
            self::People, self::Opportunity, self::Task, self::Note, self::Email, self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::CustomAttribute, self::SavedView, self::SampleData, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => [$this->titleKey()],
        };
    }

    public function isCore(string $code): bool
    {
        return in_array($code, $this->coreKeys(), true);
    }

    public function isIndivisible(): bool
    {
        return match ($this) {
            self::Email, self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => true,
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::WorkspaceInvitation, self::CustomAttribute, self::SavedView, self::SampleData => false,
        };
    }

    public function needsOwnApproval(): bool
    {
        return match ($this) {
            self::Email, self::EmailDraftSend, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::WorkspaceInvitation, self::WebAccess => true,
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::EmailDraft, self::EmailDraftDelete, self::CustomAttribute, self::SavedView, self::SampleData, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => false,
        };
    }

    public function approvesFromKeyboard(): bool
    {
        return match ($this) {
            self::Email, self::EmailDraftSend, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::WorkspaceInvitation => false,
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::EmailDraft, self::EmailDraftDelete, self::CustomAttribute, self::SavedView, self::SampleData, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => true,
        };
    }

    public function createTitle(): string
    {
        return __("enums/proposal-entity.create_title.{$this->value}");
    }

    public function batchTitle(PendingActionOperation $operation, int $count): string
    {
        return trans_choice("enums/proposal-entity.batch_title.{$operation->value}.{$this->value}", $count, ['count' => $count]);
    }

    public function batchSummary(PendingActionOperation $operation, int $count): string
    {
        return trans_choice("enums/proposal-entity.batch_summary.{$operation->value}.{$this->value}", $count, ['count' => $count]);
    }

    public function createSummary(string $title): string
    {
        return __("enums/proposal-entity.create_summary.{$this->value}", ['title' => $title]);
    }

    public function action(PendingActionOperation $operation, int $count = 1): string
    {
        return match ($this) {
            self::Email => __('Send'),
            self::EmailDraft => __('Save draft'),
            self::EmailDraftSend => __('Send'),
            self::EmailDraftDelete => __('Delete draft'),
            self::EmailCancel => __('Cancel email'),
            self::EmailReschedule => __('Reschedule'),
            self::EmailRetry => __('Send again'),
            self::WorkspaceInvitation => trans_choice('Send invitation|Send :count invitations', $count, ['count' => $count]),
            self::WebAccess => __('Allow'),
            self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => __("enums/proposal-entity.action.{$this->value}"),
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::CustomAttribute, self::SavedView, self::SampleData => $operation->action(),
        };
    }

    public function deletes(PendingActionOperation $operation): bool
    {
        return match ($this) {
            self::EmailDraftDelete, self::SequenceDeletion => true,
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::Email, self::EmailDraft, self::EmailDraftSend, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::WorkspaceInvitation, self::CustomAttribute, self::SavedView, self::SampleData, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceEnrollment, self::SequenceRunUpdate => $operation === PendingActionOperation::Delete,
        };
    }

    public function confirmLabel(PendingActionOperation $operation, int $count = 1): string
    {
        return match ($this) {
            self::Email => __('Send email'),
            self::EmailDraftDelete => trans_choice('Delete draft|Delete :count drafts', $count, ['count' => $count]),
            self::SampleData => __('Remove sample data'),
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::CustomAttribute, self::SavedView => match (true) {
                $operation === PendingActionOperation::Delete && $count > 1 => __('Delete :count :entities', ['count' => $count, 'entities' => $this->plural($count)]),
                $operation === PendingActionOperation::Delete => __('Delete :entity', ['entity' => $this->inlineName()]),
                $operation === PendingActionOperation::Update => __('Update :entity', ['entity' => $this->inlineName()]),
                default => __('Create :entity', ['entity' => $this->inlineName()]),
            },
            self::EmailDraft => __('Approve'),
            self::EmailDraftSend, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::WorkspaceInvitation, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => $this->action($operation, $count),
        };
    }

    public function declineLabel(): string
    {
        return match ($this) {
            self::Email, self::EmailDraftSend, self::WorkspaceInvitation => __("Don't send"),
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::EmailDraft, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::CustomAttribute, self::SavedView, self::SampleData, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => __('Discard'),
        };
    }

    public function followUpLabel(): string
    {
        return match ($this) {
            self::Email => __('Then email'),
            self::EmailDraftSend => __('Then send draft'),
            self::EmailCancel => __('Then cancel email'),
            self::EmailReschedule => __('Then reschedule email'),
            self::EmailRetry => __('Then send again'),
            self::WorkspaceInvitation => __('Then invite'),
            self::WebAccess => __('Then search the web'),
            self::SequenceEnrollment => __('Then enroll'),
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::EmailDraft, self::EmailDraftDelete, self::CustomAttribute, self::SavedView, self::SampleData, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceRunUpdate => __('Then'),
        };
    }

    public function done(PendingActionOperation $operation): string
    {
        return match ($this) {
            self::Email => __('Sent'),
            self::EmailDraft => __('Saved'),
            self::EmailDraftSend => __('Sent'),
            self::EmailDraftDelete => __('Deleted'),
            self::EmailCancel => __('Cancelled'),
            self::EmailReschedule => __('Rescheduled'),
            self::EmailRetry => __('Queued again'),
            self::WorkspaceInvitation => __('Invited'),
            self::WebAccess => __('Web search allowed'),
            self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => __("enums/proposal-entity.done.{$this->value}"),
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::CustomAttribute, self::SavedView, self::SampleData => $operation->done(),
        };
    }

    public function verb(PendingActionOperation $operation): string
    {
        return match ($this) {
            self::Email => 'send',
            self::EmailDraft => 'save',
            self::EmailDraftSend => 'send',
            self::EmailDraftDelete => 'delete',
            self::EmailCancel => 'cancel',
            self::EmailReschedule => 'reschedule',
            self::EmailRetry => 'retry',
            self::WorkspaceInvitation => 'invite',
            self::WebAccess => 'search',
            self::Sequence => 'save',
            self::SequencePublication => 'publish',
            self::SequenceEnabling => 'allow new enrollments in',
            self::SequenceDisabling => 'stop new enrollments in',
            self::SequenceCopy => 'duplicate',
            self::SequenceArchiving => 'archive',
            self::SequenceRestoring => 'restore',
            self::SequenceDeletion => 'delete',
            self::SequenceEnrollment => 'start',
            self::SequenceRunUpdate => 'update',
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::CustomAttribute, self::SavedView, self::SampleData => $operation->verb(),
        };
    }

    public function notDone(PendingActionOperation $operation): string
    {
        return match ($this) {
            self::Email => 'NOT sent',
            self::EmailDraft => 'NOT saved',
            self::EmailDraftSend => 'NOT sent',
            self::EmailDraftDelete => 'NOT deleted',
            self::EmailCancel => 'NOT cancelled, so it still goes out',
            self::EmailReschedule => 'NOT rescheduled',
            self::EmailRetry => 'NOT queued again',
            self::WorkspaceInvitation => 'NOT invited',
            self::WebAccess => 'NOT allowed, so answer without the web',
            self::Sequence => 'NOT saved',
            self::SequencePublication => 'NOT published, so new enrollments still use the earlier version',
            self::SequenceEnabling => 'NOT changed, so the sequence still takes no new enrollments',
            self::SequenceDisabling => 'NOT changed, so the sequence still takes new enrollments',
            self::SequenceCopy => 'NOT duplicated',
            self::SequenceArchiving => 'NOT archived, so the sequence and the people in it are unchanged',
            self::SequenceRestoring => 'NOT restored, so the sequence stays archived',
            self::SequenceDeletion => 'NOT deleted',
            self::SequenceEnrollment => 'NOT started',
            self::SequenceRunUpdate => 'NOT recorded, so the run is unchanged',
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::CustomAttribute, self::SavedView, self::SampleData => $operation->notDone(),
        };
    }

    public function noun(): string
    {
        return match ($this) {
            self::Email => 'email',
            self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete => 'email draft',
            self::EmailCancel, self::EmailReschedule => 'queued email',
            self::EmailRetry => 'failed email',
            self::WorkspaceInvitation => 'teammate',
            self::WebAccess => 'the web for',
            self::SavedView => 'saved view',
            self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion => 'sequence',
            self::SequenceEnrollment, self::SequenceRunUpdate => 'sequence run',
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::CustomAttribute, self::SampleData => $this->value,
        };
    }

    public function decisionWord(PendingActionStatus $status): string
    {
        return match ($this) {
            self::WebAccess => match ($status) {
                PendingActionStatus::Pending => 'PENDING',
                PendingActionStatus::Approved => 'ALLOWED (web search for the resumed turn only, not a write)',
                PendingActionStatus::Rejected => 'DENIED (no web for that request, not a write)',
                PendingActionStatus::Expired, PendingActionStatus::Superseded => 'EXPIRED (no answer, no web for that request, not a write)',
            },
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::Email, self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::WorkspaceInvitation, self::CustomAttribute, self::SavedView, self::SampleData, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => $status->promptWord(),
        };
    }

    public function receiptVerb(PendingActionOperation $operation): string
    {
        return match ($this) {
            self::Email => __('Queued email to'),
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::WorkspaceInvitation, self::CustomAttribute, self::SavedView, self::SampleData, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => $this->done($operation),
        };
    }

    public function receiptNoun(): string
    {
        return match ($this) {
            self::Email => __('email to'),
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::WorkspaceInvitation, self::CustomAttribute, self::SavedView, self::SampleData, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => $this->inlineName(),
        };
    }

    /** @return ?list<string> */
    public function receiptTarget(): ?array
    {
        return match ($this) {
            self::Email => array_values(array_unique([__('To'), 'To'])),
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::EmailDraft, self::EmailDraftSend, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::WorkspaceInvitation, self::CustomAttribute, self::SavedView, self::SampleData, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => null,
        };
    }

    public function declinedOutcome(): ProposalOutcome
    {
        return match ($this) {
            self::Email, self::EmailDraftSend, self::WorkspaceInvitation => ProposalOutcome::NotSent,
            self::Company, self::People, self::Opportunity, self::Task, self::Note, self::EmailDraft, self::EmailDraftDelete, self::EmailCancel, self::EmailReschedule, self::EmailRetry, self::CustomAttribute, self::SavedView, self::SampleData, self::WebAccess, self::Sequence, self::SequencePublication, self::SequenceEnabling, self::SequenceDisabling, self::SequenceCopy, self::SequenceArchiving, self::SequenceRestoring, self::SequenceDeletion, self::SequenceEnrollment, self::SequenceRunUpdate => ProposalOutcome::LeftOut,
        };
    }

    private function receiptBatch(PendingActionOperation $operation, int $count): ?string
    {
        if ($this === self::WorkspaceInvitation) {
            return $count === 1
                ? __('Sent :count invitation', ['count' => ':count'])
                : __('Sent :count invitations', ['count' => ':count']);
        }

        $key = "enums/proposal-entity.receipt_batch.{$operation->value}.{$this->value}";

        return Lang::has($key) ? trans_choice($key, $count, ['count' => ':count']) : null;
    }

    private function receiptMoved(int $count): string
    {
        return __('Moved :count :entities to :value', [
            'count' => ':count',
            'entities' => $this->plural($count),
            'value' => ':value',
        ]);
    }

    /**
     * @return array<string, array{
     *     verbs: array<string, string>,
     *     batch: array<string, array{one: string, other: string}>,
     *     moved: array{one: string, other: string},
     *     target: ?list<string>,
     *     noun: string,
     *     plural: array{one: string, other: string},
     *     title: string,
     *     titleKey: string,
     *     titleLabels: list<string>,
     *     declined: string
     * }>
     */
    public static function receipts(): array
    {
        $receipts = [];

        foreach (self::cases() as $entity) {
            $receipts[$entity->value] = [
                'verbs' => collect(PendingActionOperation::cases())
                    ->mapWithKeys(fn (PendingActionOperation $operation): array => [$operation->value => $entity->receiptVerb($operation)])
                    ->all(),
                'batch' => collect(PendingActionOperation::cases())
                    ->mapWithKeys(fn (PendingActionOperation $operation): array => [$operation->value => [
                        'one' => $entity->receiptBatch($operation, 1),
                        'other' => $entity->receiptBatch($operation, 2),
                    ]])
                    ->filter(fn (array $forms): bool => $forms['one'] !== null)
                    ->all(),
                'moved' => [
                    'one' => $entity->receiptMoved(1),
                    'other' => $entity->receiptMoved(2),
                ],
                'target' => $entity->receiptTarget(),
                'noun' => $entity->receiptNoun(),
                'plural' => ['one' => $entity->plural(1), 'other' => $entity->plural(2)],
                'title' => $entity->titleLabel(),
                'titleKey' => $entity->titleKey(),
                'titleLabels' => $entity->titleLabels(),
                'declined' => $entity->declinedOutcome()->value,
            ];
        }

        return $receipts;
    }
}
