<?php

declare(strict_types=1);

use App\Features\Documentation;
use App\Http\Middleware\EnsureHostedWorkspaceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Uri;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Blog\BlogCover;
use Relaticle\Cloud\Docs\Http\Controllers\ApiReferenceController;
use Relaticle\Cloud\Docs\Http\Controllers\DocFeedbackController;
use Relaticle\Cloud\Docs\Http\Controllers\DocsAnswerController;
use Relaticle\Cloud\Docs\Http\Controllers\DocsSearchGapController;
use Relaticle\Cloud\Docs\Http\Controllers\DocumentationController;
use Relaticle\Cloud\Docs\Http\Controllers\LlmsTxtController;
use Relaticle\Cloud\Docs\Http\Middleware\RecordDocsAgentHit;
use Relaticle\Cloud\Marketing\Http\Middleware\AddVaryAcceptHeader;
use Relaticle\Cloud\Marketing\Support\IndexNow;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Spatie\Honeypot\ProtectAgainstSpam;

Route::get('/sitemap.xml', function (): Response {
    $sitemap = Storage::disk('public')->get('sitemap.xml');

    abort_if($sitemap === null, Response::HTTP_NOT_FOUND);

    return response($sitemap, Response::HTTP_OK, [
        'Content-Type' => 'application/xml; charset=UTF-8',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->name('sitemap');

Route::get('/{key}.txt', function (string $key): Response {
    abort_unless($key === IndexNow::key(), Response::HTTP_NOT_FOUND);

    return response($key, Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->where('key', '[A-Za-z0-9-]{8,128}')->name('indexnow-key');

// Posts written before uploads moved to a bucket hard-code this address for their images.
Route::get('/storage/ink/{file}', function (Request $request, string $file): RedirectResponse {
    $url = new BlogCover("ink/{$file}")->url();

    abort_if(Uri::of($url)->host() === $request->getHost(), Response::HTTP_NOT_FOUND);

    return redirect()->away($url, Response::HTTP_FOUND, ['Cache-Control' => 'public, max-age=3600']);
})->where('file', '[\w-]+\.\w+')->withoutMiddleware('web')->name('blog.legacy-image');

Route::get('/discord', fn (): RedirectResponse => redirect()->away(config('services.discord.invite_url')))->name('discord');

if (Feature::for(null)->active(Documentation::class)) {
    // Registered before the localized docs routes, so /developers/{category} never takes /developers/llms.txt.
    Route::get('/llms.txt', [LlmsTxtController::class, 'root'])->middleware(RecordDocsAgentHit::class)->name('llms-txt');
    Route::get('/help/llms.txt', [LlmsTxtController::class, 'help'])->middleware(RecordDocsAgentHit::class)->name('llms-txt.help');
    Route::get('/developers/llms.txt', [LlmsTxtController::class, 'developers'])->middleware(RecordDocsAgentHit::class)->name('llms-txt.developers');

    // Scribe registers the same URI and name earlier; Laravel keeps the later route, so route('scribe') lands here.
    Route::get('/developers/api', ApiReferenceController::class)->middleware([AddVaryAcceptHeader::class, RecordDocsAgentHit::class])->name('scribe');

    Route::post('/docs-feedback', DocFeedbackController::class)->middleware(['throttle:10,1,docs-feedback', ProtectAgainstSpam::class])->name('docs.feedback');

    // A beacon from the search box, not a form, so it carries no honeypot fields to check.
    Route::post('/docs-search-gaps', DocsSearchGapController::class)->middleware('throttle:docs-search-gaps')->name('docs.search-gaps');

    Route::middleware(['auth:web', AuthenticateSession::class, 'verified', EnsureHostedWorkspaceAccess::class])->group(function (): void {
        Route::post('/docs-answer', [DocsAnswerController::class, 'store'])->middleware('throttle:chat-send')->name('docs.answer');
        Route::get('/docs-answer/{conversation}', [DocsAnswerController::class, 'show'])->middleware('throttle:60,1,docs-answer-poll')->whereUuid('conversation')->name('docs.answer.show');
    });

    // Indexed /documentation/* and /docs/* URLs map straight to the final URL, so no chain exceeds one hop.
    $legacyDocsRedirect = function (DocsRepository $repository, string $slug = ''): RedirectResponse {
        $map = [
            'quickstart' => '/help/getting-started',
            'getting-started' => '/help/getting-started',
            'import' => '/help/import',
            'developer' => '/developers/contributing',
            ...array_map(fn (string $path): string => "/developers/{$path}", DocumentationController::MOVED),
        ];

        if (isset($map[$slug])) {
            return redirect($map[$slug], 301);
        }

        $isKnownTarget = $repository->find("docs/{$slug}/".DocUrl::OVERVIEW, LocalizedUrl::DEFAULT_LOCALE) instanceof DocPage
            || "/developers/{$slug}" === config('documentation.api_reference.url');

        return $isKnownTarget
            ? redirect("/developers/{$slug}", 301)
            : redirect('/developers', 301);
    };

    Route::get('/documentation/{slug?}', $legacyDocsRedirect)->where('slug', '.*');
    Route::get('/docs/{slug?}', $legacyDocsRedirect)->where('slug', '.*');
}
