<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Actions\Auth\CreateAccount;
use App\Concerns\DetectsWorkspaceInvitation;
use App\Domain\Auth\Actions\CheckSignupOpen;
use App\Domain\Auth\Actions\DiscoverSignInMethod;
use App\Domain\Auth\Actions\SignInWithPassword;
use App\Domain\Auth\Actions\StartSignup;
use App\Domain\Auth\Enums\SignInStep;
use App\Domain\Auth\Enums\SignupRefusal;
use App\Domain\Auth\Exceptions\SignupRefused;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use App\Enums\SocialiteProvider;
use App\Rules\RegistrableEmail;
use App\Rules\TurnstileChallenge;
use App\Support\Auth\AuthenticationSession;
use App\Support\EmailAddress;
use App\Web\Auth\Controllers\SignInController;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Spatie\Honeypot\Http\Livewire\Concerns\HoneypotData;
use Spatie\Honeypot\Http\Livewire\Concerns\UsesSpamProtection;

#[Middleware('react.pages:'.SignInController::class)]
final class Login extends \Filament\Auth\Pages\Login
{
    use DetectsWorkspaceInvitation;
    use UsesSpamProtection;

    #[Locked]
    public ?string $authMethod = null;

    #[Locked]
    public bool $passkeyUserHasPassword = false;

    #[Locked]
    public ?string $discoveredEmail = null;

    #[Locked]
    public ?string $socialProvider = null;

    #[Locked]
    public ?string $signInError = null;

    public HoneypotData $extraFields;

    public function mount(): void
    {
        $this->extraFields = new HoneypotData;
        $this->signInError = AuthenticationSession::pullSignInError();

        parent::mount();
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Html::make(fn (): string => $this->getInvitationContentHtml())
                    ->visible(fn (): bool => $this->getInvitationContentHtml() !== ''),
                Html::make(fn (): string => Blade::render('<x-honeypot livewire-model="extraFields" />')),
                $this->getSignInErrorComponent(),
                RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE),
                $this->getFormContentComponent(),
                Html::make(fn (): string => $this->getDiscoveryHintHtml())
                    ->visible(fn (): bool => $this->getDiscoveryHintHtml() !== ''),
                $this->getMultiFactorChallengeFormContentComponent(),
                RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER),
            ]);
    }

    private function getSignInErrorComponent(): Callout
    {
        return Callout::make(__('auth.provider.failed_title'))
            ->description(fn (): ?string => $this->signInError)
            ->danger()
            ->extraAttributes(['role' => 'alert'])
            ->actions([
                Action::make('resetPassword')
                    ->label(__('auth.login.social_reset'))
                    ->url(filament()->getRequestPasswordResetUrl())
                    ->visible(fn (): bool => AuthenticationSession::linkSuggestion() !== []),
            ])
            ->visible(fn (): bool => $this->signInError !== null);
    }

    public function getMaxWidth(): Width
    {
        return Width::Medium;
    }

    public function hasLogo(): bool
    {
        return false;
    }

    public function getHeading(): string
    {
        return __('auth.login.welcome');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function authenticate(): ?LoginResponse
    {
        if ($this->authMethod === 'passkey') {
            $this->dispatch('passkey-login');

            return null;
        }

        if ($this->authMethod === 'social') {
            return null;
        }

        if ($this->authMethod === 'signup') {
            return $this->handleSignup();
        }

        if ($this->authMethod === 'password') {
            return $this->handlePasswordAuthentication();
        }

        if ($this->authMethod === null) {
            $this->discover();

            return null;
        }

        return null;
    }

    private function handlePasswordAuthentication(): ?LoginResponse
    {
        $submittedEmail = EmailAddress::canonicalize((string) ($this->data['email'] ?? ''));

        if ($submittedEmail !== $this->discoveredEmail) {
            $this->forgetDiscovery();
            $this->discover();

            return null;
        }

        $data = $this->form->getState();

        try {
            $next = resolve(SignInWithPassword::class)->execute(
                (string) $data['email'],
                (string) $data['password'],
                (string) request()->ip(),
            );
        } catch (TooManyAttempts $exception) {
            $this->getRateLimitedNotification(new TooManyRequestsException(self::class, 'authenticate', request()->ip(), $exception->seconds))?->send();

            return null;
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'data.email' => $exception->errors()['email'] ?? [__('auth.failed')],
            ]);
        }

        // A pending MFA challenge leaves the pre-login destination in url.intended for CompleteAuthentication.
        if (! Filament::auth()->check()) {
            $this->redirect($next);

            return null;
        }

        session()->put('url.intended', $next);

        return resolve(LoginResponse::class);
    }

    public function usePassword(): void
    {
        $this->authMethod = 'password';
    }

    protected function handleSignup(): ?LoginResponse
    {
        $submittedEmail = EmailAddress::canonicalize((string) ($this->data['email'] ?? ''));

        if ($submittedEmail !== $this->discoveredEmail) {
            $this->forgetDiscovery();
            $this->discover();

            return null;
        }

        $this->protectAgainstSpam();

        try {
            resolve(StartSignup::class)->execute($submittedEmail, (string) request()->ip());
        } catch (TooManyAttempts $exception) {
            $this->tellSignupIsThrottled($exception);

            return null;
        } catch (SignupRefused $refused) {
            $this->refuseSignup($refused);
        }

        try {
            $data = $this->form->getState();
        } catch (ValidationException $exception) {
            $this->resetTurnstileChallenge();
            $this->trackRefusedFields($exception);

            throw $exception;
        }

        try {
            resolve(CreateAccount::class)->execute(
                (string) $data['email'],
                (string) $data['password'],
                (string) request()->ip(),
                request()->userAgent(),
                $this->getWorkspaceInvitationFromSession(),
            );
        } catch (SignupRefused $refused) {
            $this->refuseSignup($refused);
        }

        return resolve(LoginResponse::class);
    }

    private function tellSignupIsThrottled(TooManyAttempts $exception): void
    {
        $this->trackSignupRefusal('throttled');

        Notification::make()
            ->title(__('auth.login.signup_throttled_title'))
            ->body(__('auth.login.signup_throttled_body', ['seconds' => $exception->seconds]))
            ->danger()
            ->send();
    }

    private function refuseSignup(SignupRefused $refused): never
    {
        $this->trackSignupRefusal($refused->refusal()->value);
        $this->forgetDiscovery();

        if ($refused->refusal() === SignupRefusal::ExistingAccount) {
            $this->resetTurnstileChallenge();
            $this->discover();
        }

        throw ValidationException::withMessages(['data.email' => $refused->reason()]);
    }

    private function trackRefusedFields(ValidationException $exception): void
    {
        $reasons = [
            'data.email' => 'email',
            'data.password' => 'password',
            'data.cf_turnstile_response' => 'challenge',
        ];

        foreach (array_intersect_key($reasons, $exception->errors()) as $reason) {
            $this->trackSignupRefusal($reason);
        }
    }

    private function trackSignupRefusal(string $reason): void
    {
        $this->dispatch('analytics-event', name: "signup_refused_{$reason}", id: (string) Str::uuid());
    }

    private function forgetDiscovery(): void
    {
        $this->authMethod = null;
        $this->passkeyUserHasPassword = false;
        $this->discoveredEmail = null;
    }

    private function getPasswordHelperText(): ?string
    {
        if ($this->authMethod !== 'signup') {
            return null;
        }

        return __('auth.login.password_helper');
    }

    private function getDiscoveryHintHtml(): string
    {
        if ($this->authMethod === 'passkey' && $this->passkeyUserHasPassword) {
            return Blade::render(<<<'BLADE'
                <p class="mt-3 text-center text-sm">
                    <button type="button" wire:click="usePassword" class="text-primary-600 underline-offset-2 hover:underline dark:text-primary-400">
                        {{ __('auth.login.use_password') }}
                    </button>
                </p>
            BLADE);
        }

        if ($this->authMethod === 'social') {
            return Blade::render(<<<'BLADE'
                <div role="status" class="mt-3 space-y-2 text-center text-sm text-gray-500 dark:text-gray-400">
                    <p>{{ __('auth.login.social_hint', ['provider' => $provider]) }}</p>
                    @if (filament()->hasPasswordReset())
                        <p>
                            {{ __('auth.login.social_reset_question', ['provider' => $provider]) }}
                            <x-filament::link :href="filament()->getRequestPasswordResetUrl()">{{ __('auth.login.social_reset') }}</x-filament::link>
                        </p>
                    @endif
                </div>
            BLADE, ['provider' => SocialiteProvider::from((string) $this->socialProvider)->label()]);
        }

        return '';
    }

    protected function discover(): void
    {
        $this->protectAgainstSpam();

        $email = EmailAddress::canonicalize((string) ($this->form->getState()['email'] ?? ''));

        try {
            $method = resolve(DiscoverSignInMethod::class)->execute($email, (string) request()->ip());
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['data.email' => $exception->errors()['email']]);
        }

        AuthenticationSession::rememberSignInEmail($email);

        $this->discoveredEmail = $email;
        $this->authMethod = $method->step->value;
        $this->passkeyUserHasPassword = $method->step === SignInStep::Passkey && $method->hasPassword;
        $this->socialProvider = $method->provider?->value;

        if ($method->step === SignInStep::Passkey) {
            $this->dispatch('passkey-login');
        }

        if ($method->step !== SignInStep::Signup) {
            return;
        }

        try {
            resolve(CheckSignupOpen::class)->execute((string) request()->ip());
        } catch (SignupRefused $refused) {
            $this->refuseSignup($refused);
        }

        $this->dispatch('analytics-event', name: 'signup_started', id: (string) Str::uuid());
    }

    protected function getAuthenticateFormAction(): Action
    {
        return Action::make('authenticate')
            ->size(Size::Medium)
            ->label(fn (): string => match ($this->authMethod) {
                'password' => __('filament-panels::auth/pages/login.form.actions.authenticate.label'),
                'signup' => __('auth.login.sign_up'),
                default => __('auth.login.continue'),
            })
            ->submit('authenticate');
    }

    protected function getEmailFormComponent(): TextInput
    {
        return TextInput::make('email')
            ->label(__('filament-panels::auth/pages/login.form.email.label'))
            ->hiddenLabel()
            ->placeholder(__('auth.login.email_placeholder'))
            ->email()
            ->required()
            ->maxLength(255)
            ->autocomplete('username webauthn')
            ->autofocus()
            ->dehydrateStateUsing(fn (?string $state): string => EmailAddress::canonicalize((string) $state))
            ->default(fn (): ?string => $this->getWorkspaceInvitationFromSession()->email ?? AuthenticationSession::linkSuggestion()['email'] ?? null)
            ->rules(RegistrableEmail::rules(), condition: fn (): bool => $this->authMethod === 'signup')
            ->unique(table: fn (): ?string => $this->authMethod === 'signup' ? 'users' : null)
            ->live(onBlur: true)
            ->afterStateUpdated($this->forgetDiscovery(...));
    }

    protected function getPasswordFormComponent(): TextInput
    {
        return TextInput::make('password')
            ->label(__('filament-panels::auth/pages/login.form.password.label'))
            ->hiddenLabel()
            ->placeholder(__('auth.login.password_placeholder'))
            ->hint(fn (): ?HtmlString => ($this->authMethod === 'password' && filament()->hasPasswordReset())
                ? new HtmlString(Blade::render('<x-filament::link :href="filament()->getRequestPasswordResetUrl()"> {{ __(\'filament-panels::auth/pages/login.actions.request_password_reset.label\') }}</x-filament::link>'))
                : null)
            ->helperText(fn (): ?string => $this->getPasswordHelperText())
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->autocomplete(fn (): string => $this->authMethod === 'signup' ? 'new-password' : 'current-password')
            // The document spends its one autofocus on the email field, so the
            // password field that replaces it has to take focus explicitly.
            ->extraInputAttributes(['x-init' => '$el.focus()'])
            ->required()
            ->rule(Password::default(), condition: fn (): bool => $this->authMethod === 'signup')
            ->showAllValidationMessages()
            ->visible(fn (): bool => in_array($this->authMethod, ['password', 'signup'], true));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            Hidden::make('cf_turnstile_expanded')
                ->default(false)
                ->dehydrated(false),
            $this->getTurnstileFormComponent(),
        ]);
    }

    protected function getTurnstileFormComponent(): ViewField
    {
        return ViewField::make('cf_turnstile_response')
            ->hiddenLabel()
            ->view('filament.forms.components.turnstile')
            ->viewData(fn (ViewField $component): array => [
                'expandedStatePath' => $component->getContainer()->getStatePath().'.cf_turnstile_expanded',
                'blockedMessage' => $this->getTurnstileBlockedMessage(),
            ])
            ->visibleJs('$get(\'cf_turnstile_expanded\') === true')
            ->dehydrated(false)
            ->rules(TurnstileChallenge::rules(), condition: fn (): bool => $this->authMethod === 'signup')
            ->validationMessages(['required' => __('auth.turnstile.required')])
            ->visible(fn (): bool => $this->authMethod === 'signup' && TurnstileChallenge::isEnabled());
    }

    private function getTurnstileBlockedMessage(): string
    {
        $providers = SocialiteProvider::availableLabels();

        if ($providers === null) {
            return __('auth.turnstile.blocked');
        }

        return __('auth.turnstile.blocked_with_providers', ['providers' => $providers]);
    }

    /**
     * Turnstile tokens are single use and every field validates on every
     * submit, so a token is already spent when any other field fails.
     */
    private function resetTurnstileChallenge(): void
    {
        if (! is_array($this->data)) {
            return;
        }

        if (! array_key_exists('cf_turnstile_response', $this->data)) {
            return;
        }

        $this->data['cf_turnstile_response'] = null;
        $this->data['cf_turnstile_expanded'] = true;
    }
}
