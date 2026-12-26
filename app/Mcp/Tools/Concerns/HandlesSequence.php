<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

use App\Mcp\Schema\SequenceSchema;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\SequenceLinks;
use Relaticle\Sequences\Queries\SequencesQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait HandlesSequence
{
    use ChecksTokenAbility;
    use HasExplicitToolAnnotations;

    abstract protected function operation(): string;

    public function description(): string
    {
        return SequenceSchema::description($this->operation());
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return SequenceSchema::schema($this->operation(), $schema);
    }

    /** @return array<string, Type> */
    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->array()->items($schema->object())->required()
                ->description('One result per record, in the order sent. A record that failed carries `error`. Read every result before reporting success.'),
            'total' => $schema->integer(),
            'page' => $schema->integer(),
            'has_more' => $schema->boolean(),
        ];
    }

    public function handle(Request $request, SequencesQuery $query, HandleSequence $handler, SequenceLinks $links): Response|ResponseFactory
    {
        $operation = new SequenceOperation($this->operation());

        foreach ($operation->abilities() as $ability) {
            if (($denied = $this->denyIfTokenCannot($ability)) instanceof Response) {
                return $denied;
            }
        }

        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $connection = AgentConnection::fromToken($user->currentAccessToken());

        try {
            $result = $operation->isWrite()
                ? $handler->execute($user, $operation->operation, $request->all(), $connection)
                : $query->read($user, $operation->operation, $request->all(), $connection);
        } catch (ModelNotFoundException|HttpException $exception) {
            return Response::error(SequenceOperation::errorText($exception));
        }

        return Response::structured($links->attach($user, $operation->operation, $result));
    }

    protected function readOnlyHint(): bool
    {
        return ! new SequenceOperation($this->operation())->isWrite();
    }

    protected function destructiveHint(): bool
    {
        return in_array($this->operation(), [SequenceOperation::SAVE, SequenceOperation::COMMAND, SequenceOperation::MANAGE], true);
    }

    protected function idempotentHint(): bool
    {
        return $this->operation() !== SequenceOperation::SAVE;
    }

    protected function openWorldHint(): bool
    {
        return in_array($this->operation(), [SequenceOperation::ENROLL, SequenceOperation::COMMAND], true);
    }
}
