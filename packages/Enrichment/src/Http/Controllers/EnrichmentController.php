<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Http\Controllers;

use App\Enums\CreationSource;
use App\Models\User;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\Response;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentOperation;

#[Group('Enrichment', 'Private pilot. Requires a workspace token with read, update and explicit enrichment:use. Every list takes 1 to 50 items, and each item in the answer carries its own status or error code.')]
final readonly class EnrichmentController
{
    private const array EXAMPLE = [
        'id' => '01kcqk2n8d7w3r5t9v1x4z6b8c', 'kind' => EnrichmentKind::PeopleLinkedIn->value,
        'record_id' => '01jz8x0m6v1b4n7q2r5t8w9y3a',
    ];

    private const array CANDIDATE = [
        'id' => '42ad9862-5cda-44fe-9965-942a0cda8904', 'values' => ['linkedin' => 'https://www.linkedin.com/in/nora'],
        'profile' => ['name' => 'Nora Reyes'], 'evidence' => ['Found by email.'],
    ];

    public function __construct(private HandleEnrichment $handler) {}

    #[Endpoint('List enrichments', 'Lists the workspace\'s enrichments, newest first. Filter by status to find the ones that wait for review.')]
    #[QueryParam('status', 'string', 'pending, queued, running, review, applied, dismissed, no_match, failed, restricted or expired.', required: false, example: 'review')]
    #[QueryParam('kind', 'string', required: false, example: EnrichmentKind::PeopleLinkedIn->value)]
    #[QueryParam('per_page', 'integer', 'Up to 100.', required: false, example: 25)]
    #[QueryParam('page', 'integer', required: false, example: 1)]
    #[Response(['data' => [[...self::EXAMPLE, 'status' => 'review', 'candidates' => [self::CANDIDATE]]], 'meta' => ['page' => 1, 'per_page' => 25, 'total' => 1, 'has_more' => false]])]
    public function index(Request $request): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::List, $request->query());
    }

    #[Endpoint('Preview lookups', 'Returns one enrichment per record without sending data or spending. Show each disclosure and ask before running. A second request for the same record returns the same enrichment.')]
    #[BodyParam('kind', 'string', required: true, example: EnrichmentKind::PeopleLinkedIn->value)]
    #[BodyParam('record_ids', 'string[]', 'Person ULIDs, 1 to 50.', required: true, example: [self::EXAMPLE['record_id']])]
    #[Response(['data' => [[...self::EXAMPLE, 'status' => 'pending', 'disclosure' => ['notice' => 'Use only details obtained outside synced email and calendars.', 'emails' => ['nora@example.test'], 'recipients' => ['GetLeads via Treg', 'Descovo via Treg', 'HarvestAPI via Treg'], 'ceiling_micro' => 44455, 'credits' => 1, 'monthly_limit' => 500]]]])]
    public function store(Request $request): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::Request, $request->all());
    }

    #[Endpoint('Run confirmed lookups', 'Queues one paid lookup per enrichment that is pending, failed or expired, and leaves the rest alone. Read the result later with the list or the single enrichment.')]
    #[BodyParam('ids', 'string[]', 'Enrichment ULIDs, 1 to 50.', required: true, example: [self::EXAMPLE['id']])]
    #[BodyParam('again', 'boolean', 'Also runs a dismissed, missed or applied enrichment. One id only, and only on the user\'s explicit ask.', required: false, example: false)]
    #[Response(['data' => [[...self::EXAMPLE, 'status' => 'queued']]])]
    public function run(Request $request): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::Run, $request->all());
    }

    #[Endpoint('Read an enrichment', 'Returns the status, the disclosure while a lookup can run, and the candidates while a review waits. Never repeats a lookup.')]
    #[Response(['data' => [...self::EXAMPLE, 'status' => 'review', 'candidates' => [self::CANDIDATE]]])]
    public function show(Request $request, string $id): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::Get, ['id' => $id]);
    }

    #[Endpoint('Save reviewed candidates', 'Saves the chosen candidate\'s LinkedIn URL if the person\'s field is still empty.')]
    #[BodyParam('items', 'object[]', '1 to 50 items.', required: true, example: [['id' => self::EXAMPLE['id'], 'candidate_id' => self::CANDIDATE['id']]])]
    #[BodyParam('items[].id', 'string', 'Enrichment ULID.', required: true, example: self::EXAMPLE['id'])]
    #[BodyParam('items[].candidate_id', 'string', 'Candidate UUID from this review. Required when the review holds more than one.', required: false, example: self::CANDIDATE['id'])]
    #[Response(['data' => [[...self::EXAMPLE, 'status' => 'applied']]])]
    public function apply(Request $request): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::Apply, $request->all());
    }

    #[Endpoint('Dismiss previews or reviews', 'Discards the candidates without editing the record. A dismissed profile is never suggested again.')]
    #[BodyParam('ids', 'string[]', 'Enrichment ULIDs, 1 to 50.', required: true, example: [self::EXAMPLE['id']])]
    #[Response(['data' => [[...self::EXAMPLE, 'status' => 'dismissed']]])]
    public function dismiss(Request $request): JsonResponse
    {
        return $this->respond($request, EnrichmentOperation::Dismiss, $request->all());
    }

    /** @param array<array-key, mixed> $input */
    private function respond(Request $request, EnrichmentOperation $operation, array $input): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $result = $this->handler->execute($user, $operation, $input, CreationSource::API);
        } catch (DomainException $error) {
            return response()->json(['message' => $error->getMessage()], $error->getMessage() === 'forbidden' ? 403 : 404);
        }

        if (! array_key_exists('items', $result)) {
            return response()->json(['data' => $result]);
        }

        $meta = Arr::except($result, 'items');

        return response()->json(['data' => $result['items'], ...($meta === [] ? [] : ['meta' => $meta])]);
    }
}
