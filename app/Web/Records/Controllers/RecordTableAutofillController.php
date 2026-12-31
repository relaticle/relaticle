<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Support\RecordTable;
use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\Enrichment\AutofillRuns;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Queries\AutofillQuery;

final readonly class RecordTableAutofillController
{
    public function __construct(
        private AutofillRuns $runs,
        private AutofillQuery $query,
    ) {}

    public function index(#[RouteParameter('records')] RecordPage $records, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $this->authorize($user, $workspace);
        $attributes = $this->runs->attributes($workspace, $records->entity()->value);

        return response()->json([
            'refusal' => $this->runs->runnable($workspace, $records->entity()->value)->isEmpty() ? $this->runs->webUnavailable() : null,
            'attributes' => $attributes->map(static fn (CustomAttribute $attribute): array => [
                'id' => $attribute->getKey(),
                'name' => $attribute->name,
                'isRunnable' => AttributesAutofill::runnable($workspace, $attribute),
            ]),
        ]);
    }

    public function create(#[RouteParameter('records')] RecordPage $records, Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $this->authorize($user, $workspace);
        $attribute = $this->attribute($records, $request, $workspace);

        return response()->json(AttributesAutofill::runnable($workspace, $attribute)
            ? ['refusal' => null, ...$this->runs->recordsCost($user, $workspace, $attribute, $this->recordIds($request, $attribute))]
            : ['refusal' => $this->runs->webUnavailable()]);
    }

    public function store(#[RouteParameter('records')] RecordPage $records, Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $this->authorize($user, $workspace);
        $attribute = $this->attribute($records, $request, $workspace);

        return response()->json($this->runs->start($user, [$attribute], $this->recordIds($request, $attribute))['notices']);
    }

    private function authorize(User $user, Workspace $workspace): void
    {
        abort_unless($user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::RecordsUpdate), 403);
    }

    private function attribute(RecordPage $records, Request $request, Workspace $workspace): CustomAttribute
    {
        $request->validate([
            'attribute' => ['required', 'string'],
            'ids' => ['nullable', 'array', 'max:'.RecordTable::MAX_SELECTED],
            'ids.*' => ['string'],
        ]);

        return $this->runs->attributes($workspace, $records->entity()->value)->findOrFail($request->string('attribute')->toString());
    }

    /**
     * @return list<string> without `ids` every record the attribute can still fill
     */
    private function recordIds(Request $request, CustomAttribute $attribute): array
    {
        return $request->filled('ids') ? array_values($request->array('ids')) : $this->query->fillableRecordIds($attribute);
    }
}
