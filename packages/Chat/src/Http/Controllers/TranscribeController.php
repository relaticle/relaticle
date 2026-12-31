<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Providers\Provider;
use Laravel\Ai\Transcription;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Chat\Support\OpenRouterFallback;

final class TranscribeController
{
    /**
     * Transcribe a push-to-talk recording from the composer. The text is handed
     * back for the user to review and edit: nothing is ever sent on their
     * behalf, so this endpoint touches no conversation state.
     */
    public function __invoke(Request $request, ModelRegistry $models): JsonResponse
    {
        abort_unless($models->voiceInputAvailable(), 404);

        /** @var User $user */
        $user = $request->user();

        abort_if($user->currentWorkspace === null, 403);

        // `mimetypes:` compares the sniffed type, not the browser-declared one,
        // and libmagic reads an audio-only WebM/MP4 container as video/*. Both
        // spellings of each container are listed because that sniff is what a
        // real MediaRecorder upload arrives as.
        //
        // The client pins Opus at 32 kbps and hard-stops at 120s, so the most
        // it can send is 32000 * 120 / 8 = 480 KB. This cap is roughly 4x that.
        // Do not widen it without lowering AUDIO_BITS_PER_SECOND in voice.js to
        // match: the SDK triples the bytes in memory, holding the raw upload
        // plus its base64 (Base64Audio::fromUpload) and then base64-decoding
        // the whole thing again for the outbound attach.
        $unreadable = $this->unreadableMessage();

        $request->validate([
            'audio' => ['bail', 'required', 'file', 'max:2048', 'mimetypes:audio/webm,video/webm,audio/mp4,video/mp4'],
        ], [
            'audio.required' => $unreadable,
            'audio.file' => $unreadable,
            'audio.max' => $unreadable,
            'audio.mimetypes' => $unreadable,
        ]);

        /** @var UploadedFile $audio */
        $audio = $request->file('audio');

        try {
            $text = $this->transcribe($audio);
        } catch (RequestException $exception) {
            return $this->failedResponse($exception);
        } catch (RateLimitedException|ProviderOverloadedException|ProviderConnectionException|ConnectionException) {
            return $this->busyResponse();
        }

        return response()->json(['text' => $text]);
    }

    private function transcribe(UploadedFile $audio): string
    {
        $provider = (string) config('ai.default_for_transcription');

        // OpenRouter reads the format off the type, and refuses the video/* the sniff gives.
        return Transcription::fromBase64(
            base64_encode($audio->getContent()),
            str_replace('video/', 'audio/', (string) $audio->getMimeType()),
        )
            ->withProviderOptions(static fn (Provider $attempted): array => OpenRouterFallback::requestOptions($attempted->driver()))
            ->generate(OpenRouterFallback::covers($provider) ? [$provider, Lab::OpenRouter] : $provider)
            ->text;
    }

    private function failedResponse(RequestException $exception): JsonResponse
    {
        $status = $exception->response->status();

        $unreadable = in_array($status, [413, 415], true)
            || ($status === 400 && str_contains((string) $exception->response->json('error.message'), 'Audio file'));

        if ($unreadable) {
            $message = $this->unreadableMessage();

            return response()->json(['message' => $message, 'errors' => ['audio' => [$message]]], 422);
        }

        throw_if($status < 500, $exception);

        return $this->busyResponse();
    }

    private function unreadableMessage(): string
    {
        return __("That recording couldn't be read. Try again.");
    }

    private function busyResponse(): JsonResponse
    {
        return response()->json(['message' => __('Voice input is busy. Try again in a moment.')], 503);
    }
}
