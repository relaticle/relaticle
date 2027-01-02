<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Tools\Sequences\ListSequencesTool;
use Relaticle\Chat\Tools\Sequences\SaveSequenceTool;
use Relaticle\Cloud\Entitlements\PlanEntitlements;
use Relaticle\Sequences\Actions\PauseRun;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Http\Middleware\EnsureSequencesAccess;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Policies\SequencePolicy;

mutates(PlanEntitlements::class, Sequences::class, EnsureSequencesAccess::class, SequencePolicy::class);

beforeEach(function (): void {
    withHostedBilling();
    $this->travelTo('2027-01-04 09:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    $this->trial = fn (): bool => $this->workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(9)])->save();
});

function sequencesSubscription(Workspace $workspace, string $status, bool $paid): void
{
    $workspace->forceFill(['plan' => Plan::Pro])->save();
    $workspace->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_live', 'stripe_status' => $status, 'stripe_price' => 'price_pro_monthly_test', 'quantity' => 1,
        'trial_ends_at' => $status === 'trialing' ? now()->addDays(9) : null,
    ]);
    if ($paid) {
        DB::table('paid_subscriptions')->insert(['stripe_id' => 'sub_live', 'invoice_id' => 'in_paid', 'paid_at' => now()]);
    }
}

it('opens the library for :dataset', function (Closure $billing): void {
    $billing($this->workspace);

    $this->get(Sequences::getUrl())->assertOk()
        ->assertSee(__('sequences::sequences.empty'))->assertDontSeeHtml('data-sequences-subscribe');
})->with([
    'a paid subscription' => [fn (Workspace $workspace) => sequencesSubscription($workspace, 'active', true)],
    'a paid subscription with one failed payment' => [fn (Workspace $workspace) => sequencesSubscription($workspace, 'past_due', true)],
    'a plan an admin granted' => [fn (Workspace $workspace) => $workspace->forceFill(['plan' => Plan::Pro])->save()],
]);

it('keeps the menu item and asks to subscribe for :dataset', function (Closure $billing, string $offer, string $button): void {
    $billing($this->workspace);

    $this->get(Sequences::getUrl())->assertOk()
        ->assertSeeHtml('data-sequences-subscribe')->assertSeeHtml('data-sequence-scene')->assertSeeHtml('href="'.Sequences::getUrl().'"')
        ->assertSeeInOrder([__("sequences::subscribe.$offer", ['date' => "Jan\u{00A0}13,\u{00A0}2027"]), __("sequences::subscribe.$button"), __('sequences::subscribe.help')])
        ->assertDontSee(__('sequences::sequences.empty'));
})->with([
    'the free trial' => [fn (Workspace $workspace) => $workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(9)])->save(), 'offer_trial', 'action'],
    'a free workspace from before paid plans' => [fn (Workspace $workspace) => $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save(), 'offer', 'action'],
    'a subscription still in its trial' => [fn (Workspace $workspace) => sequencesSubscription($workspace, 'trialing', false), 'offer_date', 'billing'],
    'a subscription without a payment yet' => [fn (Workspace $workspace) => sequencesSubscription($workspace, 'active', false), 'offer_payment', 'billing'],
]);

it('tells a member who cannot pay whom to ask', function (): void {
    ($this->trial)();
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($member, ['role' => 'member']);

    $this->actingAs($member)->get(Sequences::getUrl())->assertOk()
        ->assertSee(__('sequences::subscribe.ask_owner', ['owner' => 'Olivia Owner']))->assertDontSeeHtml('data-subscribe ');
});

it('closes every other way in without a paid plan', function (): void {
    $this->workspace->forceFill(['plan' => Plan::Pro])->save();
    $sequence = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Renewal follow-up'], 0);
    $person = People::factory()->for($this->workspace)->create();
    $this->get(EditSequence::getUrl(['sequenceId' => $sequence->id]))->assertOk();
    livewire(ViewPeople::class, ['record' => $person->id])->assertSeeHtml($enroll = 'data-enroll-record="');
    livewire(ListPeople::class)->assertTableBulkActionVisible('previewSequence');
    $page = livewire(Sequences::class);

    ($this->trial)();
    Filament::setTenant($this->workspace->refresh());

    $this->get(EditSequence::getUrl(['sequenceId' => $sequence->id]))->assertRedirect(Sequences::getUrl());
    livewire(ViewPeople::class, ['record' => $person->id])->assertOk()->assertDontSeeHtml($enroll);
    livewire(ListPeople::class)->assertTableBulkActionHidden('previewSequence');
    $page->set('name', 'From an open tab')->call('saveDraft')->assertForbidden();
    foreach ([SaveSequenceTool::class => ['records' => [['name' => 'From Rela', 'revision' => 0]]], ListSequencesTool::class => []] as $tool => $input) {
        expect(json_decode((string) resolve($tool)->handle(new Request($input)), true))->toBe(['error' => __('sequences::subscribe.required')]);
    }

    auth()->forgetGuards();
    $this->withToken($this->owner->createToken('Agent', ['read', 'create', 'update'])->plainTextToken);
    $this->getJson('/api/v1/sequences')->assertStatus(402)->assertExactJson([
        'error' => 'workspace_subscription_required',
        'message' => __('sequences::subscribe.required'),
        'upgrade_url' => route('filament.app.pages.billing', ['tenant' => $this->workspace->slug]),
    ]);
    $this->getJson('/api/v1/people')->assertOk();
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list-sequences-tool', 'arguments' => []]])
        ->assertOk()->assertJsonPath('result.isError', true)->assertJsonPath('result.content.0.text', __('sequences::subscribe.required'));
    expect(Sequence::withoutGlobalScopes()->pluck('name')->all())->toBe(['Renewal follow-up']);
});

it('reads and stops after the plan ended, and starts, resumes and sends nothing', function (): void {
    sequenceAuthorityFixture()->call($this);
    $this->workspace->forceFill(['plan' => Plan::Pro])->save();
    $paused = ($this->ready)();
    resolve(PauseRun::class)->execute($this->owner, $paused, $paused->run->step_id, 'Waiting for budget', 'pause');
    $sending = ($this->enroll)($this->expansion);

    ($this->trial)();
    ($this->as)($this->owner->refresh());
    Filament::setTenant($this->workspace->refresh());
    $this->travelTo('2027-01-05 09:00:00');
    ($this->due)();
    expect(DB::table('emails')->count())->toBe(0);

    livewire(Sequences::class)->assertSee('Renewal follow-up')->assertSeeHtml('data-plan-ended')->assertDontSeeHtml('data-new-sequence')->assertDontSeeHtml('data-sequence-menu');
    livewire(EditSequence::class, ['sequenceId' => $this->sequence->id])
        ->assertSee('Send the offer')->assertSeeHtml('data-plan-ended')->assertDontSeeHtml('data-enroll-version')->assertDontSeeLivewire(SequenceEditor::class);
    livewire(StepControls::class, ['enrollmentId' => $paused->id])->set('date', '2027-01-06T09:00')->call('apply', 'resumed')->assertForbidden();
    expect(DB::table('sequence_runs')->pluck('state', 'id')->all())->toEqual([$paused->run_id => 'paused', $sending->run_id => 'failed']);

    foreach ([$paused, $sending] as $run) {
        livewire(StepControls::class, ['enrollmentId' => $run->id])
            ->assertSeeHtml('data-stop-run')->assertDontSeeHtml('data-resume-run')->assertDontSeeHtml('data-outcome')
            ->set('reason', 'Plan ended')->call('apply', 'stopped')->assertHasNoErrors();
    }
    expect(DB::table('sequence_runs')->pluck('state')->unique()->all())->toBe(['stopped']);
});

it('lets :dataset read and stop after the plan ended, and refuses the rest', function (string $surface): void {
    sequenceAuthorityFixture()->call($this);
    $this->workspace->forceFill(['plan' => Plan::Pro])->save();
    $run = ($this->ready)();
    ($this->trial)();
    ($this->as)($this->owner->refresh());
    auth()->forgetGuards();
    $call = sequenceReads($this, $this->owner, $surface);
    $command = ['enrollment_id' => $run->id, 'step_id' => $run->run->step_id, 'revision' => $run->run->events()->count()];

    expect($call('ListSequences', []))->toContain('Renewal follow-up')
        ->and($call('UpdateSequenceRun', ['records' => [[...$command, 'command' => 'paused', 'reason' => 'Away', 'request_id' => 'pause']]]))->toContain(__('sequences::subscribe.required'))
        ->and($call('PreviewEnrollment', ['records' => [['sequence_id' => $this->sequence->id, 'source_id' => $this->expansion->id, 'source_type' => 'opportunity']]]))->toContain(__('sequences::subscribe.required'))
        ->and($call('ManageSequences', ['records' => [['sequence_id' => $this->sequence->id, 'revision' => $this->sequence->refresh()->revision, 'request_id' => 'copy', 'command' => 'duplicated']]]))->toContain(__('sequences::subscribe.required'))
        ->and($call('UpdateSequenceRun', ['records' => [[...$command, 'command' => 'stopped', 'reason' => 'Plan ended', 'request_id' => 'stop']]]))->not->toContain(__('sequences::subscribe.required'))->not->toContain('"error"');
    if ($surface !== 'rela') {
        expect(DB::table('sequence_runs')->where('id', $run->run_id)->value('state'))->toBe('stopped');
    }
})->with(['rest', 'mcp', 'rela']);
