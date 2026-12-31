<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Data\Notice;
use App\Models\User;
use App\Web\Records\Presenters\RecordForm;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Relaticle\EmailIntegration\Enums\AccessApprovalOutcome;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Services\EmailPresenter;

/**
 * What a row of the Inbox opens: an email, a request to decide on it, or the form that asks for access to it.
 */
final readonly class InboxEmailController
{
    public function __construct(private EmailPresenter $presenter, private RecordForm $form) {}

    public function show(#[RouteParameter('about')] string $about, #[RouteParameter('id')] string $id, #[CurrentUser] User $user): JsonResponse
    {
        return response()->json(match ($about) {
            'request' => $this->review($user, $id),
            'access' => $this->ask($user, $id),
            default => $this->read($user, $id),
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function read(User $user, string $id): array
    {
        $email = $this->email($user, $id);

        return $email instanceof Email && $user->can('viewBody', $email)
            ? $this->opened($email)
            : $this->refused(__('filament/notifications/email-access-responded.unavailable'));
    }

    /**
     * @return array<string, mixed>
     */
    private function review(User $user, string $id): array
    {
        $request = EmailAccessRequest::query()
            ->with('email')
            ->whereKey($id)
            ->where('owner_id', $user->getKey())
            ->where('workspace_id', $user->current_workspace_id)
            ->open()
            ->first();

        return $request?->email instanceof Email && $user->can('viewBody', $request->email)
            ? $this->opened($request->email, ['request' => $request->id])
            : $this->refused((string) AccessApprovalOutcome::NoLongerPending->warning());
    }

    /**
     * @return array<string, mixed>
     */
    private function ask(User $user, string $id): array
    {
        $email = $this->email($user, $id);

        return match (true) {
            ! $email instanceof Email || $user->cannot('requestAccess', $email) => $this->refused(__('filament/notifications/email-access-responded.unavailable')),
            ! $email->canBeRequestedBy($user) => $this->refused(__('filament/pages/record-emails.notifications.pending_request.title')),
            default => $this->opened($email, ['form' => [...$this->presenter->accessForm($user, $email), 'request' => null]]),
        };
    }

    private function email(User $user, string $id): ?Email
    {
        return Email::query()->forWorkspace($user->current_workspace_id)->whereKey($id)->first();
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function opened(Email $email, array $more = []): array
    {
        return ['id' => $email->id, ...$more, 'strings' => [...$this->presenter->words(), 'form' => $this->form->interfaceStrings()]];
    }

    /**
     * @return array{notice: Notice}
     */
    private function refused(string $title): array
    {
        return ['notice' => new Notice('warning', $title)];
    }
}
