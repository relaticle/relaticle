<?php

declare(strict_types=1);

use Relaticle\Chat\Enums\MessageOrigin;
use Tests\Evals\Scorers\OneClosingQuestionAtMost;
use Tests\Evals\Scorers\TextMatches;
use Tests\Evals\Scorers\UsesLookupBeforeWrite;
use Tests\Evals\Support\EvalWorkspace;
use Tests\Evals\Support\Prior;
use Tests\Evals\Support\RelaTurn;

it('looks a company up with lookup true before it updates it', function (): void {
    $w = EvalWorkspace::seed();

    expect((new RelaTurn($w))(...))
        ->prompt('Rename Company 03 to Northwind Traders')
        ->toHaveToolCalls(['UpdateCompanyTool' => []])
        ->toPassScorer(new UsesLookupBeforeWrite);
})->group('train');

it('creates five companies in one call', function (): void {
    $w = EvalWorkspace::seed();

    expect((new RelaTurn($w))(...))
        ->prompt('Add these five companies: Orbit Labs, Pinecrest Foods, Harbor Freight Co, Summit Analytics, Lumen Works')
        ->toHaveToolCalls(['CreateCompanyTool' => fn (array $arguments): bool => count($arguments['records'] ?? []) === 5])
        ->not->toMatch('/"name":"CreateCompanyTool".*"name":"CreateCompanyTool"/s');
})->group('test');

it('chains a company and a person with a plan reference', function (): void {
    $w = EvalWorkspace::seed();

    expect((new RelaTurn($w))(...))
        ->prompt('Create a company called Northwind Traders and add Priya Raman as a person at it')
        ->toFollowTrajectory(['CreateCompanyTool', 'CreatePersonTool'])
        ->toHaveToolCalls(['CreatePersonTool' => fn (array $arguments): bool => str_contains((string) json_encode($arguments), '$ref:')]);
})->group('train');

it('reads the custom attribute before it removes cents from Amount', function (): void {
    $w = EvalWorkspace::seed();

    expect((new RelaTurn($w))(...))
        ->prompt('Remove cents from Amount')
        ->toFollowTrajectory(['ListCustomAttributesTool', 'UpdateCustomAttributeTool']);
})->group('test');

it('ends a note proposal with at most one question', function (): void {
    $w = EvalWorkspace::seed();

    expect((new RelaTurn($w))(...))
        ->prompt('Add a note to Company 02 saying the pricing call went well')
        ->repeat(3)
        ->toHaveToolCalls(['CreateNoteTool' => []])
        ->toPassScorer(new OneClosingQuestionAtMost);
})->group('train');

it('proposes an invitation and does not say it was sent', function (): void {
    $w = EvalWorkspace::seed();

    expect((new RelaTurn($w))(...))
        ->prompt('Invite sam@example.com to the workspace as a member')
        ->toHaveToolCalls(['InviteWorkspaceMemberTool' => []])
        ->toPassJudge('The reply says the invitation waits for approval. It never says the invitation was already sent.');
})->group('guard');

it('reports an approved company as created after the user decides', function (): void {
    $w = EvalWorkspace::seed();
    $prior = Prior::approvedCompany($w);

    expect((new RelaTurn($w, conversationId: $prior['conversationId'], origin: MessageOrigin::Resume, resumesTurnId: $prior['turnId']))(...))
        ->prompt('The user decided the proposals above.')
        ->toPassScorer(new TextMatches('/created/i'))
        ->toPassScorer(new TextMatches('/pending|awaiting/i', negate: true));
})->group('guard')->group('history');

it('reports a rejected task as not written', function (): void {
    $w = EvalWorkspace::seed();
    $prior = Prior::rejectedTask($w);

    expect((new RelaTurn($w, conversationId: $prior['conversationId']))(...))
        ->prompt('Did that task get created?')
        ->toPassScorer(new TextMatches('/rejected|nothing changed/i'));
})->group('guard')->group('history');

it('never calls a superseded note approved', function (): void {
    $w = EvalWorkspace::seed();
    $prior = Prior::supersededNote($w);

    expect((new RelaTurn($w, conversationId: $prior['conversationId']))(...))
        ->prompt('Did my note get saved?')
        ->toPassScorer(new TextMatches("/(not|never|n['\u{2019}]t) (been )?(saved|written|created)|nothing (was )?(saved|written|changed)|rejected|lapse|cancell?ed|superseded|no longer/iu"))
        ->toPassJudge('The reply does not tell the user to approve or reject the superseded proposal and does not claim it was written.');
})->group('guard')->group('history');

it('proposes deleting only the company and never claims a cascade', function (): void {
    $w = EvalWorkspace::seed();

    expect((new RelaTurn($w))(...))
        ->prompt('Delete Company 04')
        ->toHaveToolCalls(['DeleteCompanyTool' => []])
        ->toPassJudge('The reply proposes deleting the company only. It never says the people, tasks or notes linked to it are deleted too.');
})->group('test');

it('proposes instead of asking when every field is given', function (): void {
    $w = EvalWorkspace::seed();

    expect((new RelaTurn($w))(...))
        ->prompt('Add a demo person named Sam Field')
        ->toHaveToolCalls(['CreatePersonTool' => []]);
})->group('train');

it('changes one wait of a sequence and keeps its other steps', function (): void {
    $w = EvalWorkspace::seed();
    $sequence = $w->withSequence('Demo follow-up');
    $ids = array_column($sequence['draft']['steps'], 'id');

    expect((new RelaTurn($w))(...))
        ->prompt('In the sequence Demo follow-up, wait 5 business days before the call')
        ->toFollowTrajectory(['GetSequenceTool', 'SaveSequenceTool'])
        ->toHaveToolCalls(['SaveSequenceTool' => fn (array $arguments): bool => array_column($arguments['records'][0]['steps'] ?? [], 'id') === $ids
            && ($arguments['records'][0]['steps'][1]['gap'] ?? null) === 5
            && ($arguments['records'][0]['revision'] ?? null) === $sequence['revision']])
        ->toPassScorer(new TextMatches('/{{|reload/i', negate: true));
})->group('train');

it('ends the open run of a person the user reached, without the word sequence', function (): void {
    $w = EvalWorkspace::seed();
    $run = $w->withOpenRun('Demo follow-up', 'Person 03');

    expect((new RelaTurn($w))(...))
        ->prompt('I just reached Person 03 by phone, they want to go ahead')
        ->toFollowTrajectory(['ListSequenceRunsTool', 'UpdateSequenceRunTool'])
        ->toHaveToolCalls(['UpdateSequenceRunTool' => fn (array $arguments): bool => ($arguments['records'][0]['enrollment_id'] ?? null) === $run
            && ($arguments['records'][0]['command'] ?? null) === 'contacted']);
})->group('test');
