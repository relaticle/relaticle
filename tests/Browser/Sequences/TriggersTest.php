<?php

declare(strict_types=1);

use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\SwitchTrigger;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\StageOptionsQuery;

pest()->group('webkit');

mutates(SequenceEditor::class, Recipients::class);

beforeEach(function (): void {
    $this->withVite();
    $this->travelTo('2027-01-04 09:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $this->stage = (string) array_flip(resolve(StageOptionsQuery::class)->names($this->workspace))['Proposal/Price Quote'];
    $this->publish = function (?array $trigger): Sequence {
        $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Proposal follow-up', 'trigger' => $trigger, 'steps' => [
            ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Send the proposal'],
        ]], 0);
        resolve(PublishSequence::class)->execute($this->owner, $sequence, 1);

        return resolve(SetSequenceEnabled::class)->execute($this->owner, $sequence, 2, true);
    };
    $this->url = fn (Sequence $sequence, string $tab): string => "/app/{$this->workspace->slug}/sequences/$sequence->id?tab=$tab";
});

it('sets up a trigger in the editor, turns it on and starts by itself only after a confirmation', function (): void {
    $sequence = ($this->publish)(null);

    $page = visitAs($this->owner, ($this->url)($sequence, 'steps'), 1440, 900)
        ->assertSeeIn('[data-entry=none]', 'Enrolled by hand')->assertVisible('[data-entry-add]')
        ->click('[data-entry-add]')->assertVisible('[data-entry-rule]')->assertFocused('[data-entry-entity]')
        ->assertSeeIn('#entry-heading', 'When an opportunity’s Stage changes to …')->assertSee('Not saved: Choose a value for the trigger.')
        ->select('[data-entry-value]', $this->stage)->assertSeeIn('[data-entry-unpublished]', 'works after you publish')
        ->click('[data-publish]')->assertSeeIn('[data-entry=off]', 'Set up, off')
        ->keys('[data-entry-on]', 'Enter')->assertSeeIn('[data-entry=review]', 'On, proposes for review')->assertFocused('#entry-heading')
        ->click('[data-entry-edit]')->assertMissing('[data-entry-rule]')->assertSeeIn('[data-entry-summary]', 'Review before enrollment')
        ->keys('[data-entry-edit]', 'Enter')->assertVisible('[data-entry-automatic]')
        ->keys('[data-entry-automatic]', 'Enter')->assertFocused('[data-entry-confirm]')
        ->keys('[data-entry-confirm]', 'Escape')->assertFocused('[data-entry-automatic]');

    expect(DB::table('sequence_trigger_switches')->whereNotNull('automatic_by')->count())->toBe(0);

    $page->keys('[data-entry-automatic]', 'Enter')->keys('[data-entry-confirm]', 'Enter')
        ->assertSeeIn('[data-entry=automatic]', 'On, starts by itself')->assertFocused('#entry-heading')->assertSeeIn('[data-entry=automatic]', 'Set by Olivia Owner')
        ->click('[data-entry-off]')->assertSeeIn('[data-entry=off]', 'Turned off by Olivia Owner')->assertFocused('#entry-heading')
        ->assertScript('document.documentElement.scrollWidth', 1440)->assertNoJavaScriptErrors();

    expect(DB::table('sequence_trigger_switches')->sole())->toMatchObject(['entity' => 'opportunity', 'event' => 'changed', 'field' => 'stage', 'value' => $this->stage, 'off_by' => $this->owner->id]);
});

it('keeps focus on the changed part of a rule and never leaves a stale choice selected', function (): void {
    addCompanyRegionField($this->owner);
    $sequence = ($this->publish)([
        'entity' => 'opportunity', 'event' => 'changed', 'field' => 'stage', 'value' => $this->stage,
        'filter' => ['name' => ['$contains' => 'Northwind']],
    ]);

    $page = visitAs($this->owner, ($this->url)($sequence, 'steps'), 1440, 900)
        ->assertSeeIn('[data-entry-summary]', 'When an opportunity’s Stage changes to Proposal/Price Quote')->assertMissing('[data-entry-rule]')
        ->click('[data-entry-edit]')->assertValue('[data-entry-value]', $this->stage)
        ->assertSeeIn('[data-entry-filter]', 'contains')->assertSeeIn('[data-entry-filter]', 'Northwind')
        ->click('[data-entry-filter] [data-filter-more]')->click('[data-filter-remove]')->assertMissing('[data-filter-chip]')->assertFocused('[data-entry-filter] [data-filter-add]');
    $page->script('document.querySelector("[data-entry-event]").focus()');
    $page->select('[data-entry-event]', 'created')->assertMissing('[data-entry-field]')->assertFocused('[data-entry-event]')
        ->select('[data-entry-event]', 'changed')->assertVisible('[data-entry-field]')->assertFocused('[data-entry-event]');
    $page->script('document.querySelector("[data-entry-entity]").focus()');
    $page->select('[data-entry-entity]', 'company')->assertValue('[data-entry-field]', 'region')->assertValue('[data-entry-value]', '')
        ->assertSee('Not saved: Choose a value for the trigger.')
        ->assertFocused('[data-entry-entity]')->select('[data-entry-event]', 'created')->assertMissing('[data-entry-field]');

    $page->assertVisible('[data-save-state=saved]');
    resolve(SaveSequence::class)->execute($this->owner, $sequence, ['name' => 'Renamed elsewhere'] + $sequence->publishedVersion->definition->toArray(), $sequence->refresh()->revision);
    $page->select('[data-entry-event]', 'changed')->click('Discard my changes')->assertVisible('[data-entry-field]')
        ->assertValue('[data-entry-entity]', 'opportunity')->assertValue('[data-entry-event]', 'changed')
        ->assertValue('[data-entry-field]', 'stage')->assertValue('[data-entry-value]', $this->stage)->assertNoJavaScriptErrors();
});

it('builds an entry filter from chips on :dataset and publishes it', function (int $width, int $height, string $returnsTo): void {
    $sequence = ($this->publish)(['entity' => 'opportunity', 'event' => 'changed', 'field' => 'stage', 'value' => $this->stage]);

    $page = visitAs($this->owner, ($this->url)($sequence, 'steps'), $width, $height)->click('[data-entry-edit]')
        ->click('[data-entry-filter] [data-filter-add]')->fill('[data-filter-find]', 'name')->keys('[data-filter-find]', 'Enter');
    if ($width > 640) {
        $page->click('[data-condition=contains]');
    }
    $page->fill('[data-filter-value]', 'Northwind')->keys('[data-filter-value]', 'Enter')
        ->assertSeeIn('[data-entry-filter]', 'Northwind')->assertFocused($returnsTo)
        ->click('[data-publish]')->assertMissing('[data-publish]')->assertSeeIn('[data-entry-filter]', 'Northwind')
        ->assertScript('document.documentElement.scrollWidth', $width)->assertNoJavaScriptErrors();

    expect($sequence->refresh()->publishedVersion->definition->trigger->filter)->toBe(['$and' => [['name' => ['$contains' => 'Northwind']]]]);
})->with(['a desktop' => [1440, 900, '[data-filter-segment=value]'], 'a phone' => [390, 844, '[data-filter-add]']]);

it('reviews proposals from the keyboard on a phone and keeps focus on what is shown', function (): void {
    $sequence = ($this->publish)(['entity' => 'opportunity', 'event' => 'changed', 'field' => 'stage', 'value' => $this->stage]);
    resolve(SwitchTrigger::class)->execute($this->owner, $sequence->publishedVersion, 'review');
    $person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    [$renewal, $pilot] = array_map(fn (string $name): Opportunity => tap(
        Opportunity::factory()->for($this->workspace)->create(['name' => $name, 'contact_id' => $person->id]),
        fn (Opportunity $deal) => $deal->update(['custom_attributes' => ['stage' => $this->stage]]),
    ), ['Northwind renewal', 'Contoso pilot']);
    $proposal = fn (Opportunity $deal): string => DB::table('sequence_proposals')->where('target_id', $deal->id)->value('id');

    $page = visitAs($this->owner, ($this->url)($sequence, 'recipients'), 390, 844)
        ->assertSeeIn('[data-total=decision]', '2')->assertSeeIn("[data-proposal='{$proposal($renewal)}']", 'Stage changed to Proposal/Price Quote')
        ->click('[data-total=decision]')->assertQueryStringHas('status', 'decision')->assertAttribute('[data-total=decision]', 'aria-pressed', 'true')->assertSeeIn('[data-total=decision]', '2')
        ->keys("[data-proposal='{$proposal($renewal)}']", 'Enter')
        ->assertSeeIn('[data-proposal-detail] [data-run-state]', 'Proposed')
        ->assertSeeIn('[data-proposal-detail]', 'Northwind renewal')->assertFocused('[data-proposal-detail] h2')
        ->keys('[data-dismiss-proposal]', 'Enter')
        ->assertSeeIn("[data-proposal-detail='{$proposal($pilot)}']", 'Contoso pilot')->assertFocused('[data-proposal-detail] h2')
        ->keys('[data-accept-proposal]', 'Enter')
        ->assertSeeIn('[data-timeline]', 'Contoso pilot')->assertFocused('[data-timeline] h2')->assertMissing('[data-proposal-detail]')
        ->assertScript('document.documentElement.scrollWidth', 390)->assertNoJavaScriptErrors();

    expect(DB::table('sequence_proposals')->orderBy('id')->pluck('state')->all())->toBe(['dismissed', 'accepted'])
        ->and(DB::table('sequence_enrollments')->where('target_id', $pilot->id)->value('owner_id'))->toBe($this->owner->id);
    $page->click('[data-back-recipients]')->assertMissing('[data-proposal]')->assertMissing('[data-total=decision]')->assertSeeIn('[data-insights-runs]', trans_choice('sequences::report.total', 1, ['count' => 1]));
});

it('moves focus to the empty list after dismissing the last proposal on a phone', function (): void {
    $sequence = ($this->publish)(['entity' => 'opportunity', 'event' => 'changed', 'field' => 'stage', 'value' => $this->stage]);
    resolve(SwitchTrigger::class)->execute($this->owner, $sequence->publishedVersion, 'review');
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $opportunity->update(['custom_attributes' => ['stage' => $this->stage]]);

    visitAs($this->owner, ($this->url)($sequence, 'recipients'), 390, 844)
        ->keys('[data-proposal]', 'Enter')->assertFocused('[data-proposal-detail] h2')
        ->keys('[data-dismiss-proposal]', 'Enter')->assertVisible('[data-no-enrollments]')
        ->assertFocused('[data-no-enrollments]')->assertNoJavaScriptErrors();
});
