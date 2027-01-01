<?php

declare(strict_types=1);

use App\Actions\Jetstream\CreateWorkspace as CreateWorkspaceAction;
use App\Actions\User\UpdateUserName;
use App\Contracts\Entitlements;
use App\Domain\Onboarding\Actions\StartWorkspace;
use App\Enums\OnboardingReferralSource;
use App\Enums\Plan;
use App\Enums\WorkspaceRole;
use App\Features\SetupConversation;
use App\Models\User;
use App\Models\Workspace;
use App\Services\NoBilling;
use App\Web\Onboarding\Controllers\WorkspaceController;
use App\Web\Onboarding\Controllers\WorkspacePreviewController;
use App\Web\Onboarding\Requests\WorkspaceRequest;
use App\Web\Onboarding\ViewModels\NewWorkspaceViewModel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Cloud\Billing\Actions\StartProTrial;
use Relaticle\Cloud\Billing\StripeBilling;

mutates(
    WorkspaceController::class,
    WorkspacePreviewController::class,
    WorkspaceRequest::class,
    NewWorkspaceViewModel::class,
    StartWorkspace::class,
    CreateWorkspaceAction::class,
    StartProTrial::class,
    UpdateUserName::class,
    NoBilling::class,
    StripeBilling::class,
);

/**
 * @param  array<string, mixed>  $fields
 */
function newWorkspaceSubmit(array $fields): TestResponse
{
    $name = (string) ($fields['name'] ?? '');

    return test()->postJson(route('app.new.store'), [
        'slug' => Workspace::availableSlugFor($name),
        'is_slug_derived' => ! array_key_exists('slug', $fields),
        'is_first_run' => auth()->user()->ownedWorkspaces()->doesntExist(),
        ...$fields,
    ]);
}

/**
 * @return array<string, mixed>
 */
function newWorkspacePage(): array
{
    return test()->get('/app/new')->assertOk()->inertiaPage()['props'];
}

it('says who is signed in before a first workspace is made', function (): void {
    $this->actingAs(User::factory()->create(['email' => 'wrong-account@example.com']));

    expect(newWorkspacePage()['shell'])
        ->signedInAs->toContain('wrong-account@example.com')
        ->signOut->toBe(['label' => __('auth.verify_email.sign_out'), 'url' => route('app.logout')]);
});

it('links the configured legal pages in the onboarding footer, and none when none are configured', function (?string $privacy, ?string $terms): void {
    config()->set(['relaticle.legal.privacy_url' => $privacy, 'relaticle.legal.terms_url' => $terms]);
    $this->actingAs(User::factory()->create());

    $legal = json_encode(newWorkspacePage()['shell']['legal'], JSON_UNESCAPED_SLASHES);

    expect(str_contains($legal, 'https://legal.example.test/privacy'))->toBe($privacy !== null)
        ->and(str_contains($legal, 'https://legal.example.test/terms'))->toBe($terms !== null)
        ->and($privacy === null ? newWorkspacePage()['shell']['legal'] : [])->toBe([]);
})->with([
    'both' => ['https://legal.example.test/privacy', 'https://legal.example.test/terms'],
    'none' => [null, null],
]);

it('does not flag the workspace created event for an additional workspace', function (): void {
    $this->actingAs(User::factory()->withPersonalWorkspace()->create());

    newWorkspaceSubmit(['name' => 'Second Corp'])->assertOk();

    expect(Workspace::query()->where('name', 'Second Corp')->exists())->toBeTrue()
        ->and(session()->has('fathom.track_workspace_created'))->toBeFalse();
});

it('stores the names typed without surrounding spaces', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    newWorkspaceSubmit(['user_name' => '  Jane Doe  ', 'name' => '  Padded Corp  '])->assertOk();

    expect(Workspace::query()->where('name', 'Padded Corp')->exists())->toBeTrue()
        ->and($user->fresh()->name)->toBe('Jane Doe');
});

it('refuses a web link in the workspace name and in the person\'s name', function (): void {
    $user = User::factory()->create(['name' => 'Jane Doe']);
    $this->actingAs($user);

    newWorkspaceSubmit(['user_name' => 'Jane bit.ly/bonus', 'name' => 'You won https://example.com/prize'])->assertJsonValidationErrors(['user_name', 'name']);

    expect($user->ownedWorkspaces()->exists())->toBeFalse()
        ->and($user->fresh()->name)->toBe('Jane Doe');
});

it('keeps the first workspace logo and the user name when a stale first-run tab is sent', function (): void {
    Storage::fake('public');
    $user = User::factory()->create();
    $this->actingAs($user);

    newWorkspaceSubmit(['logo' => UploadedFile::fake()->image('logo.png', 200, 200), 'name' => 'First Tab Corp', 'user_name' => 'First Tab Name'])->assertOk();
    $first = Workspace::query()->where('name', 'First Tab Corp')->sole();

    newWorkspaceSubmit(['name' => 'Stale Tab Corp', 'user_name' => 'Stale Tab Name', 'is_first_run' => true])
        ->assertJsonPath('url', route('app.setup', ['workspace' => $first->slug]));

    expect($first->fresh()->getFirstMedia(Workspace::LOGO_MEDIA_COLLECTION))->not->toBeNull()
        ->and($first->fresh()->personal_workspace)->toBeTrue()
        ->and($user->fresh()->name)->toBe('First Tab Name')
        ->and($user->ownedWorkspaces()->count())->toBe(1);
});

it('leaves no half-made workspace when a step after the insert fails', function (Closure $fail): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $fail();
    $this->withoutExceptionHandling();

    expect(fn (): TestResponse => newWorkspaceSubmit(['name' => 'Half Made Corp']))->toThrow(RuntimeException::class);

    expect(Workspace::query()->where('name', 'Half Made Corp')->exists())->toBeFalse()
        ->and($user->fresh()->current_workspace_id)->toBeNull();
})->with([
    'the created listener' => [fn () => Workspace::created(fn (): never => throw new RuntimeException('listener failed'))],
    'the switch to it' => [fn () => User::updating(fn (): never => throw new RuntimeException('switch failed'))],
]);

it('reports a handle taken by the time the workspace is saved on the handle field', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    Workspace::creating(function (Workspace $workspace) use ($other): void {
        if ($workspace->slug === 'raced-handle') {
            DB::table('workspaces')->where('id', $other->personalWorkspace()->id)->update(['slug' => 'raced-handle']);
        }
    });

    newWorkspaceSubmit(['name' => 'Raced Corp', 'slug' => 'raced-handle'])->assertJsonValidationErrors('slug');

    expect($user->ownedWorkspaces()->count())->toBe(0);
});

it('creates the workspace with a handle that follows its name, no logo and no use case', function (): void {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());

    newWorkspaceSubmit(['name' => 'Acme Corp'])->assertOk();

    $workspace = Workspace::query()->where('name', 'Acme Corp')->sole();
    expect($workspace->slug)->toBe('acme-corp')
        ->and($workspace->onboarding_use_case)->toBeNull()
        ->and($workspace->getMedia(Workspace::LOGO_MEDIA_COLLECTION))->toHaveCount(0);
});

it('asks an invited member who owns no workspace how they heard of us, and not for a name', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $member = User::factory()->create();
    $owner->currentWorkspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->forceFill(['current_workspace_id' => $owner->currentWorkspace->getKey()])->save();
    $this->actingAs($member);

    $page = newWorkspacePage();
    newWorkspaceSubmit(['name' => 'Member Corp', 'onboarding_referral_source' => OnboardingReferralSource::Google->value])->assertOk();

    expect($page['isFirstRun'])->toBeTrue()
        ->and($page['userName'])->toBeNull()
        ->and($page['sources'])->toHaveCount(count(OnboardingReferralSource::cases()))
        ->and($member->fresh()->ownedWorkspaces()->where('name', 'Member Corp')->sole()->onboarding_referral_source)->toBe(OnboardingReferralSource::Google);
});

it('previews the handle a name gets', function (string $name, array $taken, string $handle): void {
    foreach ($taken as $slug) {
        Workspace::factory()->create(['slug' => $slug]);
    }
    $this->actingAs(User::factory()->create());

    $this->getJson(route('app.new.preview', ['name' => $name]))->assertOk()->assertJsonPath('handle', $handle);
})->with([
    'from the name' => ['Acme Corp', [], 'acme-corp'],
    'the lowest free suffix' => ['Acme Corp', ['acme-corp', 'acme-corp-2', 'acme-corp-10'], 'acme-corp-3'],
    'past a reserved route segment' => ['Billing', [], 'billing-2'],
    'past a suffix too long to be a number' => ['Globex', ['globex', 'globex-99999999999'], 'globex-2'],
]);

it('saves the handle it previewed for a name that transliterates to nothing', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $previewed = $this->getJson(route('app.new.preview', ['name' => '株式会社テスト']))->json('handle');

    newWorkspaceSubmit(['name' => '株式会社テスト', 'slug' => $previewed, 'is_slug_derived' => true])->assertOk();

    expect($user->fresh()->personalWorkspace()->slug)->toBe($previewed);
});

it('saves the handle the user typed', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    newWorkspaceSubmit(['name' => 'Contoso Industries', 'slug' => 'my-own-handle'])->assertOk();

    expect($user->fresh()->personalWorkspace()->slug)->toBe('my-own-handle');
});

it('refuses a handle that is no handle', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    newWorkspaceSubmit(['name' => 'Acme Corp', 'slug' => 'INVALID SLUG!!'])->assertJsonValidationErrors('slug');

    expect($user->ownedWorkspaces()->exists())->toBeFalse();
});

it('stores the assistant and the question behind an AI referral, or neither', function (array $answers): void {
    $this->actingAs(User::factory()->create());

    newWorkspaceSubmit(['name' => 'Assistant Sent Me', 'onboarding_referral_source' => OnboardingReferralSource::AI->value, ...$answers])->assertOk();

    expect(Workspace::query()->where('name', 'Assistant Sent Me')->sole())
        ->onboarding_referral_source->toBe(OnboardingReferralSource::AI)
        ->onboarding_referral_detail->toBe($answers['onboarding_referral_detail'] ?? null)
        ->onboarding_referral_prompt->toBe($answers['onboarding_referral_prompt'] ?? null);
})->with([
    'both' => [['onboarding_referral_detail' => 'claude', 'onboarding_referral_prompt' => 'A CRM my assistant can update']],
    'neither' => [[]],
]);

it('caps the question behind an AI referral at 200 characters', function (): void {
    $this->actingAs(User::factory()->create());

    newWorkspaceSubmit([
        'onboarding_referral_source' => OnboardingReferralSource::AI->value,
        'onboarding_referral_prompt' => str_repeat('a', 201),
        'name' => 'Long Question Co',
    ])->assertJsonValidationErrors('onboarding_referral_prompt');

    expect(Workspace::query()->where('name', 'Long Question Co')->exists())->toBeFalse();
});

it('the action drops the assistant and the question for a source that asks for neither', function (): void {
    $user = User::factory()->create();

    $workspace = resolve(CreateWorkspaceAction::class)->create($user, [
        'name' => 'Search Visitor Co',
        'slug' => 'search-visitor-co',
        'onboarding_referral_source' => OnboardingReferralSource::Google->value,
        'onboarding_referral_detail' => 'claude',
        'onboarding_referral_prompt' => 'A CRM my assistant can update',
    ]);

    expect($workspace->onboarding_referral_source)->toBe(OnboardingReferralSource::Google)
        ->and($workspace->onboarding_referral_detail)->toBeNull()
        ->and($workspace->onboarding_referral_prompt)->toBeNull();
});

it('the action rejects an assistant the AI referral does not offer', function (): void {
    $user = User::factory()->create();

    expect(fn (): Workspace => resolve(CreateWorkspaceAction::class)->create($user, [
        'name' => 'Unknown Assistant Co',
        'slug' => 'unknown-assistant-co',
        'onboarding_referral_source' => OnboardingReferralSource::AI->value,
        'onboarding_referral_detail' => 'a-made-up-assistant',
    ]))->toThrow(ValidationException::class);

    expect(Workspace::query()->where('name', 'Unknown Assistant Co')->exists())->toBeFalse();
});

it('the action rejects a question over 200 characters', function (): void {
    $user = User::factory()->create();

    expect(fn (): Workspace => resolve(CreateWorkspaceAction::class)->create($user, [
        'name' => 'Tampered Question Co',
        'slug' => 'tampered-question-co',
        'onboarding_referral_source' => OnboardingReferralSource::AI->value,
        'onboarding_referral_prompt' => str_repeat('a', 201),
    ]))->toThrow(ValidationException::class);

    expect(Workspace::query()->where('name', 'Tampered Question Co')->exists())->toBeFalse();
});

it('automatically starts one 14-day Cloud Pro trial after hosted onboarding', function (): void {
    withHostedBilling();
    $user = User::factory()->create();
    $this->actingAs($user);

    newWorkspaceSubmit(['name' => 'Trial Workspace'])->assertOk();

    $workspace = $user->refresh()->currentWorkspace;
    $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->sole();
    expect($workspace->plan)->toBe(Plan::Pro)
        ->and($workspace->onGenericTrial())->toBeTrue()
        ->and($workspace->trial_ends_at?->isSameDay(now()->addDays(14)))->toBeTrue()
        ->and($workspace->pro_trial_used_at)->not->toBeNull()
        ->and($balance->credits_remaining)->toBe(Plan::trialCredits());
});

it('starts no trial for an additional hosted workspace while the owner pays for none', function (): void {
    withHostedBilling();
    $user = User::factory()->withPersonalWorkspace()->create();
    $user->currentWorkspace?->forceFill(['pro_trial_used_at' => now()])->save();
    $this->actingAs($user);

    newWorkspaceSubmit(['name' => 'Second Workspace'])->assertOk();

    $workspace = $user->refresh()->currentWorkspace;
    expect($workspace->name)->toBe('Second Workspace')
        ->and($workspace->plan)->toBe(Plan::Baseline)
        ->and($workspace->onGenericTrial())->toBeFalse()
        ->and($workspace->pro_trial_used_at)->toBeNull()
        ->and(resolve(Entitlements::class)->allowsAccess($workspace))->toBeFalse();
});

it('starts a trial for an additional hosted workspace of an owner who pays for another', function (): void {
    withHostedBilling();
    $user = User::factory()->withPersonalWorkspace()->create();
    $user->currentWorkspace?->forceFill(['plan' => Plan::Pro, 'pro_trial_used_at' => now()->subMonth()])->save();
    $user->currentWorkspace?->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_paying_owner',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly_test',
        'quantity' => 1,
    ]);
    DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_paying_owner', 'invoice_id' => 'in_paid', 'paid_at' => now()]);
    $this->actingAs($user);

    newWorkspaceSubmit(['name' => 'Second Workspace'])->assertOk();

    $workspace = $user->refresh()->currentWorkspace;
    expect($workspace->name)->toBe('Second Workspace')
        ->and($workspace->plan)->toBe(Plan::Pro)
        ->and($workspace->onGenericTrial())->toBeTrue()
        ->and($workspace->pro_trial_used_at)->not->toBeNull();
});

it('starts no trial when billing is off', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    newWorkspaceSubmit(['name' => 'Self Hosted Workspace'])->assertOk();

    $workspace = $user->refresh()->currentWorkspace;
    expect($workspace->plan)->toBe(Plan::Baseline)
        ->and($workspace->trial_ends_at)->toBeNull()
        ->and($workspace->pro_trial_used_at)->toBeNull();
});

it('marks only the first workspace as personal, and leads each to its setup page', function (bool $hasWorkspace, bool $isPersonal): void {
    $user = $hasWorkspace ? User::factory()->withPersonalWorkspace()->create() : User::factory()->create();
    $this->actingAs($user);

    newWorkspaceSubmit(['name' => 'Next Workspace'])->assertOk()->assertJsonPath('url', route('app.setup', ['workspace' => 'next-workspace']));

    expect($user->fresh()->ownedWorkspaces()->where('name', 'Next Workspace')->sole()->personal_workspace)->toBe($isPersonal);
})->with([
    'the first' => [false, true],
    'a later one' => [true, false],
]);

it('leads a first workspace to its setup page with no notice when the setup conversation is on', function (): void {
    Feature::define(SetupConversation::class, true);
    $user = User::factory()->create();
    $this->actingAs($user);

    newWorkspaceSubmit(['name' => 'Redirect Workspace'])->assertOk()->assertJsonPath('url', route('app.setup', ['workspace' => 'redirect-workspace']));

    expect(flashedNotifications())->toBeEmpty();
});

it('still creates the workspace when its setup conversation appears between the check and the insert', function (): void {
    Feature::define(SetupConversation::class, true);
    $user = User::factory()->create();
    $this->actingAs($user);
    $inserted = false;
    DB::listen(function (QueryExecuted $query) use ($user, &$inserted): void {
        if ($inserted || ! str_contains($query->sql, 'from "agent_conversations"') || ! str_contains($query->sql, 'exists')) {
            return;
        }

        $inserted = true;

        DB::table('agent_conversations')->insert([
            'id' => (string) Str::uuid7(),
            'participant_type' => $user->getMorphClass(),
            'participant_id' => (string) $user->getKey(),
            'workspace_id' => $query->bindings[0],
            'title' => 'Raced setup',
            'purpose' => AgentConversation::PURPOSE_SETUP,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    newWorkspaceSubmit(['name' => 'Raced Setup Corp'])->assertOk();

    $workspace = Workspace::query()->where('name', 'Raced Setup Corp')->sole();
    expect($inserted)->toBeTrue()
        ->and($workspace->setupConversation()->count())->toBe(1);
});

it('opens the first workspace when a first-run tab is sent at a cap of one', function (): void {
    config(['relaticle.workspaces.max_owned_per_user' => 1]);
    $user = User::factory()->create();
    $this->actingAs($user);

    $first = newWorkspaceSubmit(['name' => 'Capped First Corp'])->assertOk()->json('url');

    newWorkspaceSubmit(['name' => 'Capped Stale Corp', 'is_first_run' => true])->assertJsonPath('url', $first);

    expect($user->ownedWorkspaces()->count())->toBe(1);
});
