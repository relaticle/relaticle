<?php

declare(strict_types=1);

namespace App\Web\Attributes\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Attributes\Actions\ReorderAttributes;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class AttributeOrderController
{
    public function update(Request $request, #[RouteParameter('entity')] CrmEntity $entity, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ReorderAttributes $reorder): RedirectResponse
    {
        /** @var array{ids: list<string>} $order */
        $order = $request->validate(['ids' => ['required', 'array', 'list'], 'ids.*' => ['string']]);

        $reorder->execute($user, $workspace, $entity, $order['ids']);

        return back();
    }
}
