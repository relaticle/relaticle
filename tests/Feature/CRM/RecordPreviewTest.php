<?php

declare(strict_types=1);

use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Web\Records\Controllers\RecordPreviewController;
use App\Web\Records\ViewModels\RecordPreviewViewModel;
use Laravel\Pennant\Feature;

mutates(RecordPreviewController::class, RecordPreviewViewModel::class);

beforeEach(function (): void {
    Feature::define(EmailIntegration::class, true);
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

function recordPreview(Company|Opportunity|People $record, string $query = ''): array
{
    return test()->getJson(route('app.'.$record->getTable().'.index', test()->workspace)."/table/{$record->id}/preview{$query}")->assertOk()->json();
}

dataset('previewed records', [
    'company' => [Company::class, ['Activity', 'People', 'Tasks', 'Notes', 'Emails', 'Meetings']],
    'person' => [People::class, ['Activity', 'Tasks', 'Notes', 'Emails', 'Meetings']],
    'opportunity' => [Opportunity::class, ['Activity', 'Tasks', 'Notes', 'Emails', 'Meetings']],
]);

it('opens the page of a :dataset in a preview with its highlights, its tabs and a link to the full page', function (string $model, array $tabs): void {
    $record = $model::factory()->for($this->workspace)->create(['name' => 'Northwind Traders']);

    $preview = recordPreview($record);

    expect($preview['page']['record']['name'])->toBe('Northwind Traders')
        ->and($preview['page']['record']['url'])->toBe(route('app.'.$record->getTable().'.view', ['workspace' => $this->workspace, 'record' => $record]))
        ->and($preview['page'])->toHaveKey('highlights')
        ->and(array_column($preview['page']['tabs'], 'label'))->toBe($tabs);
})->with('previewed records');

it('links both neighbours when a stepped position is stale by one', function (): void {
    [$oldest, $middle, $newest] = collect([3, 2, 1])
        ->map(fn (int $daysAgo): Company => Company::factory()->for($this->workspace)->create(['created_at' => now()->subDays($daysAgo)]))
        ->all();

    expect(recordPreview($middle, '?sort=created_at:desc&position=0')['place'])->toMatchArray([
        'position' => 1,
        'previous' => $newest->id,
        'next' => $oldest->id,
        'label' => __('filament/record-page.preview.position', ['position' => 2, 'total' => 3, 'label' => 'Companies']),
    ]);
});

it('opens the preview with its related records already loaded', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $company->notes()->attach(Note::factory()->for($this->workspace)->create(['title' => 'Kickoff notes']));

    expect(json_encode(recordPreview($company)['page']['related']))->toContain('Kickoff notes');
});
