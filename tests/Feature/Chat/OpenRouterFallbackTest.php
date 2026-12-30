<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Jobs\GenerateConversationTitle;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Jobs\SuggestNextSteps;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Chat\Support\OpenRouterFallback;
use Tests\Helpers\ChatCatalog;

mutates(OpenRouterFallback::class, ProcessChatMessage::class);

const OPENAI_WITHOUT_CREDIT = ['error' => ['message' => 'You exceeded your current quota', 'type' => 'insufficient_quota', 'code' => 'insufficient_quota']];

function openRouterStream(string $text): string
{
    $chunks = [
        ['model' => 'openai/gpt-5.5', 'choices' => [['index' => 0, 'delta' => ['role' => 'assistant', 'content' => $text], 'finish_reason' => null]]],
        ['model' => 'openai/gpt-5.5', 'choices' => [['index' => 0, 'delta' => ['content' => ''], 'finish_reason' => 'stop']]],
        ['model' => 'openai/gpt-5.5', 'choices' => [], 'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 12]],
    ];

    return implode('', array_map(static fn (array $chunk): string => 'data: '.json_encode($chunk, JSON_THROW_ON_ERROR)."\n\n", $chunks))."data: [DONE]\n\n";
}

/** @param array{provider?: string, model?: string, id?: string, source?: string} $resolved */
function gptTurn(User $user, array $resolved = []): ProcessChatMessage
{
    $conversationId = (string) Str::uuid7();
    $turnId = (string) Str::ulid();

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $user->currentWorkspace->getKey(),
        'title' => 'Hello',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    resolve(CreditService::class)->reserveCredit($user->currentWorkspace, reservationKey: "reserve-{$turnId}", conversationId: $conversationId, userId: (string) $user->getKey());

    return new ProcessChatMessage(
        user: $user,
        workspace: $user->currentWorkspace,
        message: 'hello',
        conversationId: $conversationId,
        resolved: [...['provider' => 'openai', 'model' => 'gpt-5.5', 'id' => 'gpt-5.5', 'source' => 'explicit'], ...$resolved],
        turnId: $turnId,
    );
}

function runGptTurn(ProcessChatMessage $job): void
{
    $job->handle(resolve(CreditService::class));
}

beforeEach(function (): void {
    config(['ai.providers.openrouter.key' => 'fake-openrouter-key']);

    $this->user = User::factory()->withPersonalWorkspace()->create(['ai_preferences' => ['web_search' => 'allow']]);
    $this->user->currentWorkspace->forceFill(['plan' => Plan::Pro])->save();

    config(['chat.models' => [ChatCatalog::entry(['label' => 'GPT 5.5', 'provider' => 'openai', 'model' => 'gpt-5.5', 'min_plan' => 'pro', 'credit_multiplier' => 1.5])]]);
    app()->forgetInstance(ModelRegistry::class);
});

it('answers a picked GPT model through OpenRouter when OpenAI has no credit, at the price of the picked model', function (): void {
    withHostedBilling();
    Queue::fake();
    Http::fake([
        'api.openai.com/*' => Http::response(OPENAI_WITHOUT_CREDIT, 429),
        'openrouter.ai/*' => Http::response(openRouterStream('Hello from GPT.'), 200, ['Content-Type' => 'text/event-stream']),
    ]);

    $first = gptTurn($this->user);
    runGptTurn($first);
    runGptTurn(Queue::pushed(ProcessChatMessage::class)->sole());

    expect(DB::table('agent_conversation_messages')->where('conversation_id', $first->conversationId)->where('role', 'assistant')->sole()->content)->toBe('Hello from GPT.');

    $charge = AiCreditTransaction::query()->where('idempotency_key', "resolve-{$first->turnId}")->sole();

    expect($charge->type)->toBe(AiCreditType::Chat)
        ->and($charge->model)->toBe('gpt-5.5')
        ->and($charge->credits_charged)->toBe(2);
});

it('switches to OpenRouter at the first refusal instead of waiting for OpenAI', function (int $status): void {
    Queue::fake();
    Http::fake([
        'api.openai.com/*' => Http::response(['error' => ['message' => 'Try again later', 'type' => 'server_error']], $status),
        'openrouter.ai/*' => Http::response(openRouterStream('Hello.'), 200, ['Content-Type' => 'text/event-stream']),
    ]);

    $first = gptTurn($this->user)->withFakeQueueInteractions();
    runGptTurn($first);
    runGptTurn(Queue::pushed(ProcessChatMessage::class)->sole());

    $first->assertNotReleased();
    expect(Http::recorded()->map(fn (array $pair): string => parse_url($pair[0]->url(), PHP_URL_HOST))->all())->toBe(['api.openai.com', 'openrouter.ai']);
})->with(['rate limit' => 429, 'overloaded' => 503]);

it('lets only OpenAI serve the request and offers no web search on it', function (): void {
    Queue::fake();
    Http::fake([
        'api.openai.com/*' => Http::response(OPENAI_WITHOUT_CREDIT, 429),
        'openrouter.ai/*' => Http::response(openRouterStream('Hello.'), 200, ['Content-Type' => 'text/event-stream']),
    ]);

    runGptTurn(gptTurn($this->user));
    runGptTurn(Queue::pushed(ProcessChatMessage::class)->sole());

    $body = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'openrouter.ai'))->sole()[0]->data();

    expect($body['model'])->toBe('openai/gpt-5.5')
        ->and($body['provider'])->toBe(['only' => ['openai'], 'data_collection' => 'deny'])
        ->and($body['parallel_tool_calls'])->toBeFalse()
        ->and(array_unique(array_column($body['tools'], 'type')))->toBe(['function']);
});

it('tries the next Auto model after both routes to GPT failed', function (): void {
    Queue::fake();
    Http::fake([
        'api.openai.com/*' => Http::response(OPENAI_WITHOUT_CREDIT, 429),
        'openrouter.ai/*' => Http::response(['error' => ['message' => 'Insufficient credits', 'code' => 402]], 402),
    ]);
    config(['ai.providers.selfhosted.url' => 'http://127.0.0.1:11434/v1', 'chat.self_hosted.url' => 'http://127.0.0.1:11434/v1', 'chat.self_hosted.models' => 'qwen3']);

    runGptTurn(gptTurn($this->user, ['source' => 'auto']));
    runGptTurn(Queue::pushed(ProcessChatMessage::class)->sole());

    expect(Queue::pushed(ProcessChatMessage::class)->map->failoverDepth->all())->toBe([0, 1]);
});

it('ends a picked GPT turn once both routes failed', function (): void {
    Queue::fake();
    Http::fake([
        'api.openai.com/*' => Http::response(OPENAI_WITHOUT_CREDIT, 429),
        'openrouter.ai/*' => Http::response(['error' => ['message' => 'Insufficient credits', 'code' => 402]], 402),
    ]);

    runGptTurn(gptTurn($this->user));
    $viaOpenRouter = Queue::pushed(ProcessChatMessage::class)->sole();

    expect(fn () => runGptTurn($viaOpenRouter))->toThrow(InsufficientCreditsException::class);
    Queue::assertPushedTimes(ProcessChatMessage::class, 1);
});

it('keeps the turn on OpenAI without an OpenRouter key', function (): void {
    config(['ai.providers.openrouter.key' => null]);
    Queue::fake();
    Http::fake(['api.openai.com/*' => Http::response(OPENAI_WITHOUT_CREDIT, 429)]);

    expect(fn () => runGptTurn(gptTurn($this->user)))->toThrow(InsufficientCreditsException::class);
    Queue::assertNothingPushed();
});

it('keeps the title and the next steps of that turn on OpenAI too', function (Closure $run): void {
    Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => '{}'], 'finish_reason' => 'stop']]])]);

    $run();

    Http::assertSent(fn (Request $request): bool => str_starts_with((string) $request['model'], 'openai/')
        && $request['provider'] === ['only' => ['openai'], 'data_collection' => 'deny']);
})->with([
    'title' => [function (): void {
        $job = gptTurn(User::query()->sole());
        (new GenerateConversationTitle(conversationId: $job->conversationId, provisionalTitle: 'Hello', message: 'Call Sarah at Acme', provider: 'openrouter'))->handle();
    }],
    'next steps' => [function (): void {
        (new SuggestNextSteps(conversationId: (string) Str::uuid7(), messageId: (string) Str::uuid7(), message: 'Call Sarah', reply: 'Done.', provider: 'openrouter'))->handle();
    }],
]);

it('transcribes a recording through OpenRouter when OpenAI has no credit', function (string $fixture, string $format): void {
    Exceptions::fake();
    Log::spy();
    Http::fake([
        'api.openai.com/*' => Http::response(OPENAI_WITHOUT_CREDIT, 429),
        'openrouter.ai/*' => Http::response(['text' => 'Call Anna tomorrow']),
    ]);
    $this->actingAs($this->user);
    Filament::setTenant($this->user->currentWorkspace);

    $this->postJson(route('chat.transcribe'), ['audio' => new UploadedFile(base_path("tests/fixtures/audio/{$fixture}"), $fixture, null, null, true)])
        ->assertOk()
        ->assertExactJson(['text' => 'Call Anna tomorrow']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'openrouter.ai')
        && $request['provider'] === ['only' => ['openai'], 'data_collection' => 'deny']
        && $request['input_audio'] === ['data' => base64_encode(file_get_contents(base_path("tests/fixtures/audio/{$fixture}"))), 'format' => $format]);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []): bool => ($context['error_type'] ?? null) === 'InsufficientCreditsException');
    Exceptions::assertNothingReported();
})->with([
    'chrome' => ['recording.webm', 'webm'],
    'safari' => ['recording.m4a', 'm4a'],
]);

it('calls a recording unreadable when OpenRouter passes on that OpenAI could not read it', function (): void {
    Http::fake([
        'api.openai.com/*' => Http::response(OPENAI_WITHOUT_CREDIT, 429),
        'openrouter.ai/*' => Http::response(['error' => ['message' => 'HTTP 400: Audio file might be corrupted or unsupported', 'code' => 400]], 400),
    ]);
    $this->actingAs($this->user);
    Filament::setTenant($this->user->currentWorkspace);

    $this->postJson(route('chat.transcribe'), ['audio' => new UploadedFile(base_path('tests/fixtures/audio/recording.webm'), 'recording.webm', null, null, true)])
        ->assertStatus(422)
        ->assertJsonValidationErrors('audio');
});
