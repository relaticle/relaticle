# Sign-in accounts: design

## Why

A member could not sign in for an hour. She had signed up with one Google account,
changed her Relaticle email to the address of a second Google account, and then picked the second
one. We refused it with "Sign in with Google. You can connect Google afterwards under Security."
She was already signing in with Google, and Security has no such button. While trying, she also
ended up with a second, empty user.

The rule that refused her is correct. Everything around it is missing.

## What the sources say

| Source | Rule | Today |
|---|---|---|
| Google, OpenID Connect | Identify a person by `sub`, never by email | Done |
| OWASP Authentication Cheat Sheet | Never link accounts only because the email matches | Done |
| NIST SP 800-63C-4, 3.8.1 | Linking requires an authenticated session. One account may hold several identities | Session yes, several no |
| NIST SP 800-63C-4, 3.8 | Tell the person when an identity is added or removed | Missing |
| Google, Sign in with Google best practices | A "Connected Accounts" section with connect and disconnect | Missing |
| Google, `prompt` parameter | `select_account` shows the account list | Not sent on sign-in |

Clerk, WorkOS and Supabase link on a verified email match. We keep the stricter rule.

## Goals

1. Every refusal names a next step that works.
2. A person sees, adds and removes the Google and Microsoft accounts that open their user.
3. Nobody is locked out by changing their email, and nobody silently gets a second user.
4. No new way to take over a user.

## Non-goals

- Linking on an email match without a sign-in to the existing user.
- Merging two users.
- Signing in with an emailed code.
- Changing production data for any existing user.

## Approaches

- **A. Better text only.** Cheapest. People who lost the old Google account stay stuck, and there is still no way to
  replace it.
- **B. Link automatically when Google is authoritative for the address.** Fewest clicks, and Google's own guide allows
  it. It adds a sign-in method with no action by the user's owner and goes against OWASP.
- **C. Refuse, remember, then offer.** The refusal stays. Once the person signs in to the existing user, we offer to
  connect the account they tried first. Security lists every connected account.

Chosen: C. `AuthenticationSession::suggestLink()` already keeps the refused identity through sign-in, and nothing reads
it for this purpose today.

## Behaviour

### 1. Signing in with a provider account

| The provider account | The email | Result |
|---|---|---|
| is connected to a user | any | Sign in to that user, then MFA if enrolled. Store the provider's current email |
| is not connected | belongs to nobody | Sign up |
| is not connected | held by an unclaimed user, provider authoritative | Replace that user, as today |
| is not connected | held by a user | Refuse, remember the identity for 10 minutes, show the next step |

The refusal text depends on how the holder can sign in: passkey, password, another account of the same provider, the
other provider, or password reset. For another account of the same provider it reads: "This email belongs to a user who
signs in with a different Google account (re•••@gmail.com). Choose that account, or reset your password." The masked
address appears only when it is stored and the provider is authoritative for the refused address. Otherwise the
sentence leaves it out.

After a refusal the next redirect to the provider sends `prompt=select_account`, so the account list appears.

### 2. Offering the refused account

When a sign-in completes, and the remembered identity's email is that user's email, and the identity is not connected
to anyone, and the provider was authoritative for the address, the person sees one page before their destination:
"Connect ceo@example.com?" with Connect and Not now. Both continue to the destination, and both forget the identity.

A provider that is not authoritative for the address gets no offer. Someone could hold a personal Google account on
an address they no longer own, and a one-click offer would hand them the user.

### 3. Already signed in

`/auth/redirect/{provider}` and `/auth/callback/{provider}` keep the current session. They return to the app with a
notice: "You are signed in as x@example.com. Sign out first to use another Google account."

### 4. Security: "Sign-in accounts"

The product already says "connected account" for a mailbox, so the section takes another name.

- Lists each connected Google and Microsoft account with its email and the date it was added. A row with no stored
  email says that the address appears after the next sign-in with it.
- Connect Google and Connect Microsoft ask for identity confirmation, then open the provider's account list.
- A user may connect several accounts of one provider.
- Disconnect asks for identity confirmation. The last way to sign in cannot be removed.
- Connecting an account this user already has succeeds and changes nothing. Connecting one that belongs to another
  user is refused, and says so.
- Adding or removing an account sends an email to the user's address.

### 5. Changing the email

The confirmation dialog tells a user with connected accounts that they keep signing in with those accounts, and that
the new address does not become a sign-in account by itself.

### 6. A second user by accident

The first-run workspace page shows "Signed in as x@example.com. Not the right account? Sign out."

### 7. Lost the provider account

After an address is recognised as provider-only, the login page adds a "Reset your password" link. The reset mail
already reaches such users and sets their first password.

## Constraints

- The key stays `(provider_name, provider_id)`, unique.
- One new nullable column, `user_social_accounts.email`. Existing rows stay empty until the next sign-in. We cannot
  backfill it, because the user's email may have changed since.
- Copy ships in English, German, Spanish, French and Italian.
- Every write goes through an action, and identity grants use `AuthenticationSession` operations.

## Threats checked

| Attack | Defence |
|---|---|
| Register a provider account on the victim's address, then sign in | Refused. No link without signing in to the user |
| Leave a remembered identity in a shared browser for the victim to accept | Offer only for authoritative providers, 10 minutes, explicit click, address shown |
| Use a stolen session to add a sign-in account | Fresh identity confirmation, plus an email to the owner |
| Probe which addresses exist | Same exposure as today. The masked address needs an authoritative identity on that address |
| Remove the owner's last sign-in method | Counted under a row lock |
| Swap the grant during the provider round trip | Existing grant binding stays |
| Connect an account to an address nobody proved they own | Connecting needs a verified email |
