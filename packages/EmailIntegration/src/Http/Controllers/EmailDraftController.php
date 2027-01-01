<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\EmailIntegration\Actions\DeleteEmailDraftAction;
use Relaticle\EmailIntegration\Data\ComposerNotice;

final readonly class EmailDraftController
{
    public function destroy(Request $request, #[CurrentUser] User $user, DeleteEmailDraftAction $delete): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:'.RecordTable::MAX_SELECTED], 'ids.*' => ['string']]);

        $ids = $request->array('ids');

        foreach ($ids as $id) {
            $delete->executeIfExists($user, $id);
        }

        return response()->json(new ComposerNotice('success', trans_choice('filament/pages/email-inbox.drafts.notifications.bulk_deleted', count($ids), ['count' => count($ids)])));
    }
}
