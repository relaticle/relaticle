<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Jobs;

use App\Contracts\AiCredits;
use App\Enums\AiCreditUse;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Relaticle\Sequences\Actions\ActAsSystem;
use Relaticle\Sequences\Agents\StepTextAgent;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\VariableContext;
use Relaticle\Sequences\Exceptions\DeliveryWaiting;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\VariableValuesQuery;
use Throwable;

#[Tries(1)]
#[Timeout(280)]
#[UniqueFor(540)]
final class WriteStepTexts implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    // The run looks again after this time, in case the worker that wrote its texts was killed.
    public const int LOST_AFTER_MINUTES = 10;

    private const int CREDITS = 1;

    private const int MAX_LENGTH = 2000;

    // A charge and a refund settle the same key once, so every try holds its credits under its own.
    private readonly string $attempt;

    public function __construct(
        private readonly string $workspaceId,
        private readonly string $enrollmentId,
        private readonly string $stepId,
    ) {
        $this->attempt = (string) Str::ulid();
        $this->onQueue('imports');
    }

    public function uniqueId(): string
    {
        return "$this->enrollmentId:$this->stepId";
    }

    public function handle(ActAsSystem $system, AiCredits $credits, VariableValuesQuery $values): void
    {
        $workspace = Workspace::query()->find($this->workspaceId);
        if (! $workspace instanceof Workspace) {
            return;
        }
        $system->execute($workspace, function () use ($workspace, $credits, $values): void {
            $row = Enrollment::query()->find($this->enrollmentId);
            if (! $row instanceof Enrollment || ! $row->awaits($this->stepId, DeliveryWaiting::AI_TEXT)) {
                return;
            }
            $owner = User::query()->memberOf($workspace)->find($row->owner_id);
            $hold = null;
            if ($owner instanceof User) {
                $owner->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
                $definition = $row->definition();
                $steps = $row->input()->steps($definition);
                $facts = $values->facts($owner, VariableContext::forRun($row, $owner, $definition->timezone, $steps));
                try {
                    foreach ($row->remaining($definition)[0]->unwritten($row->ai_texts ?? []) as $prompt) {
                        $hold ??= $this->write($workspace, $owner, $credits, $prompt, $facts);
                    }
                } catch (Throwable $error) {
                    report($error);
                    $this->settle(AutomationHold::AI_FAILED, again: true);

                    return;
                }
            }
            $this->settle($hold);
        });
    }

    public function failed(): void
    {
        $workspace = Workspace::query()->find($this->workspaceId);
        if (! $workspace instanceof Workspace) {
            return;
        }
        resolve(ActAsSystem::class)->execute($workspace, function () use ($workspace): void {
            $definition = Enrollment::query()->find($this->enrollmentId)?->definition();
            foreach ($definition instanceof Definition ? $definition->steps : [] as $step) {
                foreach ($step->id === $this->stepId ? $step->prompts : [] as $prompt) {
                    resolve(AiCredits::class)->release($workspace, $this->key($prompt['id']));
                }
            }
            $this->settle(AutomationHold::AI_FAILED);
        });
    }

    /**
     * @param  array{id: string, instruction: string, length: string}  $prompt
     * @param  array<string, string>  $facts
     * @return string|null what holds the step, or null when the text is there
     */
    private function write(Workspace $workspace, User $owner, AiCredits $credits, array $prompt, array $facts): ?string
    {
        $key = $this->key($prompt['id']);
        if (! $credits->reserve($workspace, $owner, self::CREDITS, $key)) {
            return AutomationHold::AI_CREDITS;
        }
        try {
            $response = $this->ask($prompt, $facts);
            $text = $response instanceof StructuredAgentResponse ? Str::squish((string) ($response->structured['text'] ?? '')) : '';
            $usable = $text !== '' && mb_strlen($text) <= self::MAX_LENGTH;
            if ($usable && $this->store($prompt['id'], $text)) {
                $credits->charge($workspace, $owner, AiCreditUse::Sequence, self::CREDITS, (string) $response->meta->model, $response->usage->uncachedInputTokens(), $response->usage->outputTokens, 0, $key);
            } else {
                $credits->release($workspace, $key);
            }

            return $usable ? null : AutomationHold::AI_FAILED;
        } catch (Throwable $error) {
            $credits->release($workspace, $key);

            throw $error;
        }
    }

    /**
     * @param  array{id: string, instruction: string, length: string}  $prompt
     * @param  array<string, string>  $facts
     */
    private function ask(array $prompt, array $facts): AgentResponse
    {
        $data = static fn (string $text): string => str_replace(['<', '>'], ['&lt;', '&gt;'], Str::squish($text));
        $record = implode("\n", array_map(static fn (string $label, string $value): string => $data($label).': '.$data($value), array_keys($facts), $facts));

        return new StepTextAgent($prompt['length'])->prompt(
            "<instruction>{$data($prompt['instruction'])}</instruction>\n<record>\n$record\n</record>",
            provider: StepTextAgent::providers(),
        );
    }

    // False when the run ended or another try was faster: the first text of a prompt is the one that stays.
    private function store(string $promptId, string $text): bool
    {
        return DB::transaction(function () use ($promptId, $text): bool {
            $row = Enrollment::query()->whereNull('ended_at')->lockForUpdate()->find($this->enrollmentId);

            return $row instanceof Enrollment && ! isset($row->ai_texts[$promptId])
                && $row->update(['ai_texts' => [...($row->ai_texts ?? []), $promptId => $text]]);
        });
    }

    // The run looks at its step again at once, or waits for its owner when a text is missing.
    private function settle(?string $hold, bool $again = false): void
    {
        DB::transaction(function () use ($hold, $again): void {
            $row = Enrollment::query()->lockForUpdate()->find($this->enrollmentId);
            $run = $row?->run()->lockForUpdate()->first();
            if ($row === null || $run === null || ! $row->setRelation('run', $run)->awaits($this->stepId, DeliveryWaiting::AI_TEXT)) {
                return;
            }
            $now = now();
            $run->defer(DeliveryWaiting::AI_TEXT, $now);
            if ($hold !== null) {
                resolve(AdvanceRun::class)->execute($run, $this->stepId, AutomationHold::eventKey($hold), $again && $run->attempts < AdvanceRun::RETRIES ? 'failed' : 'blocked', $now, null);
            }
        });
    }

    private function key(string $promptId): string
    {
        return "sequence-text-$promptId-$this->attempt";
    }
}
