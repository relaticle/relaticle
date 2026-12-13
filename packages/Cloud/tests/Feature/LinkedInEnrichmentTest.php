<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Cloud\Enrichment\Filament\EnrichPersonAction;
use Relaticle\Cloud\Enrichment\LinkedInReview;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(EnrichPersonAction::class);

beforeEach(function (): void {
    Http::fake();
    Storage::fake('local');
    config(['cache.stores.redis' => ['driver' => 'array']]);
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    config(['hq.workspace_id' => $this->workspace->getKey(), 'hq.linkedin_simulation' => true]);
    $this->person = People::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Nora Reyes',
        'custom_attributes' => ['emails' => ['nora@example.test'], 'job_title' => 'Director'],
    ]);
    $this->usage = 'linkedin:'.$this->workspace->id.':'.now('UTC')->format('Y-m');
});

afterEach(function (): void {
    Http::assertNothingSent();
});

function enrichPerson(bool $embedded = false): TestAction
{
    return TestAction::make('enrich')->schemaComponent($embedded ? 'previewActions' : 'quickActions', schema: $embedded ? 'content' : 'infolist');
}

function approvedProfile(array $responses, array $overrides = []): void
{
    Storage::disk('local')->put('private/linkedin-simulation.json', json_encode([
        test()->workspace->id => [test()->person->id => [
            'participant' => 'volunteer-1', 'evidence' => 'submission-1', 'purpose' => 'linkedin',
            'expires' => now()->addDay()->timestamp,
            'email' => hash_hmac('sha256', 'nora@example.test', config('app.key')),
            'name' => hash_hmac('sha256', 'Nora Reyes', config('app.key')),
            'responses' => $responses,
            ...$overrides,
        ]],
    ], JSON_THROW_ON_ERROR));
}

it('only saves the selected profile after review and keeps other attributes', function (): void {
    approvedProfile(['lite' => ['url' => 'https://linkedin.com/in/NORA/?trk=email', 'name' => 'Nora Reyes', 'title' => 'Founder']]);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])
        ->mountAction(enrichPerson())
        ->assertMountedActionModalSee('nora@example.test');
    expect(Cache::store('database')->get($this->usage))->toBeNull();
    $page->callMountedAction()->assertMountedActionModalSeeHtml('https://www.linkedin.com/in/nora')->assertMountedActionModalSee('Founder');
    $link = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
    expect($this->person->refresh()->load('customAttributeValues.customAttribute')->getCustomAttributeValue($link))->toBeEmpty();
    $page->fillForm(['candidate' => '0'])->callMountedAction()->assertHasNoActionErrors();
    $title = $this->person->customAttributes()->where('code', 'job_title')->firstOrFail();
    expect($this->person->refresh()->load('customAttributeValues.customAttribute')->getCustomAttributeValue($link))->toBe(['https://www.linkedin.com/in/nora'])
        ->and($this->person->getCustomAttributeValue($title))->toBe('Director')
        ->and(Cache::store('database')->get($this->usage))->toBe(1);
});

it('expires an abandoned review without leaving candidate details in the database cache', function (): void {
    approvedProfile(['lite' => ['url' => 'https://linkedin.com/in/abandoned-profile']]);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSeeHtml('https://www.linkedin.com/in/abandoned-profile');

    $this->travel(10)->minutes();

    expect(DB::table('cache')->where('value', 'like', '%abandoned-profile%')->exists())->toBeFalse();
    $page->callMountedAction()->assertNotified(__('cloud::enrichment.expired'));
});

it('shows a local portrait only for its matching suggestion and never loads a remote photo', function (): void {
    $profile = 'https://www.linkedin.com/in/nora';
    $other = 'https://www.linkedin.com/in/other';
    $photo = UploadedFile::fake()->image('portrait.jpg', 64, 64)->getContent();
    Storage::disk('local')->put('private/linkedin-simulation/'.hash('sha256', $profile).'.jpg', $photo);
    approvedProfile([
        'lite' => null, 'standard' => null, 'search' => [$profile, $other],
        $profile => ['url' => $profile, 'name' => 'Nora Reyes'],
        $other => ['url' => $other, 'name' => 'Nora R.', 'photo' => 'https://photos.example.test/other.jpg'],
    ]);

    $html = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->getMountedActionModalHtml();

    $src = 'data:image/jpeg;base64,'.base64_encode($photo);
    expect($html)->toContain($src, 'Nora R.')->not->toContain('photos.example.test');
    expect(substr_count($html, $src))->toBe(1);
    expect(strpos($html, $src))->toBeLessThan(strpos($html, $profile));
});

it('offers enrichment on both surfaces but blocks an unapproved email', function (bool $embedded): void {
    livewire(ViewPeople::class, ['record' => $this->person->id, 'isEmbedded' => $embedded])
        ->assertSeeHtml("mountAction('enrich'")
        ->assertActionVisible(enrichPerson($embedded))
        ->mountAction(enrichPerson($embedded))
        ->assertMountedActionModalSee(__('cloud::enrichment.restricted'));
})->with([false, true]);

it('hides the action outside the configured pilot and for a populated link', function (): void {
    $view = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id]);
    foreach ([null, 'another-workspace'] as $id) {
        config(['hq.workspace_id' => $id]);
        $view()->assertActionDoesNotExist(enrichPerson());
    }

    config(['hq.workspace_id' => $this->workspace->id, 'hq.linkedin_simulation' => false]);
    $view()->assertActionDoesNotExist(enrichPerson());
    config(['hq.linkedin_simulation' => true]);
    $this->person->update(['custom_attributes' => ['linkedin' => ['https://www.linkedin.com/in/manual']]]);
    $view()->assertActionDoesNotExist(enrichPerson());
});

it('keeps the lookup away from viewers', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire(ViewPeople::class, ['record' => $this->person->id])->assertActionDoesNotExist(enrichPerson());
});

it('rechecks the editor’s current membership before starting a lookup', function (): void {
    $editor = User::factory()->create();
    $this->workspace->users()->attach($editor, ['role' => WorkspaceRole::Member->value]);
    $editor->switchWorkspace($this->workspace);
    $this->actingAs($editor);
    approvedProfile(['lite' => ['url' => 'https://linkedin.com/in/nora']]);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee('nora@example.test');
    $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);
    $page->callMountedAction();

    expect(Cache::store('database')->get($this->usage))->toBeNull();
});

it('ranks both searches by employer and name, keeps tied results in order and saves an alternative', function (): void {
    $companyUrl = 'https://www.linkedin.com/company/birch';
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['linkedin' => [$companyUrl]],
    ]);
    $this->person->company()->associate($company)->save();
    $base = 'https://www.linkedin.com/in/';
    approvedProfile([
        'lite' => null, 'standard' => null,
        'search' => [$base.'first', $base.'second', $base.'last', $base.'ignored'],
        'filtered' => [$base.'filtered'],
        $base.'filtered' => ['url' => $base.'filtered', 'name' => 'Nora Reyes', 'title' => 'Analyst'],
        $base.'first' => ['url' => $base.'first', 'name' => 'Nora Reyes', 'title' => 'Designer'],
        $base.'second' => ['url' => $base.'second', 'name' => 'Nóra Reyes', 'past_companies' => [['url' => $companyUrl, 'name' => 'Birch Works']]],
        $base.'last' => ['url' => $base.'last', 'name' => 'Ella Reyes'],
    ], ['company' => hash_hmac('sha256', $companyUrl, config('app.key'))]);

    $page = livewire(ViewPeople::class, ['record' => $this->person->id, 'isEmbedded' => true])
        ->mountAction(enrichPerson(true))->assertMountedActionModalSee($companyUrl)
        ->callMountedAction()->assertMountedActionModalSee('Previously worked at Birch Works.');
    $html = $page->getMountedActionModalHtml();
    expect($html)->toContain($base.'filtered', $base.'first', $base.'second')->not->toContain($base.'last');
    expect(strpos($html, $base.'second'))->toBeLessThan(strpos($html, $base.'filtered'));
    expect(strpos($html, $base.'filtered'))->toBeLessThan(strpos($html, $base.'first'));
    $page->callMountedAction()->assertHasActionErrors(['candidate'])
        ->fillForm(['candidate' => '2'])->callMountedAction()->assertNotified(__('cloud::enrichment.saved'));
    $link = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
    expect($this->person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($link))->toBe([$base.'first'])
        ->and(Cache::store('database')->get($this->usage))->toBe(1);
});

it('stops on a miss, failure or restriction and counts only the dispatched attempt', function (array $responses, string $status): void {
    approvedProfile($responses);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('cloud::enrichment.'.$status));
    expect(Cache::store('database')->get($this->usage))->toBe(1);
})->with([
    'explicit misses' => [['lite' => null, 'standard' => null, 'search' => null], 'empty'],
    'provider error' => [['lite' => ['error' => 'timeout'], 'standard' => ['url' => 'https://linkedin.com/in/nora']], 'failed'],
    'malformed profile' => [['lite' => ['url' => 'https://www.linkedin.com/in/%2f']], 'failed'],
    'wrong host' => [['lite' => ['url' => 'https://linkedin.com.example.test/in/nora']], 'failed'],
    'opted out' => [['lite' => ['status' => 451]], 'restricted'],
]);

it('never sends an unapproved name to fallback after both email misses', function (): void {
    approvedProfile(['lite' => null, 'standard' => null], ['name' => null]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalDontSee('Nora Reyes')
        ->callMountedAction()->assertNotified(__('cloud::enrichment.empty'));
});

it('blocks the same opted-out address on a different record without charging again', function (): void {
    approvedProfile(['lite' => ['status' => 451]]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('cloud::enrichment.restricted'));

    $this->person = People::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['emails' => ['nora@example.test']],
    ]);
    approvedProfile(['lite' => ['url' => 'https://linkedin.com/in/nora']], ['participant' => 'volunteer-2']);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee(__('cloud::enrichment.restricted'));
    expect(Cache::store('database')->get($this->usage))->toBe(1);
});

it('blocks an opted-out candidate without withdrawing the participant', function (): void {
    $profile = 'https://www.linkedin.com/in/nora';
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    approvedProfile(['lite' => null, 'standard' => null, 'search' => [$profile], $profile => ['status' => 451]]);
    $open()->callMountedAction()->assertNotified(__('cloud::enrichment.restricted'));
    approvedProfile(['lite' => ['url' => 'https://linkedin.com/in/NORA?ref=email']]);
    $open()->callMountedAction()->assertNotified(__('cloud::enrichment.restricted'));
    approvedProfile(['lite' => ['url' => 'https://linkedin.com/in/nora-reyes']]);
    $open()->callMountedAction()->assertMountedActionModalSeeHtml($profile.'-reyes');
});

it('blocks a shared inbox even if it appears on the approval list', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['sales@example.test']]]);
    approvedProfile([], ['email' => hash_hmac('sha256', 'sales@example.test', config('app.key'))]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee(__('cloud::enrichment.restricted'));
    expect(Cache::store('database')->get($this->usage))->toBeNull();
});

it('does not save a stale review or spend another lookup', function (string $change): void {
    approvedProfile(['lite' => null, 'standard' => ['url' => 'https://linkedin.com/in/nora', 'name' => 'Ella Reyes']]);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('cloud::enrichment.evidence.name_conflict'))
        ->fillForm(['candidate' => '0']);
    $manual = ['https://www.linkedin.com/in/manual'];
    match ($change) {
        'expired' => $this->travel(11)->minutes(),
        'revoked' => Storage::disk('local')->delete('private/linkedin-simulation.json'),
        'edited' => $this->person->update(['name' => 'Other Name']),
        'filled' => $this->person->update(['custom_attributes' => ['linkedin' => $manual]]),
        'superseded' => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson()),
    };
    $page->callMountedAction();
    if ($change !== 'filled') {
        $status = in_array($change, ['revoked', 'edited'], true) ? 'changed' : 'expired';
        $page->assertNotified(__('cloud::enrichment.'.$status));
    }

    $link = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
    expect($this->person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($link) ?? [])->toBe($change === 'filled' ? $manual : [])
        ->and(Cache::store('database')->get($this->usage))->toBe(1);
})->with(['expired', 'revoked', 'edited', 'filled', 'superseded']);

it('rejects a competing start, permits immediate retries and resets the allowance at UTC midnight', function (): void {
    $this->travelTo('2026-12-31 23:59:00 UTC');
    $key = 'linkedin:'.$this->workspace->id.':2026-12';
    Cache::store('database')->put($key, 498);
    approvedProfile(['lite' => ['url' => 'https://linkedin.com/in/nora']]);
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    LinkedInReview::lock($this->person)->get(fn (): Testable => $open()->assertMountedActionModalSee(__('cloud::enrichment.busy')));
    expect(Cache::store('database')->get($key))->toBe(498);
    foreach ([499, 500] as $used) {
        $page = $open()->callMountedAction();
        $id = $page->get('mountedActions.0.data.run');
        $page->callMountedAction(['dismiss' => true]);
        expect(LinkedInReview::get($this->user, $this->person, $id))->toBeNull()
            ->and(Cache::store('database')->get($key))->toBe($used);
    }
    $open()->assertMountedActionModalSee(__('cloud::enrichment.limit'));
    $this->travel(1)->minute();
    $open()->callMountedAction()->assertMountedActionModalSee(__('cloud::enrichment.save'));
    expect(Cache::store('database')->get('linkedin:'.$this->workspace->id.':2027-01'))->toBe(1);
});
