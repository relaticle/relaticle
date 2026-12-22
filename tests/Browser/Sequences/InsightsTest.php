<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\SequenceReportQuery;

pest()->group('webkit');

mutates(SequenceReportQuery::class, Recipients::class);

beforeEach(function (): void {
    $this->withVite();
    $this->travelTo('2027-01-04 09:00:00');
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    resolve(CurrentWorkspace::class)->set($workspace);
    Filament::setTenant($workspace);
    $this->path = "/app/$workspace->slug";
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal calls', 'steps' => [
        ['id' => (string) Str::ulid(), 'kind' => 'call', 'title' => 'First call'],
        ['id' => (string) Str::ulid(), 'kind' => 'call', 'title' => 'Second call', 'gap' => 2],
    ]], 0);
    resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 2, true);
    $this->progress = "$this->path/sequences/{$this->sequence->id}";
    $this->command = function (People $person, array $change): void {
        $row = Enrollment::query()->where('target_id', $person->id)->sole();
        $result = resolve(HandleSequence::class)->execute($this->user, SequenceOperation::COMMAND, ['records' => [[
            'enrollment_id' => $row->id, 'step_id' => $row->run()->value('step_id'), 'revision' => DB::table('sequence_run_events')->where('run_id', $row->run_id)->count(),
            'request_id' => (string) Str::ulid(), ...$change,
        ]]])['data'][0];
        expect($result)->not->toHaveKey('error');
    };
    $this->work = function (): void {
        [$this->done, $this->open, $this->away] = array_map(
            fn (string $name): People => People::factory()->for($this->user->currentWorkspace)->create(['name' => $name]),
            ['Dana Done', 'Omar Open', 'Ava Away'],
        );
        foreach ([$this->done, $this->open, $this->away] as $person) {
            livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])->call('start')->assertHasNoErrors();
        }
        $this->artisan('sequences:run-due')->assertSuccessful();
        ($this->command)($this->done, ['command' => 'no_answer', 'at' => '2027-01-04T09:00:00Z']);
        ($this->command)($this->open, ['command' => 'no_answer', 'at' => '2027-01-04T09:00:00Z']);
        ($this->command)($this->away, ['command' => 'paused', 'reason' => 'On holiday']);
        $this->travelTo('2027-01-06 10:00:00');
        $this->artisan('sequences:run-due')->assertSuccessful();
        ($this->command)($this->done, ['command' => 'no_answer', 'at' => '2027-01-06T10:00:00Z']);
        $this->ids = Enrollment::query()->pluck('id', 'target_id');
    };
});

it('opens a total as the runs behind it and restores the filter and the run after a reload', function (): void {
    ($this->work)();
    $both = trans_choice('sequences::report.in_runs', 2, ['events' => 3]);

    $page = visitAs($this->user, "$this->progress?tab=recipients", 1440, 900)
        ->assertSeeIn('[data-total=finished]', '1')->assertSeeIn('[data-total=active]', '1')->assertSeeIn('[data-total=paused]', '1')
        ->assertSeeIn('[data-total=waiting]', '0')->assertSeeIn('[data-insights]', '3')
        ->assertSeeIn('[data-insights-runs]', trans_choice('sequences::report.total', 3, ['count' => 3]))
        ->click('[data-total=paused]')->assertQueryStringHas('status', 'paused')
        ->assertSeeIn('[data-insights-runs]', trans_choice('sequences::report.opened', 3, ['opened' => 1, 'count' => 3]))
        ->assertVisible("[data-target='{$this->away->id}']")->assertMissing("[data-target='{$this->done->id}']")
        ->assertSeeIn('[data-active-filter=paused]', __('sequences::progress.paused'))->assertSeeIn('[data-timeline]', 'Ava Away')
        ->click('[data-clear-filter]')->assertQueryStringMissing('status')->assertVisible("[data-target='{$this->done->id}']")
        ->click('[data-insights-toggle]')->assertSeeIn('[data-total=calls_not_reached]', $both)->assertSeeIn('[data-total=calls_reached]', '0')
        ->click('[data-total=calls_not_reached]')->assertQueryStringHas('outcome', 'calls_not_reached')
        ->assertVisible('[data-active-filter=calls_not_reached]')->assertSeeIn('[data-total=calls_not_reached]', $both)
        ->assertVisible("[data-target='{$this->done->id}']")->assertVisible("[data-target='{$this->open->id}']")->assertMissing("[data-target='{$this->away->id}']")
        ->click("[data-target='{$this->open->id}']")->assertSeeIn('[data-timeline]', 'Omar Open')->assertQueryStringHas('enrollment', $this->ids[$this->open->id])
        ->refresh()->assertSeeIn('[data-timeline]', 'Omar Open')->assertQueryStringHas('outcome', 'calls_not_reached')
        ->assertVisible('[data-active-filter=calls_not_reached]')->assertSeeIn('[data-total=calls_not_reached]', $both)->assertMissing("[data-target='{$this->away->id}']")
        ->click("[data-target='{$this->done->id}']")->assertSeeIn('[data-run-exit]', __('sequences::report.exit.completed'))
        ->assertNoJavaScriptErrors();

    $page->keys('[data-clear-filter]', 'Enter')->assertMissing('[data-active-filter]')->assertFocused("[data-target='{$this->done->id}']")
        ->keys('[data-total=finished]', 'Enter')->assertQueryStringHas('status', 'finished')
        ->assertFocused('[data-total=finished]')->assertAttribute('[data-total=finished]', 'aria-pressed', 'true')
        ->keys("[data-target='{$this->done->id}']", 'Enter')->assertSeeIn('[data-timeline]', 'Dana Done')
        ->keys('[data-total=finished]', 'Enter')->assertQueryStringMissing('status')->assertVisible("[data-target='{$this->away->id}']")
        ->assertNoJavaScriptErrors();
});

it('names each set filter in a chip that changes or removes it and keeps focus on that filter', function (): void {
    ($this->work)();
    $member = User::factory()->create(['name' => 'Mia Member', 'current_workspace_id' => $this->user->currentWorkspace->id]);
    $this->user->currentWorkspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    Enrollment::query()->where('target_id', $this->away->id)->update(['owner_id' => $member->id]);
    $parts = fn (string $label, string $value): array => [$label, __('sequences::sequences.is'), $value];
    $read = fn (string $property): string => "[...document.querySelector('[data-$property-filter]').closest('.fi-filter-chip').querySelectorAll('.fi-filter-field, .fi-filter-cond, .fi-filter-val')].map((part) => part.textContent.trim())";

    visitAs($this->user, "$this->progress?tab=recipients", 1440, 900)
        ->assertPresent('[data-status-filter].fi-filter-ghost')->assertPresent('[data-owner-filter].fi-filter-ghost')->assertMissing('[data-clear-status]')
        ->keys('[data-status-filter]', 'Enter')->keys('[data-status-panel] [data-status=paused]', 'Enter')->assertQueryStringHas('status', 'paused')
        ->assertScript($read('status'), $parts(__('sequences::sequences.status'), __('sequences::progress.paused')))
        ->assertCount('[data-status-filter]', 1)->assertFocused('[data-status-filter]')->assertSeeIn('[data-total=paused]', '1')
        ->click('[data-status-filter]')->click('[data-status-panel] [data-status=finished]')->assertQueryStringHas('status', 'finished')
        ->assertScript($read('status'), $parts(__('sequences::sequences.status'), __('sequences::progress.finished')))
        ->keys('[data-clear-status]', 'Enter')->assertQueryStringMissing('status')->assertMissing('[data-active-filter]')
        ->assertFocused('[data-status-filter]')->assertPresent('[data-status-filter].fi-filter-ghost')
        ->click('[data-owner-filter]')->click("[data-owner-choice='$member->id']")->assertQueryStringHas('owner', $member->id)
        ->assertScript($read('owner'), $parts(__('sequences::report.owner'), 'Mia Member'))->assertMissing("[data-target='{$this->done->id}']")
        ->keys('[data-clear-owner]', 'Enter')->assertQueryStringMissing('owner')->assertFocused('[data-owner-filter]')
        ->click('[data-insights-toggle]')->click('[data-total=calls_not_reached]')->assertQueryStringHas('outcome', 'calls_not_reached')
        ->assertScript($read('outcome'), $parts(__('sequences::report.outcome'), __('sequences::report.event.calls_not_reached')))
        ->keys('[data-clear-outcome]', 'Enter')->assertQueryStringMissing('outcome')->assertMissing('[data-active-filter]')
        ->assertScript('document.querySelector("[x-ref=list]").contains(document.activeElement)')
        ->assertNoJavaScriptErrors();
});

it('restores a shared link on a phone as the run first, with a way back to the filtered list', function (): void {
    ($this->work)();
    $link = "$this->progress?".http_build_query(['enrollment' => $this->ids[$this->open->id], 'outcome' => 'calls_not_reached']);

    visitAs($this->user, $link, 390, 844)
        ->assertSeeIn('[data-timeline]', 'Omar Open')->assertVisible('[data-back-recipients]')
        ->assertScript('document.documentElement.scrollWidth', 390)
        ->click('[data-back-recipients]')->assertVisible('[data-active-filter=calls_not_reached]')
        ->assertVisible("[data-target='{$this->done->id}']")->assertMissing("[data-target='{$this->away->id}']")
        ->assertScript('document.documentElement.scrollWidth', 390)
        ->refresh()->assertSeeIn('[data-timeline]', 'Omar Open')->assertQueryStringHas('outcome', 'calls_not_reached')
        ->navigate("$this->path/people/{$this->open->id}")
        ->assertScript('Alpine.$data(document.querySelector(".fi-tabs")).isLoadingBadges', false)->click('[data-run-link]')
        ->assertQueryStringHas('enrollment', $this->ids[$this->open->id])->assertSeeIn('[data-timeline]', 'Omar Open')->assertVisible('[data-back-recipients]')
        ->assertNoJavaScriptErrors();
});

it('keeps recipients reachable with outcomes open on a short phone', function (): void {
    ($this->work)();

    visitAs($this->user, "$this->progress?tab=recipients&status=active", 320, 568)
        ->click('[data-insights-toggle]')->assertVisible('[data-insights-outcomes]')
        ->assertScript(<<<'JS'
            ['button[data-target]', '[data-insights-outcomes] button'].every(selector => {
                const row = document.querySelector(selector);
                const box = row.getBoundingClientRect();
                return row.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2));
            })
            JS)
        ->click('[data-total=calls_not_reached]')->assertVisible('[data-active-filter=calls_not_reached]')
        ->click("[data-target='{$this->open->id}']")->assertSeeIn('[data-timeline]', 'Omar Open')
        ->assertNoJavaScriptErrors();
});

it('shows a new sequence one empty state and no totals to open', function (): void {
    visitAs($this->user, "$this->progress?tab=recipients&status=successful", 1440, 900)
        ->assertSeeIn('[data-no-enrollments]', __('sequences::progress.empty_heading'))->assertMissing('[data-search-recipients]')->assertMissing('[data-total]')
        ->assertQueryStringMissing('status')->assertNoJavaScriptErrors();
});
