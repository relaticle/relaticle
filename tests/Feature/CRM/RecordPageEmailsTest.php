<?php

declare(strict_types=1);

use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Presenters\RecordPageDetails;
use App\Web\Records\Presenters\RecordTabs;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Data\VisibleCommunicationIntelligence;
use Relaticle\EmailIntegration\Enums\ConnectionStrength;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

mutates(
    RecordPageController::class,
    RecordTabs::class,
    RecordPageDetails::class,
    EmailVisibilityService::class,
    VisibleCommunicationIntelligence::class,
    ConnectionStrength::class,
);

beforeEach(function (): void {
    Feature::define(EmailIntegration::class, true);
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

function recordPageUrl(Company|Opportunity|People $record): string
{
    return route('app.'.$record->getTable().'.view', ['workspace' => test()->workspace, 'record' => $record]);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function attachRecordEmail(User $user, Workspace $workspace, Company|Opportunity|People $record, array $overrides = []): Email
{
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
    ]));

    $email = Email::factory()->create(array_merge([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'connected_account_id' => $account->getKey(),
    ], $overrides));

    $record->emails()->attach($email->getKey());

    return $email;
}

function recordPageEmailBadge(Company|Opportunity|People $record): ?string
{
    $badges = null;

    $read = function (Collection $late) use (&$badges): bool {
        $badges = $late->values()->all();

        return true;
    };

    test()->get(recordPageUrl($record))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->loadDeferredProps('badges', fn (AssertableInertia $loaded): AssertableInertia => $loaded->where('lateBadges', $read)));

    expect($badges)->toHaveCount(1);

    return $badges[0];
}

dataset('record pages with emails', [
    'company' => fn (): Company => Company::factory()->for(test()->workspace)->create(['email_count' => 99]),
    'person' => fn (): People => People::factory()->for(test()->workspace)->create(['email_count' => 99]),
    'opportunity' => fn (): Opportunity => Opportunity::factory()->for(test()->workspace)->create(['email_count' => 99]),
]);

it('hides the emails and meetings tabs on the page of a :dataset when email integration is off', function (Company|Opportunity|People $record): void {
    Feature::define(EmailIntegration::class, false);

    $tabs = collect($this->get(recordPageUrl($record))->assertOk()->inertiaProps('tabs'))->pluck('label')->all();

    expect($tabs)->not->toContain('Emails')
        ->and($tabs)->not->toContain('Meetings');
})->with('record pages with emails');

it('badges the emails tab with the visible count for the :dataset', function (Company|Opportunity|People $record): void {
    attachRecordEmail($this->user, $this->workspace, $record);
    attachRecordEmail($this->user, $this->workspace, $record);

    expect(recordPageEmailBadge($record))->toBe('2');
})->with('record pages with emails');

it('hides the emails tab badge when the :dataset has no visible mail', function (Company|Opportunity|People $record): void {
    expect(recordPageEmailBadge($record))->toBeNull();
})->with('record pages with emails');

it('does not badge private mail of a colleague or emails linked to another :dataset', function (Company|Opportunity|People $record): void {
    $other = $record->replicate(['email_count']);
    $other->save();

    attachRecordEmail($this->user, $this->workspace, $record);

    $colleague = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($colleague, ['role' => 'member']);

    attachRecordEmail($colleague, $this->workspace, $record, [
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'is_internal' => false,
    ]);
    attachRecordEmail($this->user, $this->workspace, $other);

    expect(recordPageEmailBadge($record))->toBe('1');
})->with('record pages with emails');

it('shows the communication of a person scoped to the mail the member may see, counting the emails once', function (): void {
    $person = People::factory()->for($this->workspace)->create([
        'email_count' => 99,
        'inbound_email_count' => 50,
        'outbound_email_count' => 49,
    ]);

    attachRecordEmail($this->user, $this->workspace, $person);

    $colleague = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($colleague, ['role' => 'member']);

    attachRecordEmail($colleague, $this->workspace, $person, [
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'is_internal' => false,
    ]);

    $communication = null;
    $read = function (Collection $lines) use (&$communication): bool {
        $communication = $lines->keyBy('name');

        return true;
    };
    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get(recordPageUrl($person))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->reloadOnly('communication', fn (AssertableInertia $reload): AssertableInertia => $reload->where('communication', $read)));

    $emailCountAggregates = collect(DB::getQueryLog())
        ->filter(fn (array $query): bool => str_contains((string) $query['query'], 'as email_count'))
        ->count();
    DB::disableQueryLog();

    expect($communication)->toBeInstanceOf(Collection::class)
        ->and($communication->keys()->all())->toContain('last_interaction', 'last_email', 'next_calendar', 'connection_strength', 'strongest_connection')
        ->and($communication->keys()->all())->not->toContain('total_emails')
        ->and($communication['connection_strength']['cell']['badges'][0]['label'])->toBe(ConnectionStrength::Weak->getLabel())
        ->and($communication['strongest_connection']['cell']['text'])->toBe($this->user->name)
        ->and($emailCountAggregates)->toBe(1);
});

it('leaves the communication of a person unloaded until it is asked for', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    attachRecordEmail($this->user, $this->workspace, $person);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get(recordPageUrl($person))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->missing('communication')
        ->where('strings.communication', __('filament/communication-intelligence.heading')));

    $emailCountAggregates = collect(DB::getQueryLog())
        ->filter(fn (array $query): bool => str_contains((string) $query['query'], 'as email_count'))
        ->count();
    DB::disableQueryLog();

    expect($emailCountAggregates)->toBe(0);
});
