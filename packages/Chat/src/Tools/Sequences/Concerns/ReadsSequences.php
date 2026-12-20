<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\Sequences\Concerns;

use App\Mcp\Schema\SequenceSchema;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Services\Tools\SequenceDisplay;
use Relaticle\Chat\Tools\Concerns\LocalisesDatetimes;
use Relaticle\Chat\Tools\Concerns\ReportsValidationFailures;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\SequenceLinks;
use Relaticle\Sequences\Queries\SequencesQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait ReadsSequences
{
    use LocalisesDatetimes;
    use ReportsValidationFailures;

    abstract protected function operation(): string;

    public function description(): string
    {
        return SequenceSchema::description($this->operation());
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...SequenceSchema::schema($this->operation(), $schema),
            'lookup' => $schema->boolean()->description('Set true when you call this only to get ids or values for another tool call: the user then sees no table or card. Leave unset when the user asks to see the result.'),
        ];
    }

    public function handle(Request $request): string
    {
        /** @var User $user */
        $user = auth()->user();
        $operation = $this->operation();
        $input = $request->all();
        $lookup = filter_var($input['lookup'] ?? false, FILTER_VALIDATE_BOOL);
        unset($input['lookup']);

        try {
            $result = resolve(SequenceLinks::class)->attach($user, $operation, resolve(SequencesQuery::class)->read($user, $operation, $input));
        } catch (ValidationException $exception) {
            return $this->validationError($exception);
        } catch (ModelNotFoundException) {
            return (string) json_encode(['error' => __('sequences::enroll.unavailable')], JSON_UNESCAPED_SLASHES);
        } catch (HttpException $exception) {
            return (string) json_encode([
                'error' => $exception->getStatusCode() === 403 ? __('sequences::work.denied') : __('sequences::enroll.unavailable'),
            ], JSON_UNESCAPED_SLASHES);
        }

        if ($operation === SequenceOperation::PREVIEW) {
            $result['data'] = array_map(static fn (array $row): array => Arr::except($row, ['record.approval']), $result['data']);
        }

        $payload = $this->localiseDatetimes($result, $user);

        if (! $lookup) {
            $payload['display_block'] = resolve(SequenceDisplay::class)->block($user, $operation, $result);
        }

        return (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
