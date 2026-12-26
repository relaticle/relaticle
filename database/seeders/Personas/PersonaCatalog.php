<?php

declare(strict_types=1);

namespace Database\Seeders\Personas;

use App\Enums\BillingStatus;
use App\Enums\OnboardingUseCase;
use App\Enums\Plan;
use App\Enums\WorkspaceRole;
use App\Models\User;
use Database\Seeders\Showcase\ShowcaseFixture;
use Illuminate\Support\Collection;

/**
 * Every local login, in one table.
 *
 * This is the file to edit when a new state becomes worth reproducing by hand.
 * The seeder reads it and does nothing else, so a persona cannot exist in the
 * database without a row here explaining why.
 *
 * Passwords are always `password`. These accounts only ever exist behind the
 * `isLocal()` gate in LocalSeeder.
 */
final class PersonaCatalog
{
    public const string PASSWORD = 'password';

    public const string DOMAIN = 'relaticle.test';

    /**
     * @return Collection<int, Persona>
     */
    public static function all(): Collection
    {
        return collect([
            ...self::demos(),
            ...self::onboarding(),
            ...self::billing(),
        ]);
    }

    /** @return list<Persona> */
    private static function demos(): array
    {
        return [
            new Persona(
                slug: 'owner',
                email: 'owner@'.self::DOMAIN,
                name: 'Olivia Owner',
                workspace: 'Acme Sales',
                purpose: 'Full CRM data, admin and member teammates. The daily driver.',
                // Grandfathered rather than trialing: a trial lapses and then
                // every local login lands on /billing until someone re-seeds.
                expect: BillingStatus::Grandfathered,
                // Pro opens Sequences, which a free or trialing workspace only sees as an offer.
                workspaceAttributes: ['hosted_free_grandfathered_at' => '-1 year', 'plan' => Plan::Pro],
                useCase: OnboardingUseCase::Sales,
                members: [
                    ['email' => 'admin@'.self::DOMAIN, 'role' => WorkspaceRole::Admin->value],
                    ['email' => 'member@'.self::DOMAIN, 'role' => WorkspaceRole::Member->value],
                ],
                fixture: SequenceFixture::class,
            ),

            new Persona(
                slug: 'showcase',
                email: 'marcus@getnorthwind.com',
                name: 'Marcus Reid',
                workspace: 'Northwind',
                purpose: 'A lived-in sales team with logos, avatars, synced email and meetings. Help center screenshots come from here.',
                expect: BillingStatus::Grandfathered,
                // Pro's mailbox allowance, without a Stripe subscription, keeps the connect buttons on screen.
                workspaceAttributes: ['hosted_free_grandfathered_at' => '-1 year', 'plan' => Plan::Pro],
                // The sales use case brings the stage preset; the fixture replaces its sample records.
                useCase: OnboardingUseCase::Sales,
                members: [
                    ['email' => 'sofia@getnorthwind.com', 'role' => WorkspaceRole::Admin->value, 'name' => 'Sofia Alvarez'],
                    ['email' => 'jonas@getnorthwind.com', 'role' => WorkspaceRole::Member->value, 'name' => 'Jonas Weber'],
                ],
                fixture: ShowcaseFixture::class,
            ),
        ];
    }

    /** @return list<Persona> */
    private static function onboarding(): array
    {
        return [
            new Persona(
                slug: 'empty',
                email: 'empty@'.self::DOMAIN,
                name: 'Evan Empty',
                workspace: 'Empty Workspace',
                purpose: 'No records at all, for walking every empty state.',
                // The only way to see every empty state without deleting rows
                // out of a populated workspace by hand.
                expect: BillingStatus::Grandfathered,
                workspaceAttributes: ['hosted_free_grandfathered_at' => '-1 year'],
            ),

            new Persona(
                slug: 'fresh',
                email: 'fresh@'.self::DOMAIN,
                name: 'Fresh Start',
                workspace: null,
                purpose: 'Signed up with no workspace yet, so login opens the first-run wizard.',
                // Every seed deletes the workspaces this login made, so one walk through
                // onboarding never uses the persona up.
                expect: null,
            ),

            new Persona(
                slug: 'paused',
                email: 'paused@'.self::DOMAIN,
                name: 'Pia Paused',
                workspace: 'Paused Workspace',
                purpose: 'Trial ran out with no subscription, so every page hits the paywall.',
                // What the nightly downgrade leaves behind: Free, the trial
                // marker kept, trial_ends_at cleared.
                expect: BillingStatus::TrialEnded,
                workspaceAttributes: ['pro_trial_used_at' => '-20 days'],
            ),
        ];
    }

    /** @return list<Persona> */
    private static function billing(): array
    {
        return [
            new Persona(
                slug: 'trial',
                email: 'trial@'.self::DOMAIN,
                name: 'Tara Trial',
                workspace: 'Trialing Workspace',
                purpose: 'Nine days left on a Pro trial, with recruiting data.',
                expect: BillingStatus::Trialing,
                workspaceAttributes: [
                    'plan' => Plan::Pro,
                    'trial_ends_at' => '+9 days',
                    'pro_trial_used_at' => '-5 days',
                ],
                useCase: OnboardingUseCase::Recruiting,
            ),

            new Persona(
                slug: 'enterprise',
                email: 'enterprise@'.self::DOMAIN,
                name: 'Elena Enterprise',
                workspace: 'Northstar Operations',
                purpose: 'Managed Enterprise access, usage, and support contact without self-service checkout.',
                expect: BillingStatus::Enterprise,
                workspaceAttributes: ['plan' => Plan::Enterprise],
            ),

            new Persona(
                slug: 'pro',
                email: 'pro@'.self::DOMAIN,
                name: 'Pedro Pro',
                workspace: 'Paying Workspace',
                purpose: 'A real Stripe subscription: invoices and portal resolve.',
                // A real Stripe subscription: the badge, the invoice list and
                // "Open in Stripe" all resolve against the sandbox.
                expect: BillingStatus::Subscribed,
                workspaceAttributes: ['plan' => Plan::Pro],
                useCase: OnboardingUseCase::Marketing,
                stripe: 'pm_card_visa',
            ),

            new Persona(
                slug: 'past-due',
                email: 'past-due@'.self::DOMAIN,
                name: 'Dana Pastdue',
                workspace: 'Lapsed Workspace',
                purpose: 'A real renewal that Stripe declined, so it reads past due.',
                // Reached by advancing a Stripe test clock past a renewal that
                // the card declines. There is no other way to see this state.
                expect: BillingStatus::PastDue,
                workspaceAttributes: ['plan' => Plan::Pro],
                stripe: 'pm_card_visa',
                pastDue: true,
            ),
        ];
    }

    /**
     * The personas that have actually been seeded. login-link creates a missing
     * user on the fly, so offering a login for an unseeded persona would
     * silently make a bare account with none of the state its row names.
     *
     * @return Collection<int, Persona>
     */
    public static function seeded(): Collection
    {
        $emails = User::query()->whereIn('email', self::all()->pluck('email'))->pluck('email');

        return self::all()->filter(fn (Persona $persona): bool => $emails->contains($persona->email))->values();
    }

    /**
     * @return Collection<string, WorkspaceRole>
     */
    public static function seededMembers(): Collection
    {
        $members = self::all()->flatMap(fn (Persona $persona): array => $persona->members);
        $emails = User::query()->whereIn('email', $members->pluck('email'))->pluck('email');

        return $members
            ->filter(fn (array $member): bool => $emails->contains($member['email']))
            ->mapWithKeys(fn (array $member): array => [$member['email'] => WorkspaceRole::from($member['role'])]);
    }

    /**
     * @param  array<int, string>  $slugs
     * @return Collection<int, Persona>
     */
    public static function only(array $slugs): Collection
    {
        return $slugs === []
            ? self::all()
            : self::all()->filter(fn (Persona $persona): bool => in_array($persona->slug, $slugs, true))->values();
    }

    /**
     * @return array<int, string>
     */
    public static function slugs(): array
    {
        return self::all()->pluck('slug')->all();
    }
}
