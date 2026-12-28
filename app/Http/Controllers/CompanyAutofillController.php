<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CrmEntity;
use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\Enrichment\AutofillRuns;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Queries\AutofillQuery;

final readonly class CompanyAutofillController
{
    public function __construct(
        private CompaniesTable $table,
        private AutofillRuns $runs,
        private AutofillQuery $query,
    ) {}

    public function index(#[CurrentUser] User $user): JsonResponse
    {
        $workspace = $this->workspace($user);
        $attributes = $this->runs->attributes($workspace, CrmEntity::Company->value);

        return response()->json([
            'refusal' => $this->runs->runnable($workspace, CrmEntity::Company->value)->isEmpty() ? $this->runs->webUnavailable() : null,
            'attributes' => $attributes->map(static fn (CustomAttribute $attribute): array => [
                'id' => $attribute->getKey(),
                'name' => $attribute->name,
                'isRunnable' => AttributesAutofill::runnable($workspace, $attribute),
            ]),
        ]);
    }

    public function create(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $workspace = $this->workspace($user);
        $attribute = $this->attribute($request, $workspace);

        return response()->json([
            'refusal' => AttributesAutofill::runnable($workspace, $attribute) ? null : $this->runs->webUnavailable(),
            ...$this->runs->recordsCost($user, $workspace, $attribute, $this->recordIds($request, $attribute)),
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $attribute = $this->attribute($request, $this->workspace($user));

        return response()->json($this->runs->start($user, [$attribute], $this->recordIds($request, $attribute))['notices']);
    }

    private function workspace(User $user): Workspace
    {
        $workspace = $this->table->workspace();
        abort_unless($user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::RecordsUpdate), 403);

        return $workspace;
    }

    private function attribute(Request $request, Workspace $workspace): CustomAttribute
    {
        $request->validate([
            'attribute' => ['required', 'string'],
            'ids' => ['nullable', 'array', 'max:'.CompaniesTable::MAX_SELECTED],
            'ids.*' => ['string'],
        ]);

        return $this->runs->attributes($workspace, CrmEntity::Company->value)->findOrFail($request->string('attribute')->toString());
    }

    /**
     * @return list<string> without `ids` every company the attribute can still fill
     */
    private function recordIds(Request $request, CustomAttribute $attribute): array
    {
        return $request->filled('ids') ? array_values($request->array('ids')) : $this->query->fillableRecordIds($attribute);
    }
}
