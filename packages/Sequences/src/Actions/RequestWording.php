<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Relaticle\Sequences\Contracts\WordingAssistant;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\WordingRequest;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\VariableValuesQuery;

final readonly class RequestWording
{
    public function __construct(private WordingAssistant $assistant, private VariableValuesQuery $variables) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{state: string, id: ?string}
     */
    public function execute(User $user, Sequence $sequence, array $input): array
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $sequence->workspace_id === $workspace->id && $user->can('update', $sequence), 403);
        $data = Validator::make($input, [
            'step_id' => ['required', 'ulid'],
            'kind' => ['required', Rule::in(array_keys(Step::ICONS))],
            'field' => ['required', Rule::in(WordingRequest::FIELDS[$input['kind'] ?? ''] ?? [])],
            'instruction' => ['required', 'string', 'max:500'],
            'text' => ['present', 'nullable', 'string', 'max:'.Step::BODY_MAX_LENGTH],
            'selection' => ['nullable', 'string', 'max:'.Step::BODY_MAX_LENGTH],
            'earlier' => ['array', 'list'],
            'earlier.*' => ['ulid'],
        ], ['instruction.required' => __('sequences::writing.instruction_required')])->validate();

        $availability = $this->assistant->availability($user);
        if ($availability !== WordingAssistant::READY) {
            return ['state' => $availability, 'id' => null];
        }
        $text = (string) $data['text'];
        $passage = filled($data['selection'] ?? null) ? $data['selection'] : $text;
        if (mb_strlen($passage) > WordingRequest::TEXT_MAX_LENGTH) {
            return ['state' => WordingAssistant::TOO_LONG, 'id' => null];
        }
        $names = $data['field'] === 'notes' ? [] : [
            ...array_keys($this->variables->catalog($workspace)),
            ...array_merge(...array_map(static fn (string $id): array => ["step.$id.result", "step.$id.date"], $data['earlier'] ?? []), ...[[]]),
        ];
        $request = new WordingRequest((string) Str::ulid(), $workspace->id, $user->id, $sequence->id, $data['step_id'], $data['kind'], $data['field'],
            WordingRequest::revisionOf($sequence->revision, $text), $data['instruction'], $passage, $names);
        Cache::put($request->cacheKey(), [...$request->names(), 'state' => WordingAssistant::PENDING, 'text' => null], now()->addMinutes(WordingRequest::TTL_MINUTES));

        $state = $this->assistant->request($request);
        if ($state !== WordingAssistant::PENDING) {
            Cache::forget($request->cacheKey());
        }

        return ['state' => $state, 'id' => $state === WordingAssistant::PENDING ? $request->id : null];
    }
}
