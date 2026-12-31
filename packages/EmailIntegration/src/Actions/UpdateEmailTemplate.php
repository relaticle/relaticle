<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Illuminate\Support\Arr;
use Relaticle\EmailIntegration\Models\EmailTemplate;

final readonly class UpdateEmailTemplate
{
    /**
     * @param  array{name: string, subject: string, body_html: string, is_shared: bool}  $data
     */
    public function execute(User $user, EmailTemplate $template, array $data): void
    {
        abort_unless($user->can('update', $template), 403);

        // Once its creator is gone, a template that is not shared belongs to nobody.
        $template->update($template->created_by === null ? Arr::except($data, 'is_shared') : $data);
    }
}
