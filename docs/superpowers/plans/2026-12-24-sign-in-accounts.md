# Sign-in accounts Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every refused Google or Microsoft sign-in leads to a next step that works, and people manage their sign-in accounts themselves.

**Architecture:** The identity key stays `(provider_name, provider_id)`. The guest callback still refuses an email match. The refused identity, already kept in the session, is offered once after a completed sign-in. Security gains a Livewire section over `LinkSocialAccount` and a restored `UnlinkSocialAccount`.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Socialite, Pest 5, PostgreSQL.

**Spec:** `docs/superpowers/specs/2026-12-24-sign-in-accounts-design.md`

## Global Constraints

- Never link on an email match without a completed sign-in to that user.
- An offer needs `SocialiteProvider::isAuthoritativeForEmailOf()`, and expires after 10 minutes.
- Migrations have `up()` only. No backfill of `user_social_accounts.email`.
- Copy ships in en, de, es, fr and it, with no em-dash.
- Actions are `final readonly` with one public `execute()`.
- No test for the migration, no test that quotes marketing copy, no comments in tests.

## Review Focus

- Two tabs disconnect two different methods at once: one must fail, never both succeed.
- The remembered identity is connected to someone else between the refusal and the offer: no offer, no error page.
- A user with MFA cancels the challenge after a refusal: nothing is offered and nothing is connected.
- The intended URL, such as a workspace invitation or an MCP authorization, survives the offer page.
- A provider sends no email on a later sign-in: the stored address is kept, not erased.

---

### Task 1: Store the provider address and allow several accounts

**Files:** migration `add_email_to_user_social_accounts_table`; `app/Models/UserSocialAccount.php`; `app/Actions/Auth/LinkSocialAccount.php`; `app/Http/Controllers/Auth/{CallbackController,LinkSocialAccountCallbackController,IdentityConfirmationCallbackController}.php`; `tests/Feature/Auth/SocialiteLoginTest.php`; `tests/Feature/Auth/IdentityConfirmationTest.php`

**Interfaces:**
- Produces: `LinkSocialAccount::execute(User $user, SocialiteProvider $provider, string $providerId, ?string $email): UserSocialAccount`
- Produces: `UserSocialAccount::rememberEmail(?string $email): void`, which ignores null
- Produces: `UserSocialAccount::maskedEmail(): ?string`, `nora@gmail.com` becomes `no•••@gmail.com`, `a@x.test` becomes `•••@x.test`

- [ ] Failing tests: a sign-in stores the address; a sign-in without an address keeps the stored one; a second Google account connects; the same account again succeeds with one row; an account of another user is refused; either of two Google accounts confirms identity
- [ ] Implement, then run both test files: PASS
- [ ] Commit `feat(auth): let a user hold several accounts of one provider`

### Task 2: A refusal that names the way in

**Files:** `CallbackController.php`; `RedirectController.php`; `app/Support/Auth/AuthenticationSession.php`; `lang/*/auth.php`; `SocialiteLoginTest.php`

**Interfaces:**
- Changes: `AuthenticationSession::suggestLink(string $providerName, string $providerId, string $email, bool $authoritative): void`. `linkSuggestion()` returns `authoritative: bool` too
- Lang keys: `auth.link.account_exists_same_provider`, `auth.link.account_exists_same_provider_masked` (`:account`)

- [ ] Failing tests: same provider with a stored address shows the masked one; without one it leaves it out; a non-authoritative identity never sees the masked address; the redirect after a refusal carries `prompt=select_account`, and the first one does not
- [ ] Implement, run: PASS
- [ ] Commit `fix(auth): name the account to use when a provider sign-in is refused`

### Task 3: Keep a signed-in person informed

**Files:** `routes/web.php`; `RedirectController.php`; `CallbackController.php`; `lang/*/auth.php`; `SocialiteLoginTest.php`

- [ ] Failing tests: a signed-in user who opens the redirect or the callback stays signed in, lands on their dashboard and sees `auth.provider.already_signed_in` with their email; no row and no user is created
- [ ] Move both routes out of `guest` and answer in the controllers. Run: PASS
- [ ] Commit `fix(auth): say who is signed in when another provider account is picked`

### Task 4: Offer the refused account after sign-in

**Files:** create `app/Http/Controllers/Auth/LinkSuggestionController.php`, `app/Actions/Auth/AcceptLinkSuggestion.php`, `resources/views/auth/link-suggestion.blade.php`; modify `CompleteAuthentication.php`, `AuthenticationSession.php`, `routes/web.php`; create `tests/Feature/Auth/LinkSuggestionTest.php`

**Interfaces:**
- Consumes: Task 1 `LinkSocialAccount`, Task 2 `linkSuggestion()`
- Produces: `AuthenticationSession::linkSuggestionFor(User $user): ?array`, null unless authoritative, unexpired, same email and not connected to anyone
- Produces: routes `auth.link-suggestion.show` (GET), `.store` (POST), `.destroy` (DELETE), all under `auth`

- [ ] Failing tests: offered after password, passkey, MFA and other-Google sign-in; Connect stores the row and continues to the intended URL; Not now stores nothing; not offered when expired, not authoritative, for another user's email, or connected elsewhere meanwhile; a guest cannot post
- [ ] Implement, run: PASS
- [ ] Commit `feat(auth): offer to connect the account a sign-in was refused for`

### Task 5: Sign-in accounts under Security

**Files:** create `app/Actions/Auth/UnlinkSocialAccount.php` (restore from `ed395c63a^`), `app/Livewire/App/Profile/ManageSocialAccounts.php` and its two views; modify `Security.php`, `AuthenticationSession.php` (`unlink_provider`), `lang/*/profile.php`; create `tests/Feature/Profile/ManageSocialAccountsTest.php`

- [ ] Failing tests: lists only own accounts; connect confirms identity, then redirects to the link route; disconnect removes the row; the last method stays; a disconnected account no longer signs in; another user's account id gives 403; two concurrent removals leave one method
- [ ] Implement, run: PASS. Race two real processes. Screenshot light, dark and 390px
- [ ] Commit `feat(profile): manage connected Google and Microsoft accounts`

### Task 6: Tell the owner

**Files:** create `app/Notifications/Auth/SignInAccountChanged.php`, `resources/views/mail/notifications/sign-in-account-changed.blade.php`; modify both actions, `MailPreview.php`, `lang/*/mail.php`

- [ ] Failing tests: connect and disconnect each queue one mail naming the provider and address; a repeated connect sends none
- [ ] Implement with `#[Tries(3)]` and `#[Backoff(60, 300)]`, run: PASS
- [ ] Commit `feat(auth): email the owner when a sign-in account changes`

### Task 7: Email change, first run, and recovery text

**Files:** `UpdateProfileInformation.php`; `CreateWorkspace.php` and its view; `Login.php`; `lang/*`; tests beside each

- [ ] Failing tests: the email dialog names the accounts that keep signing in; first run shows the signed-in email and a sign-out form; the provider-only hint links to password reset; reset, sign in, then connect works end to end
- [ ] Implement, run: PASS. Screenshot each surface
- [ ] Commit `fix(auth): explain sign-in accounts where people get stuck`

### Task 8: Help pages and the whole check

- [ ] Update `manage-your-profile.md` in five languages, then `php artisan docs:stamp-translations`
- [ ] Rerun the 34-case matrix and compare it with the baseline
- [ ] Rehearse the migration as `core.md` describes
- [ ] Real Google: refuse, retry with the account list, offer, connect, disconnect. The development client accepts one
  redirect URI, which lands on `https://app.relaticle.test`, so the branch must be served at that host on the Mac. Point
  it at a scratch database, because the main checkout uses `relaticle_app`. The code passes through `fwd.host`
- [ ] Pint, `composer test:affected`, Rector, PHPStan, `composer test:lint`, `composer test:arch`, WebKit for the browser tests touched
