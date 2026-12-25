<?php

declare(strict_types=1);

namespace App\Livewire\App\Profile;

use App\Actions\Auth\UnlinkSocialAccount;
use App\Enums\SocialiteProvider;
use App\Filament\Actions\ConfirmIdentityAction;
use App\Livewire\BaseLivewireComponent;
use App\Models\UserSocialAccount;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

/** @property-read Collection<int, UserSocialAccount> $accounts */
final class ManageSocialAccounts extends BaseLivewireComponent
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make(__('profile.sections.sign_in_accounts.title'))
                    ->description(__('profile.sections.sign_in_accounts.description'))
                    ->schema([
                        ViewField::make('accounts')
                            ->label(__('profile.sections.sign_in_accounts.title'))
                            ->hiddenLabel()
                            ->view('components.sign-in-accounts-section'),
                    ]),
            ]);
    }

    /** @return Collection<int, UserSocialAccount> */
    #[Computed]
    public function accounts(): Collection
    {
        return $this->authUser()->socialAccounts()->available()->oldest()->get();
    }

    /** Re-render when a password or passkey changes, because the last way to sign in has no Disconnect button. */
    #[On('sign-in-methods:changed')]
    public function refresh(): void {}

    public function connectAccountAction(): ConfirmIdentityAction
    {
        return ConfirmIdentityAction::make('connectAccount')
            ->label(fn (array $arguments): string => __('profile.sections.sign_in_accounts.connect', ['provider' => $this->provider($arguments)->label()]))
            ->icon(fn (array $arguments): string => $this->provider($arguments)->icon())
            ->color('gray')
            ->modalIcon(fn (array $arguments): string => $this->provider($arguments)->icon())
            ->modalDescription(fn (array $arguments): string => __('profile.sections.sign_in_accounts.connect_description', ['provider' => $this->provider($arguments)->label()]))
            ->modalWidth(Width::Medium)
            ->alwaysConfirm()
            ->resumable()
            ->modalSubmitActionLabel(__('profile.sections.sign_in_accounts.continue'))
            ->confirmedUsing(function (array $arguments): void {
                $this->redirect(route('auth.socialite.link.redirect', ['provider' => $this->provider($arguments)->value]));
            });
    }

    public function disconnectAccountAction(): ConfirmIdentityAction
    {
        return ConfirmIdentityAction::make('disconnectAccount')
            ->label(__('profile.sections.sign_in_accounts.disconnect'))
            ->extraAttributes(fn (array $arguments): array => ['aria-label' => __('profile.sections.sign_in_accounts.disconnect_account', ['account' => $this->accountLabel($arguments)])])
            ->modalHeading(__('profile.sections.sign_in_accounts.disconnect_heading'))
            ->modalDescription(fn (array $arguments): string => __('profile.sections.sign_in_accounts.disconnect_description', ['account' => $this->accountLabel($arguments)]))
            ->modalSubmitActionLabel(__('profile.sections.sign_in_accounts.disconnect'))
            ->link()
            ->size(Size::Small)
            ->color('danger')
            ->alwaysConfirm()
            ->resumable()
            ->operation('unlink_provider', fn (array $arguments): ?string => is_string($arguments['accountId'] ?? null) ? $arguments['accountId'] : null)
            ->confirmedUsing(function (?string $operationTarget, UnlinkSocialAccount $unlinkSocialAccount): void {
                $account = $this->accounts->firstWhere('id', $operationTarget);

                if (! $account instanceof UserSocialAccount) {
                    $this->sendNotification(__('auth.confirm.required'), type: 'danger');

                    return;
                }

                try {
                    $unlinkSocialAccount->execute($this->authUser(), $account);
                } catch (ValidationException $exception) {
                    $this->sendNotification($exception->validator->errors()->first(), type: 'danger');

                    return;
                }

                unset($this->accounts);

                $this->sendNotification(__('profile.notifications.sign_in_account_disconnected'));
            });
    }

    /** @param array<string, mixed> $arguments */
    private function accountLabel(array $arguments): string
    {
        return $this->accounts->firstWhere('id', $arguments['accountId'] ?? null)?->label() ?? '';
    }

    /** @param array<string, mixed> $arguments */
    private function provider(array $arguments): SocialiteProvider
    {
        $provider = is_string($arguments['provider'] ?? null) ? SocialiteProvider::tryFrom($arguments['provider']) : null;

        abort_unless($provider?->isAvailable() ?? false, 404);

        return $provider;
    }

    public function render(): View
    {
        return view('livewire.app.profile.manage-social-accounts');
    }
}
