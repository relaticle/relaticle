<?php

declare(strict_types=1);

namespace App\Web\Frame\ViewModels;

use App\Web\Frame\Enums\Notice;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class NoticeViewModel implements ProvidesInertiaProperties
{
    public function __construct(private Notice $notice, private int $seconds) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'notice' => $this->notice,
            'app' => url()->getAppUrl(),
            'strings' => [
                'heading' => $this->notice->heading(),
                'text' => $this->notice->text($this->seconds),
                'back' => __('Back to Relaticle'),
            ],
        ];
    }
}
