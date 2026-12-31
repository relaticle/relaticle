<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\ViewModels;

use App\Models\User;
use Illuminate\Contracts\Support\Arrayable;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Services\ComposerContent;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class EmailTemplateFormViewModel implements Arrayable
{
    public function __construct(private User $user, private EmailTemplate $template, private ComposerContent $content) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->template->name,
            'subject' => (string) $this->template->subject,
            'text' => $this->content->forEditor($this->user, (string) $this->template->body_html),
            'isShared' => $this->template->is_shared,
            'canShare' => $this->template->created_by !== null,
        ];
    }
}
