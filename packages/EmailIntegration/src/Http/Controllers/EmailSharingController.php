<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Actions\UpdateEmailSharingAction;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\ViewModels\EmailSharingViewModel;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\OpenedEmailQuery;
use Relaticle\EmailIntegration\Services\EmailSharingService;

final readonly class EmailSharingController
{
    public function __construct(
        private OpenedEmailQuery $emails,
        private EmailSharingService $sharing,
    ) {}

    public function edit(#[RouteParameter('records')] ?RecordPage $records, #[RouteParameter('record')] ?string $record, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        return response()->json(new EmailSharingViewModel($user, $this->email($user, $workspace, $records, $record, $email), $this->sharing));
    }

    public function update(Request $request, #[RouteParameter('records')] ?RecordPage $records, #[RouteParameter('record')] ?string $record, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateEmailSharingAction $share): JsonResponse
    {
        $found = $this->email($user, $workspace, $records, $record, $email);

        /** @var array{tier: string, shares?: list<array{tier: string, shared_with: list<string>}>} $values */
        $values = $request->validate([
            'tier' => ['required', Rule::enum(EmailPrivacyTier::class)],
            'shares' => ['array', 'max:'.count(EmailPrivacyTier::cases())],
            'shares.*.tier' => ['required', 'distinct', Rule::enum(EmailPrivacyTier::class)],
            'shares.*.shared_with' => ['required', 'list'],
            'shares.*.shared_with.*' => ['distinct', Rule::in(array_keys($this->sharing->teammates($user)))],
        ], attributes: [
            'shares.*.tier' => Str::lcfirst(__('filament/pages/record-emails.fields.tier.label')),
            'shares.*.shared_with' => Str::lcfirst(__('filament/pages/record-emails.fields.shared_with.label')),
            'shares.*.shared_with.*' => Str::lcfirst(__('filament/pages/record-emails.fields.shared_with.label')),
        ]);

        $share->execute($found, $user, EmailPrivacyTier::from($values['tier']), $values['shares'] ?? []);

        return response()->json(['status' => 'success', 'title' => __('filament/pages/record-emails.notifications.sharing_saved.title')]);
    }

    private function email(User $user, Workspace $workspace, ?RecordPage $records, ?string $record, string $id): Email
    {
        $email = $this->emails->find($user, $workspace, $records?->entity(), $record, $id);
        Gate::authorize('share', $email);

        return $email;
    }
}
