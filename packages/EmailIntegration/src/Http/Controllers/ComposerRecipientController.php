<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\EmailIntegration\Services\ComposerRecipients;

/**
 * The people a mass email goes to, found by the company they work at or by the addresses already in To.
 */
final readonly class ComposerRecipientController
{
    public function __invoke(Request $request, #[CurrentUser] User $user, ComposerRecipients $recipients): JsonResponse
    {
        $request->validate([
            'company' => ['nullable', 'string', 'max:36'],
            'addresses' => ['required_without:company', 'list', 'max:500'],
            'addresses.*' => ['string', 'max:320'],
        ]);

        /** @var list<string> $addresses */
        $addresses = $request->array('addresses');

        return response()->json(['recipients' => $request->filled('company')
            ? $recipients->companyTeam($user, $request->string('company')->toString())
            : $recipients->fromAddresses($user, $addresses)]);
    }
}
