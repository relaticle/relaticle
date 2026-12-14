<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Http\Controllers;

use App\Models\User;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;
use Relaticle\Cloud\Enrichment\Actions\HandleEnrichment;
use Relaticle\Cloud\Enrichment\Enums\EnrichmentKind;
use Relaticle\Cloud\Enrichment\Enums\EnrichmentOperation;

#[Group('Enrichment', 'Private pilot. Requires a workspace token with read, update and explicit enrichment:use. Requests expire in ten minutes. Use the same token throughout.')]
final readonly class EnrichmentController
{
    private const array EXAMPLE = [
        'id' => 'ac595c4c-0530-441b-8f2e-6bec8ca824dc', 'kind' => EnrichmentKind::PeopleLinkedIn->value,
        'record_id' => '01jz8x0m6v1b4n7q2r5t8w9y3a', 'expires_at' => '2026-12-13T12:10:00Z',
    ];

    public function __construct(private HandleEnrichment $handler) {}

    #[Endpoint('Preview a lookup', 'Show the full disclosure. Ask before running. Reuses an active request without spending.')]
    #[BodyParam('kind', 'string', required: true, example: EnrichmentKind::PeopleLinkedIn->value)]
    #[BodyParam('record_id', 'string', 'Person ULID.', required: true, example: self::EXAMPLE['record_id'])]
    #[Response(['data' => [...self::EXAMPLE, 'status' => 'pending', 'disclosure' => ['notice' => 'Use only details obtained outside synced email and calendars.', 'email' => 'nora@example.test', 'recipients' => ['Descovo via Treg'], 'monthly_limit' => 500]]])]
    public function store(Request $request): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::Request);
    }

    #[Endpoint('Run a confirmed lookup', 'Uses one lookup. Show evidence for each suggestion. Never choose a profile automatically.')]
    #[Response(['data' => [...self::EXAMPLE, 'status' => 'review', 'suggestions' => [['id' => '42ad9862-5cda-44fe-9965-942a0cda8904', 'url' => 'https://www.linkedin.com/in/nora', 'evidence' => ['Found by email.']]]]])]
    public function run(Request $request, string $id): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::Run, $id);
    }

    #[Endpoint('Recover a lookup', 'Returns pending, running, review, applied, dismissed or failed. A failed lookup includes an error code. Never repeats a lookup.')]
    #[Response(['data' => [...self::EXAMPLE, 'status' => 'running']])]
    public function show(Request $request, string $id): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::Get, $id);
    }

    #[Endpoint('Save the selected suggestion', 'Saves only the selected LinkedIn URL if the destination is still empty.')]
    #[BodyParam('suggestion_id', 'string', 'Suggestion UUID from this review.', required: true, example: '42ad9862-5cda-44fe-9965-942a0cda8904')]
    #[Response(['data' => [...self::EXAMPLE, 'status' => 'applied']])]
    public function apply(Request $request, string $id): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::Apply, $id);
    }

    #[Endpoint('Dismiss a preview or review', 'Discards suggestions without editing the record.')]
    #[Response(['data' => [...self::EXAMPLE, 'status' => 'dismissed']])]
    public function dismiss(Request $request, string $id): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::Dismiss, $id);
    }

    private function respond(Request $request, EnrichmentOperation $operation, ?string $id = null): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $input = $request->all();
        if (array_key_exists('id', $input)) {
            throw ValidationException::withMessages(['id' => 'Supply the request ID in the path only.']);
        }

        try {
            $result = $this->handler->execute($user, $operation, $id === null ? $input : ['id' => $id, ...$input]);

            return response()->json(['data' => $result]);
        } catch (DomainException $error) {
            return response()->json(['message' => $error->getMessage()], match ($error->getMessage()) {
                'forbidden' => 403,
                'expired' => 404,
                'limit', 'budget' => 429,
                default => 409,
            });
        }
    }
}
