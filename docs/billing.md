# Billing

Relaticle Cloud bills **per workspace, never per seat**. This is a product commitment, and the
pricing page says "No per-seat pricing. Ever." and the billing architecture enforces it:
nothing in the billing pipeline reads or multiplies by member count.

Cloud Pro launches at **$24 per workspace month-to-month** or **$228 per year** ($19/month
equivalent, save 21%). Cloud Scale sells at **$59 month-to-month** or **$588 per year** ($49/month
equivalent) with more credits, more mailboxes and 3x API throughput. Pricing surfaces show yearly
first while also disclosing the annual total; monthly remains a one-click option.

The workspace metric is intentional for the demand-validation stage: it keeps invitations
frictionless and matches a plan whose primary variable allowance is shared AI credits. The first
expansion path to evaluate from real usage is a higher workspace allowance or controlled AI-credit
top-ups, not seat multiplication. A move to seats would require evidence that active member count
predicts customer value and willingness to pay better than AI usage, plus an explicit reversal of
the published commitment. The full comparison is recorded in the
[workspace billing design spec](superpowers/specs/2026-06-12-workspace-billing-design.md#pricing-model-decision-workspace-vs-seats).

## Model

- Plans are flat, workspace-scoped capability bundles: `App\Enums\Plan` (`free`, `pro`,
  `scale`, `enterprise`). `free` remains the default for self-hosted installs and grandfathered Cloud
  workspaces; it is not offered to new managed-Cloud workspaces.
- Managed-Cloud access is a separate entitlement. `App\Enums\BillingStatus` owns the state and
  `grantsAccess()` answers per state. `Entitlements::allowsAccess()` only adds the billing feature flag,
  which is off on self-hosted installs. A live trial or subscription, a manual paid grant,
  Enterprise, or `workspaces.hosted_free_grandfathered_at` grants access. Trial ended, Subscription
  ended, and Free are paused. The paused screen and the ended email name which one.
- A plan gates **AI usage** (monthly credit allowance, model access, request rate limits),
  the value metric is the work AI does for a workspace, not how many people log in.
- Member counts are tracked for visibility and enterprise license compliance only.
- Enterprise is sales-assisted: manual invoicing plus a sysadmin plan grant. Self-serve
  checkout covers trial, paused, and grandfathered workspaces → Pro or Scale. Guided setup is a
  service add-on sold through the contact form, not a plan.

## Provider

Payments run through **Stripe** via [Laravel Cashier](https://laravel.com/docs/billing) under a
US entity (Stripe Atlas LLC), with **Stripe Managed Payments** (merchant of record, GA April
2026) enabled per checkout. Managed Payments handles global VAT/sales-tax registration, filing,
and remittance. `Team` is the Cashier billable model.

Because Managed Payments is enabled per transaction on our own Stripe account, the customers,
payment methods, and subscriptions are ours. Disabling it later (own tax ops, lower fees) is a
config flip on `services.stripe.managed_payments`, with no other code change.

Every upgrade entry point (sidebar, Billing page, paused screen) opens one modal that reviews
the plan, the billing period, and the total. Its button redirects to hosted Stripe Checkout.
A paused workspace returns with `checkout=reopened` and lands on the dashboard once active.

```text
Workspace onboarding (billing enabled)
  └─ Create workspace ─────► automatic StartProTrial (Cashier generic trial, no Stripe objects)

Billing page (/app/{team}/billing, flag-gated)
  ├─ Legacy trial fallback ► StartProTrial (grandfathered eligible workspaces only)
  ├─ Upgrade ──────────────► Upgrade modal → CreateSubscriptionCheckout → hosted Stripe Checkout
  │                            └ managed_payments[enabled] = config('services.stripe.managed_payments')
  └─ Manage subscription ──► Stripe Billing Portal (redirectToBillingPortal)

Stripe webhooks ─► Cashier POST /stripe/webhook (stock controller, maintains subscriptions tables)
                     ├ invoice.paid → ConfirmSubscriptionPayment
                     │   └ first verified payment → paid_subscriptions row, CreditService::resetPeriod()
                     └ WebhookHandled listener (SyncPlanOnStripeSubscriptionChange)
                         └ SyncTeamPlanFromSubscription
                             ├ price id → Plan   (config services.stripe.prices)
                             ├ subscription valid → team.plan = mapped plan
                             ├ subscription ended → team.plan = free (internal fallback bundle)
                             │                         └ hosted access pauses unless grandfathered
                             └ on any plan change → CreditService::resetPeriod() grants creditAllowance()
```

Plan changes are idempotent: a replayed webhook that produces no plan transition does not touch
the credit ledger. Monthly renewals are handled by the existing `chat:reset-credits` scheduled
command, not by webhooks. A sysadmin-granted plan survives subscription end unless it is the
same plan the subscription itself granted.

`EnsureHostedWorkspaceAccess` enforces the entitlement on Filament tenant routes (persistently
across Livewire requests), chat endpoints, REST API, and MCP. `ProcessChatMessage` checks again
inside the queue so a turn waiting when a trial expires cannot run later. Paused API/MCP/chat
requests return HTTP 402 with the billing URL. Billing, account/token controls, and workspace
deletion remain reachable.

## Trials

14-day Pro trial with no card. It starts automatically when a hosted workspace is created and stamps
`workspaces.pro_trial_used_at`, which is never cleared. `PlanEntitlements::canStartTrial()` allows one
trial per owner. A later workspace gets a trial only while the owner pays for another workspace
or holds Enterprise. `StartProTrial` uses row locks so concurrent workspace creation
cannot grant multiple trials, then sets
`workspaces.plan = pro` and `workspaces.trial_ends_at` (Cashier generic trial, so no Stripe objects until
conversion). `billing:process-trials` runs every five minutes. It emails the owner once per trial end date
when the trial ends within 72 hours (`workspaces.trial_reminded_for` holds the end date a reminder covered).
It also sets expired, unconverted teams back to the internal Free bundle, then emails the owner. Neither
mails a workspace scheduled for deletion. Hosted access is already paused as soon as `trial_ends_at`
passes, so the pause only catches up the plan, the credits and the mail. Converting mid-trial is
a normal checkout; the `customer.subscription.*` webhook takes over and clears the trial marker.

The grandfathering migration stamps every workspace that exists when this change deploys. Those
workspaces retain the previously promised Cloud Free access; new rows default to no exemption.

## Paid AI

Premium models, the plan's full monthly allowance and credit packs need a subscription payment that
Stripe actually charged. `PlanEntitlements::hasPremiumAi()` owns the rule. `creditAllowance()`,
`modelPlan()` and `StripeBilling::sellsCredits()` read it.

- A subscription counts as paid once `paid_subscriptions` holds its Stripe id (`SubscriptionPayment::isPaid()`). `ConfirmSubscriptionPayment`
  writes that row from `invoice.paid`, then calls `CreditService::resetPeriod()` to grant the plan allowance.
- It accepts only a paid subscription invoice with a positive `amount_paid`. An invoice marked paid
  outside Stripe (`paid_out_of_band`, or a non-zero `amount_paid_off_stripe`) unlocks nothing.
- Managed plans (Enterprise), administrator-granted plans and grandfathered workspaces on a paid plan
  are exempt. So is a live administrator trial on Pro (`workspaces.admin_trial_ends_at`).
- Every other unpaid workspace draws on one 300-credit budget per owner (`Plan::trialCredits()`).
  This covers the automatic trial, a Stripe trial and a subscription Stripe has not charged yet.
- `trial_credit_grants` holds one row per owner, written by `ClaimTrialCredits`, naming the workspace
  that claimed the budget. Every other unpaid workspace of that owner gets an allowance of 0.
- Trial credits never refill. `CreditService::resetPeriod()` carries unpaid usage into the next period.
- A past-due subscription that was paid before keeps premium models. Its monthly refill drops to
  300 credits until the payment goes through.
- `billing:reconcile-subscription-payments --force` runs hourly. It checks every valid subscription
  missing from `paid_subscriptions` against its Stripe invoice history.
- A verified payment found there goes through `ConfirmSubscriptionPayment`. Without one, the command
  claims the owner's budget and caps the balance with `AiCreditBalance::cappedTrialBalance()`.
  It caps live generic trials the same way. Without `--force` it only reports.

## Configuration

| Env var | Purpose |
|---|---|
| `STRIPE_KEY` / `STRIPE_SECRET` | Stripe API keys (test mode for local/staging) |
| `STRIPE_WEBHOOK_SECRET` | Signing secret for `POST /stripe/webhook` |
| `STRIPE_MANAGED_PAYMENTS` | `true` enables the MoR layer per checkout (the off-ramp switch) |
| `STRIPE_PRICE_PRO_MONTHLY` | Stripe price id mapped to the `pro` plan (monthly) |
| `STRIPE_PRICE_PRO_YEARLY` | Stripe price id mapped to the `pro` plan (yearly) |
| `STRIPE_PRICE_SCALE_MONTHLY` | Stripe price id mapped to the `scale` plan (monthly) |
| `STRIPE_PRICE_SCALE_YEARLY` | Stripe price id mapped to the `scale` plan (yearly) |
| `RELATICLE_FEATURE_BILLING` | Pennant flag gating every billing surface; keep `false` in prod until Stripe is live |

Stripe products must carry an eligible Managed Payments tax code (AIaaS for Business Use,
`txcd_10105002`), and the Managed Payments Terms of Service must be accepted in the Stripe
dashboard before activation.

## Rollout runbook

Engineering never blocks on paperwork. Stripe **test mode works before activation**.

1. Code merges to `main` dark behind `RELATICLE_FEATURE_BILLING` (off in prod).
2. Human track (parallel): Atlas LLC → Stripe activation + Managed Payments ToS + banking
   (Stripe financial account or Mercury) → EIN (no-SSN: 15–25 business days; payments work
   before it) → Armenian accountant consult (LLC repatriation/declarations) → production
   products + prices with AIaaS tax codes → webhook endpoint + `STRIPE_WEBHOOK_SECRET`.
3. Staging E2E with test-mode keys (see checklist).
4. Flip `RELATICLE_FEATURE_BILLING` in prod.

### Staging E2E checklist (test-mode keys)

- [ ] Upgrade → Checkout (monthly) → webhook flips plan to Pro → `invoice.paid` unlocks premium models and grants the plan allowance
- [ ] Upgrade → Checkout (yearly) → same, yearly price recorded
- [ ] Complete hosted onboarding → Pro starts automatically for 14 days with no card, 300 credits and premium models locked
- [ ] Let a non-grandfathered trial expire → app redirects to Billing; API/MCP/chat return 402
- [ ] Verify an existing grandfathered Free workspace remains usable
- [ ] Convert mid-trial → subscription takes over, but models stay locked and credits stay capped until Stripe charges the first invoice
- [ ] Mark a subscription invoice paid outside Stripe → nothing unlocks
- [ ] Run `billing:reconcile-subscription-payments` without `--force` → it reports changes and writes nothing
- [ ] Billing Portal → cancel at period end → page shows "Pro until {date}" → resume
- [ ] Past-due simulation after a paid invoice → page shows payment-issue state, premium models stay, refill drops to 300
- [ ] Schedule team deletion → subscription set to cancel at period end
- [ ] Replay a `customer.subscription.updated` webhook → no usage reset

### Compliance calendar

- Delaware franchise tax, due June 1 annually
- Form 5472 + pro-forma 1120, due ~April 15 annually (filing service; $25k penalty if missed)
- Registered agent renewal, annually

## Observability

Sentry (prod) and Horizon catch webhook-job and plan-sync failures; the Stripe dashboard
monitors webhook delivery. Each plan transition emits one structured log line (team, from→to,
subscription id). No bespoke alerting. Payments already reconcile hourly through
`billing:reconcile-subscription-payments`. Future hardening (not built): a nightly Stripe↔`team.plan`
reconciliation command.

## Roadmap

1. ✅ Foundation: billable `Team`, webhook → plan + credit lifecycle, trial, billing page,
   pricing page, sysadmin visibility (this document)
2. Later: automatic AI-credit top-ups. Managed Payments cannot charge a stored card off-session
   or add a one-off invoice item to a subscription, so a top-up is a Checkout the customer starts
   until Stripe ships off-session payments for merchant-of-record accounts
