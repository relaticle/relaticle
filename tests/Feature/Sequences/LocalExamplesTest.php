<?php

declare(strict_types=1);

use App\Support\CurrentWorkspace;
use Database\Seeders\Personas\PersonaCatalog;
use Database\Seeders\Personas\PersonaSeeder;
use Database\Seeders\Personas\SequenceFixture;
use Database\Seeders\Personas\StripeSandbox;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceTask;

mutates(SequenceFixture::class);

it('seeds manual follow-ups for the local owner once, even on a weekend', function (): void {
    $this->travelTo('2027-01-03 03:00:00');
    $persona = PersonaCatalog::only(['owner'])->sole();
    $seeder = new PersonaSeeder(new StripeSandbox);
    $workspace = $seeder->seed($persona)['workspace'];
    $seeder->seed($persona);

    resolve(CurrentWorkspace::class)->within($workspace, function (): void {
        expect(Sequence::count())->toBe(5)
            ->and(Sequence::whereNull('published_version_id')->sole()->draft->steps)->toHaveCount(3)
            ->and(Run::orderBy('state')->pluck('state')->countBy()->all())->toBe(['contacted' => 2, 'finished' => 5, 'open' => 2, 'paused' => 1, 'replied' => 3])
            ->and(SequenceTask::whereNull('closed_at')->count())->toBe(2);
        foreach (Sequence::all() as $sequence) {
            expect($sequence->draft->isUnattended())->toBeFalse();
        }
    });
});
