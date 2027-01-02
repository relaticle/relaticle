<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Services\HtmlSanitizerService;
use Relaticle\Sequences\Data\Conversation;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\VariableContext;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Jobs\WriteStepTexts;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\ConversationQuery;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\PlanTermsQuery;
use Relaticle\Sequences\Queries\VariableValuesQuery;

final readonly class PrepareStep
{
    private const string SMALL_PRINT = 'style="font-size:12px;color:#6b7280"';

    public function __construct(private VariableValuesQuery $values, private EnrollmentPreviewQuery $previews, private PlanTermsQuery $terms, private ConversationQuery $conversation, private HtmlSanitizerService $sanitizer) {}

    public function execute(User $user, Enrollment $enrollment, string $stepId): PreparedStep
    {
        $workspace = $user->currentWorkspace;
        throw_unless($workspace && $workspace->id === $enrollment->workspace_id && $user->can('viewAny', Sequence::class), AuthorizationException::class);

        return DB::transaction(function () use ($user, $enrollment, $stepId): PreparedStep {
            $row = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $enrollment->workspace_id)
                ->lockForUpdate()->findOrFail($enrollment->id);
            abort_unless($row->run->step_id === $stepId && $row->ended_at === null, 409);
            $definition = $row->definition();
            $written = $row->input()->steps($definition);
            $steps = Conversation::steps($definition, $written);
            $step = Arr::first($steps, static fn (Step $step): bool => $step->id === $stepId);
            if (! $step instanceof Step || ($step->subject === '' && $step->body === '' && $step->attachments === [])) {
                return new PreparedStep($stepId);
            }
            throw_unless($this->previews->matchesAudience($user, $row), AuthorizationException::class);

            $owner = User::query()->memberOf($user->currentWorkspace)->find($row->owner_id);
            $context = VariableContext::forRun($row, $owner, $definition->timezone, $steps);
            $values = $this->values->values($user, $context, $steps, $stepId)[$stepId] ?? [];
            $edit = $row->prepared[$stepId]['edit'] ?? null;
            $fresh = PreparedStep::render($step, $values);
            $fresh = $edit === null ? $fresh : $fresh->edited($edit);
            $prepared = $this->compared($row, $fresh, $values);
            if (! $prepared->held()) {
                throw_if($step->unwritten($row->ai_texts ?? []) !== [], DeliveryWaiting::class, DeliveryWaiting::AI_TEXT, now()->addMinutes(WriteStepTexts::LOST_AFTER_MINUTES));
                $prepared = $step->kind === 'email' && $step->isUnattended()
                    ? $this->sendable($user->currentWorkspace, $row, $owner, $prepared, $fresh, Conversation::continues($definition, $written, $stepId) ? $steps : [])
                    : $this->frozen($prepared);
            }
            if ($prepared->toArray() !== ($row->prepared[$stepId] ?? null)) {
                $row->update(['prepared' => [...($row->prepared ?? []), $stepId => $prepared->toArray()]]);
            }

            return $prepared;
        });
    }

    // Everything a sent email carries is decided here once: the conversation it goes to, its subject, the signature and the footer.
    /** @param  list<Step>  $continued  the steps of the run when the email continues their conversation, else none */
    private function sendable(Workspace $workspace, Enrollment $row, ?User $owner, PreparedStep $prepared, PreparedStep $fresh, array $continued): PreparedStep
    {
        $mailbox = $owner instanceof User ? $this->terms->mailbox($row->workspace_id, $owner->id, $row->connected_account_id) : null;
        if (! $owner instanceof User || ! $mailbox instanceof ConnectedAccount || $row->address === null) {
            return $prepared;
        }
        if ($prepared->ending !== '' && $this->conversation->stillAnswers($owner, $mailbox, $prepared)) {
            return $prepared;
        }
        $definition = $row->definition();
        $text = $fresh->reviewed($prepared->accepted, $prepared->reviewedBy, $prepared->reviewedAt);
        $text = $continued === [] ? $text : $this->conversation->continued($owner, $row, $continued, $mailbox, $text);
        $footer = $this->footer($owner, $workspace, $row->address, $definition->unsubscribe);

        return $this->frozen($text->withEnding($definition->signature ? $this->signature($mailbox).$footer : $footer));
    }

    private function frozen(PreparedStep $prepared): PreparedStep
    {
        return $prepared->revision === null ? $prepared->frozen(now()->toIso8601String()) : $prepared;
    }

    private function signature(ConnectedAccount $mailbox): string
    {
        return $this->sanitizer->sanitizeRichText((string) EmailSignature::query()->defaultFor($mailbox->id)->value('content_html'));
    }

    private function footer(User $owner, Workspace $workspace, string $address, string $wording): string
    {
        $text = e(__("sequences::mail.unsubscribe.$wording", locale: $owner->preferredLocale()));
        $postal = trim((string) $workspace->sequence_settings->postalAddress);

        return '<p data-sequence-unsubscribe><a href="'.e(UnsubscribeLink::for($workspace, $address)).'" '.self::SMALL_PRINT.'>'.$text.'</a></p>'
            .($postal === '' ? '' : '<p data-sequence-address '.self::SMALL_PRINT.'>'.nl2br(e($postal)).'</p>');
    }

    /**
     * @param  array<string, array{value: mixed, text: ?string, state: string, field: ?string, number: ?int, protected: bool, fallback: bool}>  $values
     * @return PreparedStep the text with what holds it, the text as it was frozen, or the fresh one without a revision
     */
    private function compared(Enrollment $row, PreparedStep $fresh, array $values): PreparedStep
    {
        $stored = $row->prepared ?? [];
        $current = $stored[$fresh->stepId] ?? [];
        $frozen = isset($current['revision']) ? PreparedStep::fromArray($fresh->stepId, $current)->withHold([], []) : null;
        $accepted = $current['accepted'] ?? [];
        $earlier = collect($stored)->except($fresh->stepId)->sortBy('reviewed_at')->pluck('accepted')->filter()->all();
        $approved = [...($row->baselines ?? []), ...array_merge(...array_values($earlier)), ...($frozen->values ?? []), ...$accepted];
        $changes = [];
        foreach (array_intersect_key($approved, $values) as $path => $was) {
            $now = $fresh->values[$path] ?? ['value' => null, 'text' => null];
            if (! $this->same($was['value'], $now['value'])) {
                $changes[$path] = ['field' => $values[$path]['field'], 'approved' => $was['text'], 'current' => $now['text'], 'value' => $now['value']];
            }
        }
        $review = [$accepted, $current['reviewed_by'] ?? null, $current['reviewed_at'] ?? null];

        if ($changes !== [] || $fresh->reasons !== []) {
            return ($frozen ?? new PreparedStep($fresh->stepId))->withHold($changes, $fresh->reasons)->reviewed(...$review);
        }
        if ($frozen instanceof PreparedStep && $this->same(Arr::pluck($frozen->values, 'value'), Arr::pluck($fresh->values, 'value'))) {
            return $frozen->reviewed(...$review);
        }

        return $fresh->reviewed(...$review);
    }

    private function same(mixed $approved, mixed $current): bool
    {
        $plain = static function (mixed $value) use (&$plain): mixed {
            return match (true) {
                is_array($value) => array_map($plain, $value),
                is_numeric($value) => (float) $value,
                default => $value,
            };
        };

        return json_encode($plain($approved)) === json_encode($plain($current));
    }
}
