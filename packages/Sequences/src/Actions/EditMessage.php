<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\HtmlSanitizerService;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Data\Variable;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Queries\PlanTermsQuery;

final readonly class EditMessage
{
    public function __construct(private DecideMessage $decide, private HtmlSanitizerService $sanitizer, private PlanTermsQuery $terms, private WriteDraft $draft) {}

    // The text changes for this one run. The message gets a new revision, so its sender approves what they wrote.
    public function execute(User $sender, SequenceMessage $message, string $revision, string $subject, string $body): void
    {
        $this->decide->execute($sender, $message, function (Enrollment $row, SequenceMessage $locked, Step $step, User $actor) use ($revision, $subject, $body): null {
            if ($locked->revision !== $revision) {
                throw ValidationException::withMessages(['message' => __('sequences::delivery.edit_changed')]);
            }
            $shown = PreparedStep::fromArray($step->id, $row->prepared[$step->id]);
            $edit = $this->checked($shown, trim($subject), $body);
            $prepared = $shown->edited($edit);
            if ([$prepared->subject, $prepared->body] === [$shown->subject, $shown->body]) {
                return null;
            }

            $prepared = $prepared->frozen(now()->toIso8601String());
            $row->update(['prepared' => [...$row->prepared, $step->id => $prepared->toArray()]]);
            $mailbox = $this->terms->mailbox($row->workspace_id, $actor->id, $row->connected_account_id);
            // Without a mailbox the message keeps its old revision, so the next look at the step shows the new text again.
            if ($mailbox instanceof ConnectedAccount) {
                $locked->update(['revision' => SequenceMessage::revisionOf($prepared, $mailbox->id, (string) $row->address)]);
                $this->draft->execute($actor, $row, $locked, $prepared, $mailbox->id);
            }
            $row->run->events()->create([
                'workspace_id' => $row->workspace_id, 'step_id' => $step->id, 'event_key' => "edited:$locked->id:".Str::ulid(),
                'actor_id' => $actor->id, 'source' => CurrentSource::get()->value, 'reason' => 'message_edited', 'occurred_at' => now(),
            ]);

            return null;
        });
    }

    /** @return array{subject: ?string, body: string} */
    private function checked(PreparedStep $shown, string $subject, string $body): array
    {
        // An answer keeps the subject of its conversation, because a mailbox puts only equal subjects in one.
        $answers = $shown->replyTo !== null;
        $text = StepFiles::unkeyed($this->sanitizer->sanitizeRichText($body, storedImages: true), $shown->text());
        Validator::make(['subject' => $subject, 'body' => $body, 'text' => $text], [
            'subject' => $answers ? [] : ['required', 'max:255', 'not_regex:/\v/'],
            'body' => ['max:'.Step::BODY_MAX_LENGTH],
            'text' => ['required', 'regex:'.Definition::SHOWS_TEXT],
        ], [
            'subject.required' => __('sequences::delivery.edit_empty'), 'text.*' => __('sequences::delivery.edit_empty'),
            'subject.*' => __('sequences::delivery.edit_subject'), 'body.max' => __('sequences::delivery.edit_long'),
        ])->validate();
        // Nothing is filled in after this, so the recipient would read the braces.
        if (preg_match(Variable::BRACED, $subject.' '.html_entity_decode(strip_tags($body)), $braces) === 1) {
            throw ValidationException::withMessages(['body' => __('sequences::delivery.edit_variable', ['text' => Str::limit($braces[0], 60)])]);
        }

        return ['subject' => $answers ? null : $subject, 'body' => $text];
    }
}
