<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Data\Notice;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\EmailIntegration\Actions\RetryMailboxHistoryImportFailuresAction;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

final readonly class MailboxImportRetryController
{
    public function store(Request $request, #[RouteParameter('account')] string $account, #[CurrentUser] User $user, RetryMailboxHistoryImportFailuresAction $retry): JsonResponse
    {
        $found = ConnectedAccount::query()->whereKey($account)->where('user_id', $user->getKey())->firstOrFail();
        [$status, $words] = $retry->execute($user, $found, $request->string('batchId')->toString()) ? ['success', 'queued'] : ['danger', 'unavailable'];

        return response()->json(new Notice(
            $status,
            __("filament/notifications/mailbox-import-complete.retry.{$words}.title"),
            __("filament/notifications/mailbox-import-complete.retry.{$words}.body"),
        ));
    }
}
