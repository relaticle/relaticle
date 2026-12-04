<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Relaticle\Cloud\Docs\Actions\RecordDocFeedback;
use Relaticle\Cloud\Docs\Http\Controllers\DocFeedbackController;
use Relaticle\Cloud\Docs\Http\Requests\DocFeedbackRequest;
use Relaticle\Cloud\Docs\Models\DocFeedback;

mutates(RecordDocFeedback::class, DocFeedbackController::class, DocFeedbackRequest::class, DocFeedback::class);

it('records a helpful vote for a real page', function (string $path): void {
    $this->postJson(route('docs.feedback'), [
        'path' => $path,
        'locale' => 'de',
        'helpful' => true,
    ])->assertNoContent();

    $feedback = DocFeedback::query()->sole();

    expect($feedback->path)->toBe($path)
        ->and($feedback->locale)->toBe('de')
        ->and($feedback->helpful)->toBeTrue()
        ->and($feedback->comment)->toBeNull()
        ->and($feedback->created_at)->not->toBeNull();
})->with([
    'help article' => 'help/getting-started/create-your-first-company',
    'developer overview' => 'docs/mcp/overview',
    'category' => 'help/getting-started',
]);

it('keeps a comment only on a no vote', function (): void {
    $path = 'help/getting-started/create-your-first-company';

    $this->postJson(route('docs.feedback'), ['path' => $path, 'locale' => 'en', 'helpful' => true, 'comment' => 'Great page.'])
        ->assertNoContent();
    $this->postJson(route('docs.feedback'), ['path' => $path, 'locale' => 'en', 'helpful' => false, 'comment' => 'The import limit is missing.'])
        ->assertNoContent();

    expect(DocFeedback::query()->orderBy('id')->get()->map(fn (DocFeedback $feedback): array => [$feedback->helpful, $feedback->comment])->all())
        ->toBe([[true, null], [false, 'The import limit is missing.']]);
});

it('rejects an unknown path', function (array $payload): void {
    $this->postJson(route('docs.feedback'), $payload)->assertUnprocessable();

    expect(DocFeedback::query()->count())->toBe(0);
})->with([
    'missing page' => [['path' => 'help/getting-started/no-such-page', 'locale' => 'en', 'helpful' => true]],
    'unknown locale' => [['path' => 'help/getting-started/create-your-first-company', 'locale' => 'xx', 'helpful' => true]],
    'long comment' => [['path' => 'help/getting-started/create-your-first-company', 'locale' => 'en', 'helpful' => false, 'comment' => str_repeat('a', 501)]],
]);

it('stores no ip, user or session', function (): void {
    expect(Schema::getColumnListing('doc_feedback'))
        ->toEqualCanonicalizing(['id', 'path', 'locale', 'helpful', 'comment', 'created_at']);
});

it('throttles a burst from one visitor', function (): void {
    $payload = ['path' => 'help/getting-started/create-your-first-company', 'locale' => 'en', 'helpful' => true];

    foreach (range(1, 10) as $attempt) {
        $this->postJson(route('docs.feedback'), $payload)->assertNoContent();
    }

    $this->postJson(route('docs.feedback'), $payload)->assertTooManyRequests();

    expect(DocFeedback::query()->count())->toBe(10);
});

it('prunes feedback older than 90 days', function (): void {
    $payload = ['path' => 'help/getting-started/create-your-first-company', 'locale' => 'en', 'helpful' => false];

    $this->travelTo(now()->subDays(91));
    $this->postJson(route('docs.feedback'), [...$payload, 'comment' => 'Old.'])->assertNoContent();

    $this->travelBack();
    $this->travelTo(now()->subDays(89));
    $this->postJson(route('docs.feedback'), [...$payload, 'comment' => 'Recent.'])->assertNoContent();

    $this->travelBack();
    $this->artisan('model:prune', ['--model' => [DocFeedback::class]])->assertSuccessful();

    expect(DocFeedback::query()->pluck('comment')->all())->toBe(['Recent.']);
});
