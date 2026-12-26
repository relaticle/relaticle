<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Livewire\Chat\ProposalCard;
use Relaticle\Chat\Models\PendingAction;
use Tests\TestCase;

/** @return array<string, int> */
function sequenceStatusTotals(Testable $recipients): array
{
    return collect($recipients->viewData('report')['statuses'])->pluck('runs', 'key')->filter()->all();
}

/** @return Closure(string, array<string, mixed>, list<string>=, bool=, ?Closure=): array<string, mixed> */
function sequenceSurface(TestCase $test, User $owner, string $surface): Closure
{
    $test->withToken($owner->createToken('Sequences', ['read', 'create', 'update', 'delete'])->plainTextToken);

    return function (string $tool, array $input, array $shown = [], bool $refused = false, ?Closure $resolved = null) use ($test, $surface): array {
        if ($surface !== 'chat') {
            auth()->forgetGuards();
        }
        if ($surface === 'rest') {
            [$method, $path] = match ($tool) {
                'SaveSequence' => ['POST', ''], 'PublishSequence' => ['POST', '/publish'], 'PreviewEnrollment' => ['POST', '/preview'],
                'EnrollRecords' => ['POST', '/enroll'], 'ManageSequences' => ['POST', '/manage'], 'GetSequence' => ['GET', '/'.$input['sequence_id']],
                'ListSequenceRuns' => ['GET', rtrim('/runs?'.http_build_query($input), '?')], 'UpdateSequenceRun' => ['PATCH', '/runs'],
                'SequenceReport' => ['GET', rtrim('/'.$input['sequence_id'].'/report?'.http_build_query(array_diff_key($input, ['sequence_id' => true])), '?')],
            };

            return $test->json($method, '/api/v1/sequences'.$path, $method === 'GET' ? [] : $input)->assertOk()
                ->json(in_array($tool, ['GetSequence', 'SequenceReport'], true) ? 'data' : 'data.0');
        }
        if ($surface === 'mcp') {
            return $test->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                'params' => ['name' => Str::kebab($tool).'-tool', 'arguments' => $input],
            ])->assertOk()->assertJsonMissingPath('error')->json('result.structuredContent.data.0');
        }
        $result = json_decode(resolve("Relaticle\\Chat\\Tools\\Sequences\\{$tool}Tool")->handle(new Request($input)), true, flags: JSON_THROW_ON_ERROR);
        if ($refused) {
            return $result;
        }
        expect($result)->not->toHaveKey('error');
        if (! isset($result['pending_action_id'])) {
            return $result['data'][0];
        }
        $card = livewire(ProposalCard::class)->call('setActive', $result['pending_action_id']);
        array_map($card->assertSee(...), $shown);
        $card->call('createCurrent')->assertHasNoErrors();
        if ($resolved instanceof Closure) {
            $resolved($card);
        }

        return PendingAction::findOrFail($result['pending_action_id'])->result_data;
    };
}

/** @return Closure(string, array<string, mixed>): string the raw answer of a surface, errors included */
function sequenceReads(TestCase $test, User $user, string $surface): Closure
{
    $token = $user->createToken('Reads', ['read', 'create', 'update', 'delete'])->plainTextToken;
    if ($surface === 'rela') {
        $test->actingAs($user);

        return static fn (string $tool, array $input): string => (string) resolve("Relaticle\\Chat\\Tools\\Sequences\\{$tool}Tool")->handle(new Request($input));
    }

    return static function (string $tool, array $input) use ($test, $surface, $token): string {
        auth()->forgetGuards();
        $test->withToken($token);
        if ($surface === 'mcp') {
            return $test->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => Str::kebab($tool).'-tool', 'arguments' => $input]])->assertOk()->getContent();
        }
        [$method, $path] = match ($tool) {
            'ListSequences' => ['GET', rtrim('?'.http_build_query($input), '?')], 'ManageSequences' => ['POST', '/manage'], 'ListSequenceRuns' => ['GET', '/runs'], 'GetSequence' => ['GET', '/'.$input['sequence_id']],
            'SequenceReport' => ['GET', '/'.$input['sequence_id'].'/report'], 'PreviewEnrollment' => ['POST', '/preview'], 'PublishSequence' => ['POST', '/publish'], 'UpdateSequenceRun' => ['PATCH', '/runs'],
        };

        return $test->json($method, '/api/v1/sequences'.$path, $method === 'GET' ? [] : $input)->getContent();
    };
}
