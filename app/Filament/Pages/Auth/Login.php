<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Actions\Auth\AuthenticatePassword;
use App\Actions\Auth\RecordSignup;
use App\Actions\Fortify\CreateNewUser;
use App\Concerns\DetectsWorkspaceInvitation;
use App\Enums\AuthMethod;
use App\Enums\SocialiteProvider;
use App\Features\SignupChallenge;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Rules\RegistrableEmail;
use App\Rules\TurnstileChallenge;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\SignupCeiling;
use App\Support\EmailAddress;
use App\Support\Http\TorExitNodes;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Events\Registered;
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
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;
use Livewire\Attributes\Locked;
use SensitiveParameter;
use Spatie\Honeypot\Http\Livewire\Concerns\HoneypotData;
use Spatie\Honeypot\Http\Livewire\Concerns\UsesSpamProtection;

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

        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();

        try {
            $next = resolve(AuthenticatePassword::class)->execute(
                (string) $data['email'],
                (string) $data['password'],
            );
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

        if ($this->signupIsThrottled()) {
            return null;
        }

        $this->assertNotSigningUpOverTor();
        $this->assertSignupCeilingNotReached();

        if (User::query()->where('email', $submittedEmail)->exists()) {
            $this->switchToSignInForExistingAccount();
        }

        try {
            $data = $this->form->getState();
        } catch (ValidationException $exception) {
            $this->resetTurnstileChallenge();
            $this->trackRefusedFields($exception);

            throw $exception;
        }

        $email = EmailAddress::canonicalize((string) $data['email']);
        $user = $this->createAccount($email, (string) $data['password']);
        $this->recordSignup($user);

        $invitation = $this->getWorkspaceInvitationFromSession();

        if ($invitation instanceof WorkspaceInvitation && ! $invitation->isExpired() && $invitation->email === $email && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        session()->put('fathom.track_signup', true);

        event(new Registered($user));

        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        Filament::auth()->login($user);

        session()->regenerate();

        return resolve(LoginResponse::class);
    }

    private function signupIsThrottled(): bool
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->trackSignupRefusal('throttled');

            Notification::make()
                ->title(__('auth.login.signup_throttled_title'))
                ->body(__('auth.login.signup_throttled_body', ['seconds' => $exception->secondsUntilAvailable]))
                ->danger()
                ->send();

            return true;
        }

        return false;
    }

    private function assertNotSigningUpOverTor(): void
    {
        if (! Feature::active(SignupChallenge::class)) {
            return;
        }

        if (! resolve(TorExitNodes::class)->contains((string) request()->ip())) {
            return;
        }

        $this->forgetDiscovery();
        $this->trackSignupRefusal('tor');

        throw ValidationException::withMessages([
            'data.email' => __('auth.login.signup_over_tor'),
        ]);
    }

    private function assertSignupCeilingNotReached(): void
    {
        if (! Feature::active(SignupChallenge::class)) {
            return;
        }

        if (! resolve(SignupCeiling::class)->isReached((string) request()->ip())) {
            return;
        }

        $this->forgetDiscovery();
        $this->trackSignupRefusal('ceiling');

        $providers = $this->getAvailableProviderLabels();

        throw ValidationException::withMessages([
            'data.email' => $providers === null
                ? __('auth.login.signup_paused')
                : __('auth.login.signup_paused_with_providers', ['providers' => $providers]),
        ]);
    }

    private function recordSignup(User $user): void
    {
        if (Feature::active(SignupChallenge::class)) {
            resolve(SignupCeiling::class)->recordSignup((string) request()->ip());
        }

        resolve(RecordSignup::class)->execute($user, AuthMethod::PASSWORD, request()->ip(), request()->userAgent(), TurnstileChallenge::isEnabled());
    }

    private function createAccount(string $email, #[SensitiveParameter] string $hashedPassword): User
    {
        try {
            return resolve(CreateNewUser::class)->execute($email, $hashedPassword);
        } catch (UniqueConstraintViolationException) {
            $this->switchToSignInForExistingAccount();
        }
    }

    private function switchToSignInForExistingAccount(): never
    {
        $this->trackSignupRefusal('existing_account');
        $this->resetTurnstileChallenge();
        $this->forgetDiscovery();
        $this->discover();

        throw ValidationException::withMessages([
            'data.email' => __('auth.login.account_exists'),
        ]);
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

        $this->assertDiscoveryIsNotRateLimited($email);

        $this->discoveredEmail = $email;
        AuthenticationSession::rememberSignInEmail($email);

        /**
         * The Timebox pads every branch to the same duration so the response
         * body stays the only existence oracle, not the response time.
         */
        resolve(Timebox::class)->call(function () use ($email): void {
            $user = User::query()->where('email', $email)->first();

            if ($user?->hasPasskey()) {
                $this->authMethod = 'passkey';
                $this->passkeyUserHasPassword = $user->hasPassword();
                $this->dispatch('passkey-login');

                return;
            }

            if ($user === null) {
                $this->authMethod = 'signup';

                return;
            }

            if ($user->hasPassword()) {
                $this->authMethod = 'password';

                return;
            }

            $this->socialProvider = $user->availableSocialAccount()?->provider_name;
            $this->authMethod = $this->socialProvider === null ? 'password' : 'social';
        }, (int) config('auth.timebox_duration', 200_000));

        if ($this->authMethod === 'signup') {
            $this->assertNotSigningUpOverTor();
            $this->assertSignupCeilingNotReached();
            $this->dispatch('analytics-event', name: 'signup_started', id: (string) Str::uuid());
        }
    }

    private function assertDiscoveryIsNotRateLimited(string $email): void
    {
        $ip = request()->ip();

        $minuteKey = 'login-discover-ip:'.$ip;

        if (RateLimiter::tooManyAttempts($minuteKey, 20)) {
            throw ValidationException::withMessages([
                'data.email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($minuteKey)]),
            ]);
        }

        /**
         * The daily cap makes list enumeration expensive; a global per-email
         * limiter is omitted on purpose, it would let anyone lock a victim out.
         */
        $dayKey = 'login-discover-ip-day:'.$ip;

        if (RateLimiter::tooManyAttempts($dayKey, 300)) {
            throw ValidationException::withMessages([
                'data.email' => __('auth.throttle_long'),
            ]);
        }

        $emailKey = 'login-discover:'.$email.'|'.$ip;

        if (RateLimiter::tooManyAttempts($emailKey, 5)) {
            throw ValidationException::withMessages([
                'data.email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($emailKey)]),
            ]);
        }

        RateLimiter::hit($minuteKey, 60);
        RateLimiter::hit($dayKey, 86400);
        RateLimiter::hit($emailKey, 60);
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
            ->dehydrateStateUsing(fn (#[SensitiveParameter] string $state): string => $this->authMethod === 'signup' ? Hash::make($state) : $state)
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
        $providers = $this->getAvailableProviderLabels();

        if ($providers === null) {
            return __('auth.turnstile.blocked');
        }

        return __('auth.turnstile.blocked_with_providers', ['providers' => $providers]);
    }

    private function getAvailableProviderLabels(): ?string
    {
        $providers = array_map(fn (SocialiteProvider $provider): string => $provider->label(), SocialiteProvider::available());

        return $providers === [] ? null : Arr::join($providers, ', ', ' '.__('auth.turnstile.or').' ');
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
