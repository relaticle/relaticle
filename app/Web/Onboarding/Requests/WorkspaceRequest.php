<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Requests;

use App\Actions\Jetstream\CreateWorkspace;
use App\Domain\Onboarding\Data\NewWorkspace;
use App\Models\Workspace;
use App\Rules\ValidWorkspaceSlug;
use App\Rules\WithoutWebLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class WorkspaceRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...CreateWorkspace::rules(),
            // One that follows the name moves on by itself when another workspace took it.
            'slug' => ['required', 'string', 'max:255', new ValidWorkspaceSlug, ...$this->isHandleDerived() ? [] : ['unique:workspaces,slug']],
            // Only somebody without a workspace is asked for it.
            'user_name' => ['sometimes', 'required', 'string', 'max:255', new WithoutWebLink],
            'logo' => ['nullable', 'file', 'mimetypes:'.implode(',', Workspace::LOGO_MIME_TYPES), 'max:'.Workspace::LOGO_MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $form = 'filament/pages/workspaces.create_workspace.form';

        return [
            'name' => Str::lcfirst(__("{$form}.workspace_name.label")),
            'slug' => Str::lcfirst(__("{$form}.workspace_handle.label")),
            'user_name' => Str::lcfirst(__("{$form}.your_name.label")),
            'logo' => Str::lcfirst(__("{$form}.company_logo.label")),
            'onboarding_referral_prompt' => __("{$form}.referral_prompt_validation_attribute"),
        ];
    }

    public function toInput(): NewWorkspace
    {
        return new NewWorkspace(
            attributes: $this->safe()->except(['slug', 'user_name', 'logo']),
            handle: $this->string('slug')->value(),
            isHandleDerived: $this->isHandleDerived(),
            isFirstRun: $this->boolean('is_first_run'),
            userName: $this->has('user_name') ? $this->string('user_name')->value() : null,
            logo: $this->file('logo'),
        );
    }

    private function isHandleDerived(): bool
    {
        return $this->boolean('is_slug_derived');
    }
}
