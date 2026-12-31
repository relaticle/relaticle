<?php

declare(strict_types=1);

namespace App\Web\Attributes\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Attributes\Queries\AttributesQuery;
use App\Models\Workspace;
use App\Web\Attributes\Support\AttributeWriter;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;

final readonly class AttributeActivationController
{
    public function __construct(
        #[ActiveWorkspace] private Workspace $workspace,
        private AttributesQuery $attributes,
        private AttributeWriter $writer,
    ) {}

    public function store(#[RouteParameter('attribute')] string $id): RedirectResponse
    {
        $this->writer->setActive($this->attributes->find($this->workspace, $id), true);

        return back();
    }

    public function destroy(#[RouteParameter('attribute')] string $id): RedirectResponse
    {
        $this->writer->setActive($this->attributes->find($this->workspace, $id), false);

        return back();
    }
}
