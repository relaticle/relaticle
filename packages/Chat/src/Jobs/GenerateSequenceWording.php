<?php

declare(strict_types=1);

namespace Relaticle\Chat\Jobs;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Support\Facades\Cache;
use Relaticle\Chat\Agents\SequenceWriter;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Enums\RefundCause;
use Relaticle\Chat\Services\AiModelResolver;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Sequences\Actions\DeliverWording;
use Relaticle\Sequences\Data\WordingRequest;
use RuntimeException;
use Throwable;

#[Timeout(60)]
#[MaxExceptions(1)]
final class GenerateSequenceWording implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly WordingRequest $request) {}

    public static function reservationKey(string $requestId): string
    {
        return "reserve-wording-$requestId";
    }

    public static function resolutionKey(string $requestId): string
    {
        return "resolve-wording-$requestId";
    }

    public function handle(CreditService $credits, AiModelResolver $models, DeliverWording $deliver): void
    {
        // One model call per request: a second delivery of the job finds the claim and stops.
        if (! Cache::add('chat:wording-claim:'.$this->request->id, true, now()->addMinutes(WordingRequest::TTL_MINUTES))) {
            return;
        }
        $workspace = Workspace::query()->find($this->request->workspaceId);
        $user = $workspace instanceof Workspace ? User::query()->memberOf($workspace)->find($this->request->userId) : null;
        // Nobody reads the result any more, or the asker left: no model call, and the credit goes back.
        if (! $workspace instanceof Workspace || ! $user instanceof User || ! $this->request->awaited()) {
            if ($workspace instanceof Workspace) {
                $credits->refundReservation($workspace, RefundCause::NotStarted, resolutionKey: self::resolutionKey($this->request->id));
            }
            $deliver->execute($this->request, null);

            return;
        }
        $user->setRelation('currentWorkspace', $workspace);

        try {
            $model = $models->resolve($user);
            $response = (new SequenceWriter)->prompt($this->prompt(), provider: $model['provider'], model: $model['model']);
            $text = trim((string) ($response['text'] ?? ''));
            throw_if($text === '', RuntimeException::class, 'The model returned no wording.');
            $credits->settleReservation($workspace, $user, AiCreditType::Writing, $model['model'] ?? $response->meta->model ?? 'unknown',
                $response->usage, resolutionKey: self::resolutionKey($this->request->id));
        } catch (Throwable $error) {
            report($error);
            $credits->refundReservation($workspace, RefundCause::Failed, resolutionKey: self::resolutionKey($this->request->id));
            $deliver->execute($this->request, null);

            return;
        }
        $deliver->execute($this->request, $text);
    }

    public function failed(?Throwable $error): void
    {
        $workspace = Workspace::query()->find($this->request->workspaceId);
        if ($workspace instanceof Workspace) {
            resolve(CreditService::class)->refundReservation($workspace, RefundCause::Failed, resolutionKey: self::resolutionKey($this->request->id));
        }
        resolve(DeliverWording::class)->execute($this->request, null);
    }

    private function prompt(): string
    {
        $field = match ([$this->request->kind, $this->request->field]) {
            ['email', 'subject'] => 'email subject',
            ['email', 'body'] => 'email body',
            ['note', 'body'] => 'note body',
            default => 'instructions of a reminder task for a colleague',
        };
        $variables = implode(', ', array_map(static fn (string $name): string => '{{'.$name.'}}', $this->request->variables));

        return "<instruction>\n{$this->request->instruction}\n</instruction>\n<field>$field</field>\n"
            ."<text>\n{$this->request->text}\n</text>\n<variables>".($variables === '' ? 'none' : $variables).'</variables>';
    }
}
