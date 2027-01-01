<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\ChangeRecords;
use App\Domain\Records\Enums\RecordChange;
use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;

final readonly class RecordChangeController
{
    public function update(Request $request, #[RouteParameter('records')] RecordPage $records, #[RouteParameter('change')] RecordChange $change, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ChangeRecords $changeRecords): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:'.RecordTable::MAX_SELECTED], 'ids.*' => ['string']]);

        $refusals = $changeRecords->execute($user, $workspace, $records->entity(), $change, $request->array('ids'));

        if ($refusals !== []) {
            return response()->json([
                'status' => 'warning',
                'title' => trans_choice('filament/panel.restore_blocked.bulk_title', count($refusals), ['count' => Number::format(count($refusals))]),
                'body' => implode(' ', $refusals),
            ]);
        }

        return response()->json([
            'status' => 'success',
            'title' => __($change === RecordChange::Restore ? 'filament-actions::restore.single.notifications.restored.title' : 'filament-actions::delete.single.notifications.deleted.title'),
        ]);
    }
}
