<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\Chat\Actions\SetWebSearchPreference;
use Relaticle\Chat\Enums\WebSearchPreference;
use Relaticle\Chat\Http\Presenters\WebSearchSetting;
use Relaticle\Chat\Http\ViewModels\AssistantSettingsViewModel;

final readonly class AssistantSettingsController
{
    public function index(): Response
    {
        return Inertia::render('Account/Assistant', resolve(AssistantSettingsViewModel::class));
    }

    public function update(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, WebSearchSetting $setting, SetWebSearchPreference $set): RedirectResponse
    {
        abort_unless($setting->isOpen($workspace), 403);

        ['web_search' => $preference] = $request->validate(['web_search' => ['required', Rule::enum(WebSearchPreference::class)]]);
        $set->execute($user, WebSearchPreference::from($preference));

        Inertia::flash('toast', ['status' => 'success', 'title' => __('Saved')]);

        return back();
    }
}
