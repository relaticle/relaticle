<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentSource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Models\Enrollment;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class LogSentEmail
{
    public function __construct(private ActAsSystem $system, private ResolveStep $resolve) {}

    // Closes the open email reminder the email was sent for, as the person who sent it. False leaves the step to them.
    public function execute(Workspace $workspace, Enrollment $row, Email $email): bool
    {
        $step = $row->remaining($row->definition())[0];
        $sender = User::query()->memberOf($workspace)->find($email->user_id);
        $sentAt = $email->sent_at?->toImmutable();
        if ($sentAt === null || ! $sender instanceof User || $row->run->state !== 'open' || $step->kind !== 'email'
            || $row->reminders()->whereNull('closed_at')->where('step_id', $step->id)->where('created_at', '<=', $sentAt)->doesntExist()) {
            return false;
        }

        $outcome = new StepOutcome('sent', $sentAt->min(now()), emailId: $email->id);
        try {
            $this->system->execute($workspace, function () use ($workspace, $row, $email, $step, $sender, $outcome): void {
                $sender->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
                Auth::guard('web')->setUser($sender);
                CurrentSource::during(CreationSource::MAILBOX, fn () => $this->resolve->execute($sender, $row, $step->id, $outcome, "sent:$email->id"));
            });
        } catch (AuthorizationException|ValidationException|HttpException) {
            return false;
        }
        $row->unsetRelation('run');

        return true;
    }
}
