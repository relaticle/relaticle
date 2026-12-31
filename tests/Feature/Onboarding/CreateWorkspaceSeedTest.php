<?php

declare(strict_types=1);

use App\Actions\Jetstream\CreateWorkspace as CreateWorkspaceAction;
use App\Actions\Onboarding\ApplyStagePreset;
use App\Actions\Onboarding\SaveOnboardingUseCase;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\OnboardingUseCase;
use App\Enums\OptionColor;
use App\Features\OnboardSeed;
use App\Filament\Pages\Concerns\RunsInviteStep;
use App\Filament\Pages\Concerns\RunsUseCaseStep;
use App\Filament\Pages\CreateWorkspace;
use App\Filament\Pages\SetupWorkspace;
use App\Listeners\CreateWorkspaceCustomAttributes;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\OnboardSeed\OnboardSeedManager;

mutates(CreateWorkspace::class, SetupWorkspace::class, RunsUseCaseStep::class, RunsInviteStep::class, CreateWorkspaceAction::class, SaveOnboardingUseCase::class, ApplyStagePreset::class, OnboardSeedManager::class, CreateWorkspaceCustomAttributes::class, OnboardingUseCase::class);

// This file is the coverage for demo seeding itself, so it opts back into the
// feature that TestCase switches off for the rest of the suite.
beforeEach(function (): void {
    Feature::define(OnboardSeed::class, true);
});

it('seeds sales demo data for sales use case', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'Sales Workspace'], [
        'onboarding_use_case' => OnboardingUseCase::Sales->value,
        'onboarding_context' => ['outbound'],
    ]);

    $workspace = $user->fresh()->personalWorkspace();

    expect($workspace)->not->toBeNull();

    $companies = Company::where('workspace_id', $workspace->id)->pluck('name')->sort()->values();

    expect($companies)->toHaveCount(4)
        ->and($companies->all())->toBe(['Airbnb', 'Apple', 'Figma', 'Notion']);
});

it('seeds recruiting demo data for recruiting use case', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'Hiring Workspace'], [
        'onboarding_use_case' => OnboardingUseCase::Recruiting->value,
        'onboarding_context' => ['applications'],
    ]);

    $workspace = $user->fresh()->personalWorkspace();

    $companies = Company::where('workspace_id', $workspace->id)->pluck('name')->sort()->values();
    $people = People::where('workspace_id', $workspace->id)->pluck('name')->sort()->values();

    expect($companies)->toHaveCount(4)
        ->and($companies->all())->toBe(['Linear', 'Stripe', 'Supabase', 'Vercel'])
        ->and($people)->toHaveCount(4);
});

it('seeds marketing demo data for marketing use case', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'Marketing Workspace'], [
        'onboarding_use_case' => OnboardingUseCase::Marketing->value,
        'onboarding_context' => ['content'],
    ]);

    $workspace = $user->fresh()->personalWorkspace();

    $companies = Company::where('workspace_id', $workspace->id)->pluck('name')->sort()->values();

    expect($companies)->toHaveCount(4)
        ->and($companies->all())->toBe(['Canva', 'Clearbit', 'HubSpot', 'Mailchimp']);
});

it('seeds general demo data for other use case', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'General Workspace'], [
        'onboarding_use_case' => OnboardingUseCase::Other->value,
    ]);

    $workspace = $user->fresh()->personalWorkspace();

    $companies = Company::where('workspace_id', $workspace->id)->pluck('name')->sort()->values();

    expect($companies)->toHaveCount(4)
        ->and($companies->all())->toBe(['Atlas Design Studio', 'Coastal Media', 'Horizon Labs', 'Summit Group']);
});

it('seeds fundraising demo data for fundraising use case', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'Fundraising Workspace'], [
        'onboarding_use_case' => OnboardingUseCase::Fundraising->value,
        'onboarding_context' => ['early_stage'],
    ]);

    $workspace = $user->fresh()->personalWorkspace();

    $companies = Company::where('workspace_id', $workspace->id)->pluck('name')->sort()->values();

    expect($companies)->toHaveCount(4)
        ->and($companies->all())->toBe(['Andreessen Horowitz', 'Benchmark', 'Greylock Partners', 'Sequoia Capital']);
});

it('creates all custom attributes for the first workspace', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    livewire(CreateWorkspace::class)
        ->fillForm([
            'name' => 'Custom Attributes Workspace',
        ])
        ->call('register')
        ->assertHasNoFormErrors();

    $workspace = $user->fresh()->personalWorkspace();

    $fields = CustomAttribute::withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->get()
        ->groupBy('entity_type');

    expect($fields->get('company'))->toHaveCount(3)
        ->and($fields->get('people'))->toHaveCount(4)
        ->and($fields->get('opportunity'))->toHaveCount(3)
        ->and($fields->get('task'))->toHaveCount(4)
        ->and($fields->get('note'))->toHaveCount(1);
});

it('seeds people linked to their correct companies for sales', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'Link Test Workspace'], [
        'onboarding_use_case' => OnboardingUseCase::Sales->value,
        'onboarding_context' => ['outbound'],
    ]);

    $workspace = $user->fresh()->personalWorkspace();
    $companies = Company::where('workspace_id', $workspace->id)->pluck('id', 'name');
    $people = People::where('workspace_id', $workspace->id)->get();

    $expectedMapping = [
        'Tim Cook' => 'Apple',
        'Brian Chesky' => 'Airbnb',
        'Dylan Field' => 'Figma',
        'Ivan Zhao' => 'Notion',
    ];

    foreach ($people as $person) {
        $expectedCompany = $expectedMapping[$person->name];
        expect($person->company_id)->toBe($companies[$expectedCompany]);
    }
});

it('seeds tasks and opportunities with board positions', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'Board Test Workspace'], [
        'onboarding_use_case' => OnboardingUseCase::Sales->value,
        'onboarding_context' => ['outbound'],
    ]);

    $workspace = $user->fresh()->personalWorkspace();

    $tasks = Task::where('workspace_id', $workspace->id)->get();
    $taskPositions = $tasks->pluck('order_column');
    expect($tasks)->toHaveCount(4)
        ->and($taskPositions->every(fn ($v): bool => $v !== null))->toBeTrue()
        ->and($taskPositions->unique())->toHaveCount(4);

    $opportunities = Opportunity::where('workspace_id', $workspace->id)->get();
    $opportunityPositions = $opportunities->pluck('order_column');
    expect($opportunities)->toHaveCount(4)
        ->and($opportunityPositions->every(fn ($v): bool => $v !== null))->toBeTrue()
        ->and($opportunityPositions->unique())->toHaveCount(4);
});

it('seeds custom attribute values correctly for sales', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'Values Test Workspace'], [
        'onboarding_use_case' => OnboardingUseCase::Sales->value,
        'onboarding_context' => ['outbound'],
    ]);

    $workspace = $user->fresh()->personalWorkspace();

    $apple = Company::where('workspace_id', $workspace->id)->where('name', 'Apple')->first();
    $companyFields = CustomAttribute::withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->forEntity(Company::class)
        ->pluck('id', 'code');

    $appleValues = CustomAttributeValue::withoutGlobalScopes()
        ->where('entity_id', $apple->id)
        ->where('entity_type', $apple->getMorphClass())
        ->get()
        ->keyBy('custom_attribute_id');

    expect($appleValues[$companyFields['domains']]->json_value)->toContain('apple.com')
        ->and($appleValues[$companyFields['icp']]->boolean_value)->toBeTrue()
        ->and($appleValues[$companyFields['linkedin']]->json_value)->toContain('www.linkedin.com/company/apple');
});

it('provides one axis of sub-options for each use case', function (): void {
    expect(OnboardingUseCase::Sales->getSubOptions())->toBe([
        'outbound' => 'Outbound',
        'inbound' => 'Inbound',
        'product_led' => 'Product-led',
        'partner_led' => 'Partner-led',
    ])
        ->and(OnboardingUseCase::CustomerSuccess->getSubOptions())->toHaveKeys(['high_touch', 'low_touch'])
        ->and(OnboardingUseCase::Recruiting->getSubOptions())->toHaveKeys(['applications', 'sourcing'])
        ->and(OnboardingUseCase::Marketing->getSubOptions())->toHaveKeys(['content', 'demand_gen', 'events', 'partnerships'])
        ->and(OnboardingUseCase::Fundraising->getSubOptions())->toHaveKeys(['early_stage', 'growth_stage', 'late_stage'])
        ->and(OnboardingUseCase::Investing->getSubOptions())->toHaveKeys(['early_stage', 'growth_stage', 'late_stage'])
        ->and(OnboardingUseCase::Other->getSubOptions())->toBe([]);
});

it('maps use case to correct fixture set', function (): void {
    expect(OnboardingUseCase::Sales->getFixtureSet())->toBe('sales')
        ->and(OnboardingUseCase::CustomerSuccess->getFixtureSet())->toBe('customer_success')
        ->and(OnboardingUseCase::Recruiting->getFixtureSet())->toBe('recruiting')
        ->and(OnboardingUseCase::Marketing->getFixtureSet())->toBe('marketing')
        ->and(OnboardingUseCase::Fundraising->getFixtureSet())->toBe('fundraising')
        ->and(OnboardingUseCase::Investing->getFixtureSet())->toBe('fundraising')
        ->and(OnboardingUseCase::Other->getFixtureSet())->toBe('general');
});

it('seeds all entity types for each fixture set', function (OnboardingUseCase $useCase): void {
    $user = User::factory()->create();

    $useCaseInput = ['onboarding_use_case' => $useCase->value];
    $context = array_key_first($useCase->getSubOptions());

    if ($context !== null) {
        $useCaseInput['onboarding_context'] = [$context];
    }

    onboardWorkspace($user, ['name' => "Workspace {$useCase->value}"], $useCaseInput);

    $workspace = $user->fresh()->personalWorkspace();

    expect(Company::where('workspace_id', $workspace->id)->count())->toBe(4)
        ->and(People::where('workspace_id', $workspace->id)->count())->toBe(4)
        ->and(Opportunity::where('workspace_id', $workspace->id)->count())->toBe(4)
        ->and(Task::where('workspace_id', $workspace->id)->count())->toBe(4)
        ->and(Note::where('workspace_id', $workspace->id)->count())->toBe(5);
})->with([
    'sales' => OnboardingUseCase::Sales,
    'recruiting' => OnboardingUseCase::Recruiting,
    'marketing' => OnboardingUseCase::Marketing,
    'customer_success' => OnboardingUseCase::CustomerSuccess,
    'fundraising' => OnboardingUseCase::Fundraising,
    'investing' => OnboardingUseCase::Investing,
    'other' => OnboardingUseCase::Other,
]);

it('generates a fallback handle for names that transliterate to nothing', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $state = livewire(CreateWorkspace::class)
        ->fillForm(['name' => '株式会社テスト'])
        ->get('data');

    expect($state['slug'] ?? null)->toBeString()
        ->not->toBe('')
        ->toMatch(Workspace::SLUG_REGEX);
});

it('assigns seeded demo tasks to the workspace owner so the dashboard is not empty', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'Assigned Tasks Workspace'], [
        'onboarding_use_case' => OnboardingUseCase::Sales->value,
        'onboarding_context' => ['outbound'],
    ]);

    $workspace = $user->fresh()->personalWorkspace();

    $tasks = Task::where('workspace_id', $workspace->id)->get();

    expect($tasks)->not->toBeEmpty();

    $tasks->each(function (Task $task) use ($user): void {
        expect($task->assignees()->whereKey($user->getKey())->exists())->toBeTrue();
    });
});

it('creates the stage preset for the chosen use case', function (OnboardingUseCase $useCase, array $expectedStages): void {
    $user = User::factory()->create();

    $useCaseInput = ['onboarding_use_case' => $useCase->value];
    $context = array_key_first($useCase->getSubOptions());

    if ($context !== null) {
        $useCaseInput['onboarding_context'] = [$context];
    }

    onboardWorkspace($user, ['name' => "Preset {$useCase->value}"], $useCaseInput);

    $workspace = $user->fresh()->personalWorkspace();

    $stageField = CustomAttribute::withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->forEntity(Opportunity::class)
        ->where('code', 'stage')
        ->sole();

    $stages = $stageField->options()->withoutGlobalScopes()->orderBy('id')->pluck('name')->all();

    expect($stages)->toBe($expectedStages);
})->with([
    'sales keeps the default list' => [OnboardingUseCase::Sales, ['Prospecting', 'Qualification', 'Needs Analysis', 'Value Proposition', 'Id. Decision Makers', 'Perception Analysis', 'Proposal/Price Quote', 'Negotiation/Review', 'Closed Won', 'Closed Lost']],
    'marketing shares the sales list' => [OnboardingUseCase::Marketing, ['Prospecting', 'Qualification', 'Needs Analysis', 'Value Proposition', 'Id. Decision Makers', 'Perception Analysis', 'Proposal/Price Quote', 'Negotiation/Review', 'Closed Won', 'Closed Lost']],
    'other shares the sales list' => [OnboardingUseCase::Other, ['Prospecting', 'Qualification', 'Needs Analysis', 'Value Proposition', 'Id. Decision Makers', 'Perception Analysis', 'Proposal/Price Quote', 'Negotiation/Review', 'Closed Won', 'Closed Lost']],
    'customer success' => [OnboardingUseCase::CustomerSuccess, ['Onboarding', 'Active', 'Renewal due', 'At risk', 'Renewed', 'Churned']],
    'recruiting' => [OnboardingUseCase::Recruiting, ['Sourced', 'Applied', 'Screen', 'Interview', 'Offer', 'Hired', 'Declined']],
    'fundraising' => [OnboardingUseCase::Fundraising, ['Target', 'Intro', 'First meeting', 'Partner meeting', 'Term sheet', 'Closed', 'Passed']],
    'investing shares the fundraising list' => [OnboardingUseCase::Investing, ['Target', 'Intro', 'First meeting', 'Partner meeting', 'Term sheet', 'Closed', 'Passed']],
]);

it('marks the won and lost stages of each preset', function (OnboardingUseCase $useCase, string $won, string $lost): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => "Categorised {$useCase->value}"], [
        'onboarding_use_case' => $useCase->value,
        'onboarding_context' => [array_key_first($useCase->getSubOptions())],
    ]);

    $stageField = CustomAttribute::withoutGlobalScopes()
        ->where('tenant_id', $user->fresh()->personalWorkspace()->id)
        ->forEntity(Opportunity::class)
        ->where('code', 'stage')
        ->sole();

    expect($stageField->optionsInCategory(OptionCategory::Completed)->pluck('name')->all())->toBe([$won])
        ->and($stageField->optionsInCategory(OptionCategory::Cancelled)->pluck('name')->all())->toBe([$lost])
        ->and($stageField->optionsInCategory(OptionCategory::Unstarted))->toHaveCount(1);
})->with([
    'customer success' => [OnboardingUseCase::CustomerSuccess, 'Renewed', 'Churned'],
    'recruiting' => [OnboardingUseCase::Recruiting, 'Hired', 'Declined'],
    'fundraising' => [OnboardingUseCase::Fundraising, 'Closed', 'Passed'],
]);

it('colours the preset stages', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'Coloured Hiring'], [
        'onboarding_use_case' => OnboardingUseCase::Recruiting->value,
        'onboarding_context' => ['sourcing'],
    ]);

    $workspace = $user->fresh()->personalWorkspace();

    $stageField = CustomAttribute::withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->forEntity(Opportunity::class)
        ->where('code', 'stage')
        ->sole();

    $hired = $stageField->options()->withoutGlobalScopes()->where('name', 'Hired')->sole();

    expect($hired->settings->color)->toBe(OptionColor::Green->value);
});

it('gives the default options the colours their field defines', function (): void {
    $workspace = Workspace::factory()->create(['personal_workspace' => false]);

    $priority = CustomAttribute::withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->forEntity(Task::class)
        ->where('code', TaskField::PRIORITY->value)
        ->sole();

    $colours = $priority->options()
        ->withoutGlobalScopes()
        ->orderBy('sort_order')
        ->get()
        ->mapWithKeys(fn (CustomAttributeOption $option): array => [$option->name => $option->settings->color])
        ->all();

    expect($colours)->toBe(TaskField::PRIORITY->getOptionColors());
});

it('seeds the default fields and their options in two queries', function (): void {
    DB::enableQueryLog();

    Workspace::factory()->create(['personal_workspace' => false]);

    $customAttributeQueries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => str_contains($sql, '"custom_attributes"') || str_contains($sql, '"custom_attribute_options"'));

    expect($customAttributeQueries)->toHaveCount(2);
});

it('writes nothing to the activity log when it seeds the default fields', function (): void {
    $workspace = Workspace::factory()->create(['personal_workspace' => false]);

    expect(CustomAttribute::withoutGlobalScopes()->where('tenant_id', $workspace->id)->count())->toBe(15)
        ->and(Activity::query()->whereIn('subject_type', [
            (new CustomAttribute)->getMorphClass(),
            (new CustomAttributeOption)->getMorphClass(),
        ])->count())->toBe(0);
});

it('writes nothing to the activity log when it applies a stage preset', function (): void {
    $workspace = onboardWorkspace(
        User::factory()->create(),
        ['name' => 'Quiet Hiring'],
        ['onboarding_use_case' => OnboardingUseCase::Recruiting->value, 'onboarding_context' => ['sourcing']],
    );

    $stageField = CustomAttribute::withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->forEntity(Opportunity::class)
        ->where('code', 'stage')
        ->sole();

    expect($stageField->options()->withoutGlobalScopes()->orderBy('sort_order')->pluck('name')->all())->toBe(array_keys(OnboardingUseCase::Recruiting->stagePreset()))
        ->and(Activity::query()->whereIn('subject_type', [
            (new CustomAttribute)->getMorphClass(),
            (new CustomAttributeOption)->getMorphClass(),
        ])->count())->toBe(0);
});

it('seeds customer success demo data for the customer success use case', function (): void {
    $user = User::factory()->create();

    onboardWorkspace($user, ['name' => 'Success Workspace'], [
        'onboarding_use_case' => OnboardingUseCase::CustomerSuccess->value,
        'onboarding_context' => ['high_touch'],
    ]);

    $workspace = $user->fresh()->personalWorkspace();

    $companies = Company::where('workspace_id', $workspace->id)->pluck('name')->sort()->values();

    expect($companies)->toHaveCount(4)
        ->and($companies->all())->toBe(['Calendly', 'Intercom', 'Loom', 'Zapier']);
});

it('seeds every demo opportunity at a stage that exists in the preset', function (OnboardingUseCase $useCase): void {
    $user = User::factory()->create();

    $useCaseInput = ['onboarding_use_case' => $useCase->value];
    $context = array_key_first($useCase->getSubOptions());

    if ($context !== null) {
        $useCaseInput['onboarding_context'] = [$context];
    }

    onboardWorkspace($user, ['name' => "Stages {$useCase->value}"], $useCaseInput);

    $workspace = $user->fresh()->personalWorkspace();

    $stageField = CustomAttribute::withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->forEntity(Opportunity::class)
        ->where('code', 'stage')
        ->sole();

    $optionIds = $stageField->options()->withoutGlobalScopes()->pluck('id');

    $stageValues = CustomAttributeValue::withoutGlobalScopes()
        ->where('custom_attribute_id', $stageField->id)
        ->pluck($stageField->getValueColumn());

    expect($stageValues)->toHaveCount(4)
        ->and($stageValues->every(fn (mixed $value): bool => $optionIds->contains($value)))->toBeTrue();
})->with([
    'sales' => OnboardingUseCase::Sales,
    'recruiting' => OnboardingUseCase::Recruiting,
    'marketing' => OnboardingUseCase::Marketing,
    'customer_success' => OnboardingUseCase::CustomerSuccess,
    'fundraising' => OnboardingUseCase::Fundraising,
    'investing' => OnboardingUseCase::Investing,
    'other' => OnboardingUseCase::Other,
]);

it('categorises every seeded status and stage option', function (): void {
    $workspace = Workspace::factory()->create(['personal_workspace' => false]);

    $categories = fn (string $modelClass, string $code): array => CustomAttribute::withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->forEntity($modelClass)
        ->where('code', $code)
        ->sole()
        ->options()
        ->withoutGlobalScopes()
        ->orderBy('sort_order')
        ->get()
        ->mapWithKeys(fn (CustomAttributeOption $option): array => [$option->name => $option->settings->category])
        ->all();

    expect($categories(Task::class, TaskField::STATUS->value))->toBe([
        'To do' => OptionCategory::Unstarted,
        'In progress' => OptionCategory::Started,
        'Done' => OptionCategory::Completed,
    ])
        ->and($categories(Task::class, TaskField::PRIORITY->value))->toBe([
            'Low' => null,
            'Medium' => null,
            'High' => null,
        ])
        ->and($categories(Opportunity::class, OpportunityField::STAGE->value))->toBe([
            'Prospecting' => OptionCategory::Unstarted,
            'Qualification' => OptionCategory::Started,
            'Needs Analysis' => OptionCategory::Started,
            'Value Proposition' => OptionCategory::Started,
            'Id. Decision Makers' => OptionCategory::Started,
            'Perception Analysis' => OptionCategory::Started,
            'Proposal/Price Quote' => OptionCategory::Started,
            'Negotiation/Review' => OptionCategory::Started,
            'Closed Won' => OptionCategory::Completed,
            'Closed Lost' => OptionCategory::Cancelled,
        ]);
});

it('keeps the seeded option colours alongside the category', function (): void {
    $workspace = Workspace::factory()->create(['personal_workspace' => false]);

    $status = CustomAttribute::withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->forEntity(Task::class)
        ->where('code', TaskField::STATUS->value)
        ->sole();

    $done = $status->optionsInCategory(OptionCategory::Completed)->sole();

    expect($done->name)->toBe('Done')
        ->and($done->settings->color)->toBe(OptionColor::Green->value);
});
