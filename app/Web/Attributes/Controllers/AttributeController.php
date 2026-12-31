<?php

declare(strict_types=1);

namespace App\Web\Attributes\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Attributes\Queries\AttributesQuery;
use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use App\Web\Attributes\Presenters\AutofillChoices;
use App\Web\Attributes\Requests\AttributeRequest;
use App\Web\Attributes\ViewModels\AttributeFormViewModel;
use App\Web\Attributes\ViewModels\AttributesViewModel;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\CustomAttributes\Contracts\FieldWriter;
use Relaticle\CustomAttributes\CustomAttributes;

final readonly class AttributeController
{
    public function __construct(
        #[ActiveWorkspace] private Workspace $workspace,
        private AttributesQuery $attributes,
        private AutofillChoices $autofill,
        private FieldWriter $writer,
    ) {}

    public function index(): Response
    {
        Gate::authorize('manageAttributes', $this->workspace);

        return Inertia::render('Workspace/Attributes', resolve(AttributesViewModel::class));
    }

    public function create(#[RouteParameter('entity')] CrmEntity $entity): JsonResponse
    {
        Gate::authorize('manageAttributes', $this->workspace);

        return response()->json(new AttributeFormViewModel($this->autofill, $this->workspace, $entity));
    }

    public function store(AttributeRequest $request, #[RouteParameter('entity')] CrmEntity $entity): RedirectResponse
    {
        $this->writer->create($entity->value, $request->toData());

        return back();
    }

    public function edit(#[RouteParameter('attribute')] string $id): JsonResponse
    {
        $attribute = $this->unlocked($id);

        return response()->json(new AttributeFormViewModel($this->autofill, $this->workspace, CrmEntity::from($attribute->entity_type), $attribute));
    }

    public function update(AttributeRequest $request, #[RouteParameter('attribute')] string $id): RedirectResponse
    {
        $this->writer->update($this->unlocked($id), $request->toData());

        return back();
    }

    public function destroy(#[RouteParameter('attribute')] string $id): RedirectResponse
    {
        $this->writer->delete($this->attributes->find($this->workspace, $id));

        return back();
    }

    private function unlocked(string $id): CustomAttribute
    {
        Gate::authorize('manageAttributes', $this->workspace);

        $attribute = $this->attributes->find($this->workspace, $id);

        abort_if(CustomAttributes::locked($attribute), 403);

        return $attribute;
    }
}
