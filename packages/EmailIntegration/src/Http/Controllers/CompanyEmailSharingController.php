<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use App\Services\Companies\CompaniesTable;
use App\Support\IconPath;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Actions\UpdateEmailSharingAction;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;
use Relaticle\EmailIntegration\Services\EmailSharingService;

final readonly class CompanyEmailSharingController
{
    public function __construct(
        private CompaniesTable $table,
        private RecordEmailsQuery $emails,
        private EmailSharingService $sharing,
    ) {}

    public function edit(#[RouteParameter('company')] string $company, #[RouteParameter('email')] string $email, #[CurrentUser] User $user): JsonResponse
    {
        $found = $this->email($user, $company, $email);
        $teammates = $this->sharing->teammates($user);

        return response()->json([
            'tier' => $found->privacy_tier,
            'shares' => $this->sharing->rows($found),
            'tiers' => array_map(static fn (EmailPrivacyTier $tier): array => [
                'value' => $tier,
                'label' => $tier->getLabel(),
                'description' => $tier->getDescription(),
                'icon' => IconPath::for($tier->getIcon()),
            ], EmailPrivacyTier::cases()),
            'teammates' => array_map(static fn (string $id, string $name): array => ['id' => $id, 'label' => $name], array_keys($teammates), $teammates),
        ]);
    }

    public function update(Request $request, #[RouteParameter('company')] string $company, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, UpdateEmailSharingAction $share): JsonResponse
    {
        $found = $this->email($user, $company, $email);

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
        ]);

        $share->execute($found, $user, EmailPrivacyTier::from($values['tier']), $values['shares'] ?? []);

        return response()->json(['status' => 'success', 'title' => __('filament/pages/record-emails.notifications.sharing_saved.title')]);
    }

    private function email(User $user, string $company, string $id): Email
    {
        Gate::authorize('viewAny', Email::class);
        $email = $this->emails->find($user, $this->table->company($company), $id);
        abort_unless($email instanceof Email, 404);
        Gate::authorize('share', $email);

        return $email;
    }
}
