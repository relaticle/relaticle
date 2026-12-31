<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Domain\Account\Actions\CreateAccessToken;
use App\Domain\Account\Actions\DeleteAccessToken;
use App\Domain\Account\Actions\UpdateAccessTokenPermissions;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Web\Account\Requests\AccessTokenRequest;
use App\Web\Account\ViewModels\AccessTokensViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class AccessTokenController
{
    public function index(): Response
    {
        return Inertia::render('Account/AccessTokens', resolve(AccessTokensViewModel::class));
    }

    // Answers with the token itself, so the session never holds it.
    public function store(AccessTokenRequest $request, #[CurrentUser] User $user, CreateAccessToken $create): JsonResponse
    {
        ['name' => $name, 'workspace_id' => $workspaceId, 'permissions' => $permissions, 'expiration' => $days] = $request->validated();

        return response()->json(['token' => $create->execute($user, $name, $workspaceId, $permissions, (int) $days)]);
    }

    public function update(Request $request, #[CurrentUser] User $user, #[RouteParameter('token')] string $token, UpdateAccessTokenPermissions $update): RedirectResponse
    {
        ['permissions' => $permissions] = $request->validate(
            ['permissions' => ['required', 'array', 'list'], 'permissions.*' => ['string']],
            attributes: ['permissions' => mb_strtolower(__('access-tokens.form.permissions'))],
        );

        $update->execute($user, $this->find($user, $token), $permissions);

        Inertia::flash('toast', ['status' => 'success', 'title' => __('access-tokens.notifications.permissions_updated')]);

        return back();
    }

    public function destroy(#[CurrentUser] User $user, #[RouteParameter('token')] string $token, DeleteAccessToken $delete): RedirectResponse
    {
        $delete->execute($user, $this->find($user, $token));

        Inertia::flash('toast', ['status' => 'success', 'title' => __('access-tokens.notifications.deleted')]);

        return back();
    }

    private function find(User $user, string $token): PersonalAccessToken
    {
        /** @var PersonalAccessToken */
        return $user->tokens()->findOrFail($token);
    }
}
