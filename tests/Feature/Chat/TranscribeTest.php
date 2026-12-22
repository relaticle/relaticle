<?php

declare(strict_types=1);

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Prompts\TranscriptionPrompt;
use Laravel\Ai\Transcription;
use Relaticle\Chat\Http\Controllers\TranscribeController;
use Relaticle\Chat\Services\ModelRegistry;

mutates(TranscribeController::class, ModelRegistry::class);

/**
 * Real recordings, not `UploadedFile::fake()`: `mimetypes:` compares the type
 * libmagic sniffs out of the bytes, and a fake file declares its type instead
 * of carrying any. An audio-only WebM (Chrome/Firefox MediaRecorder) sniffs as
 * video/webm and an audio-only MP4 (Safari) as video/mp4, so an allowlist
 * written from the browser-declared types rejects every real recording. Only a
 * real container catches that.
 */
function audioUpload(string $fixture = 'recording.webm'): UploadedFile
{
    return new UploadedFile(base_path("tests/fixtures/audio/{$fixture}"), $fixture, null, null, true);
}

/**
 * Burn the workspace's whole daily transcription allowance, so the next request
 * meets the ceiling. Seeded rather than driven with 240 uploads: the test states
 * the ceiling instead of spending three minutes rediscovering it.
 *
 * The key is the one ThrottleRequests derives for a named limiter (see
 * handleRequestUsingNamedLimiter): md5 of the limiter name plus the key the
 * limiter returned. Name, key prefix and both numbers are defined together in
 * AppServiceProvider's `transcribe-workspace-daily` limiter.
 */
function spendWorkspaceTranscriptionAllowance(User $user): void
{
    Transcription::fake(['ok']);
    Cache::flush();

    $workspaceKey = md5('transcribe-workspace-daily'.'transcribe-workspace:'.$user->currentWorkspace->getKey());

    for ($i = 0; $i < 240; $i++) {
        RateLimiter::hit($workspaceKey, 1440 * 60);
    }
}

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($this->user);
    Filament::setTenant($this->user->currentWorkspace);
});

it('rejects unauthenticated requests', function (): void {
    auth()->logout();

    $this->postJson(route('chat.transcribe'))->assertUnauthorized();
});

it('403s an account that has not verified its email', function (): void {
    Transcription::fake(['ok']);
    $this->actingAs(User::factory()->unverified()->withPersonalWorkspace()->create());

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])->assertForbidden();

    Transcription::assertNothingGenerated();
});

it('403s an account that has no workspace', function (): void {
    Transcription::fake(['ok']);
    $this->actingAs(User::factory()->create());

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])->assertForbidden();

    Transcription::assertNothingGenerated();
});

it('404s when voice input is disabled', function (): void {
    config(['chat.voice_enabled' => false]);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])->assertNotFound();
});

it('404s when the transcription provider has no key', function (): void {
    config(['ai.providers.openai.key' => null]);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])->assertNotFound();
});

it('422s when no audio is uploaded', function (): void {
    $this->postJson(route('chat.transcribe'))
        ->assertStatus(422)
        ->assertJsonValidationErrors('audio');
});

it('422s when the audio exceeds the size cap', function (): void {
    $this->postJson(route('chat.transcribe'), [
        'audio' => UploadedFile::fake()->create('recording.webm', 2049, 'audio/webm'),
    ])
        ->assertStatus(422)
        ->assertJsonPath('message', "That recording couldn't be read. Try again.")
        ->assertJsonValidationErrors('audio');
});

it('422s when the upload is not audio', function (): void {
    $this->postJson(route('chat.transcribe'), [
        'audio' => new UploadedFile(base_path('tests/fixtures/imports/companies.csv'), 'recording.webm', null, null, true),
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('audio');
});

it('answers an upload that fails validation with the same message as an unreadable recording', function (): void {
    $message = "That recording couldn't be read. Try again.";

    $this->postJson(route('chat.transcribe'), [
        'audio' => new UploadedFile(base_path('tests/fixtures/imports/companies.csv'), 'recording.webm', null, null, true),
    ])
        ->assertStatus(422)
        ->assertJsonPath('message', $message)
        ->assertJsonPath('errors.audio', [$message]);
});

it('returns the transcribed text', function (): void {
    Transcription::fake(['Schedule a follow up with Acme next Tuesday']);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])
        ->assertOk()
        ->assertExactJson(['text' => 'Schedule a follow up with Acme next Tuesday']);

    // Asserts on the bytes that actually reached the SDK, so a controller that
    // forwarded the wrong file, or returned a hardcoded string without calling
    // the provider at all, fails here.
    Transcription::assertGenerated(fn (TranscriptionPrompt $prompt): bool => $prompt->audio->content() === file_get_contents(base_path('tests/fixtures/audio/recording.webm')));
});

it('accepts every container a browser MediaRecorder produces', function (string $fixture): void {
    Transcription::fake(['ok']);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload($fixture)])->assertOk();
})->with([
    'chrome webm/opus' => 'recording.webm',
    'safari mp4/aac' => 'recording.m4a',
]);

it('throttles after 10 requests a minute', function (): void {
    Transcription::fake(['ok']);
    Cache::flush();

    for ($i = 0; $i < 10; $i++) {
        $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])->assertOk();
    }

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])->assertStatus(429);
});

/**
 * The per-minute limiter alone leaves a hosted workspace free to dictate all day
 * against a provider it pays for and reserves no credit against, so the daily one
 * is the real spend ceiling. It is pinned here because a limiter nothing pins is
 * a limiter that gets dropped: waiting out each minute has to stop working too,
 * not just hammering one.
 */
it('throttles after 60 requests a day even when they are spread across minutes', function (): void {
    Transcription::fake(['ok']);
    Cache::flush();

    for ($minute = 0; $minute < 6; $minute++) {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])->assertOk();
        }

        $this->travel(1)->minutes();
    }

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])->assertStatus(429);
});

/**
 * The workspace ceiling, which the two per-user limiters above cannot express:
 * they are keyed per user, so an N-seat workspace multiplies the daily allowance by N
 * against a provider the workspace reserves no credit with.
 */
it('throttles a whole workspace once its shared daily allowance is spent', function (): void {
    spendWorkspaceTranscriptionAllowance($this->user);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])->assertStatus(429);
});

it('bills that allowance to the workspace, not to each member of it', function (): void {
    spendWorkspaceTranscriptionAllowance($this->user);

    // A teammate with an untouched per-user allowance still finds the workspace
    // ceiling spent. Keyed per user instead, this request would go through.
    $teammate = User::factory()->create();
    $this->user->currentWorkspace->users()->attach($teammate, ['role' => 'member']);
    $teammate->forceFill(['current_workspace_id' => $this->user->currentWorkspace->getKey()])->save();

    $this->actingAs($teammate)
        ->postJson(route('chat.transcribe'), ['audio' => audioUpload()])
        ->assertStatus(429);
});

it('422s instead of 500ing when the provider rejects the recording as unreadable', function (): void {
    Exceptions::fake();
    Http::fake(['api.openai.com/*' => Http::response([
        'error' => [
            'message' => 'Audio file might be corrupted or unsupported',
            'type' => 'invalid_request_error',
            'param' => 'file',
            'code' => 'invalid_value',
        ],
    ], 400)]);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('audio');

    Exceptions::assertNotReported(RequestException::class);
});

it('does not 500 on a provider failure', function (int $status): void {
    Exceptions::fake();
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'upstream said no']], $status)]);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])
        ->assertStatus(in_array($status, [413, 400], true) ? 422 : 503);

    Exceptions::assertNothingReported();
})->with([
    'file too large' => 413,
    'rate limited' => 429,
    'bad gateway' => 502,
    'internal error' => 500,
]);

it('counts a rejected recording against the minute allowance', function (): void {
    Cache::flush();
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Audio file might be corrupted or unsupported']], 400)]);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()]);

    $response = $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()]);

    expect($response->headers->get('X-RateLimit-Remaining'))->toBe('8');
});

it('still reports a provider auth failure', function (int $status, string $reported): void {
    Exceptions::fake();
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Incorrect API key provided']], $status)]);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])
        ->assertStatus(500);

    Exceptions::assertReported($reported);
})->with([
    'unauthorized' => [401, InvalidApiKeyException::class],
    'forbidden' => [403, RequestException::class],
    'other bad request' => [400, RequestException::class],
]);

it('503s when the provider cannot be reached', function (): void {
    Exceptions::fake();
    Http::fake(['api.openai.com/*' => Http::failedConnection()]);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])
        ->assertStatus(503)
        ->assertJsonPath('message', 'Voice input is busy. Try again in a moment.');

    Exceptions::assertNothingReported();
});

it('still reports an exhausted provider quota', function (): void {
    Exceptions::fake();
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'You exceeded your current quota', 'code' => 'insufficient_quota']], 429)]);

    $this->postJson(route('chat.transcribe'), ['audio' => audioUpload()])
        ->assertStatus(500);

    Exceptions::assertReported(InsufficientCreditsException::class);
});
