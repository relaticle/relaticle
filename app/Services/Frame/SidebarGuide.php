<?php

declare(strict_types=1);

namespace App\Services\Frame;

use App\Data\ActivationStepData;
use App\Filament\Pages\ChatConversation;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivationGuide;
use App\Support\IconPath;

final readonly class SidebarGuide
{
    public function __construct(private ActivationGuide $guide) {}

    /**
     * @return array{steps: list<array{key: string, label: string, icon: string, url: string, isDone: bool}>, sync: array{percent: ?int}|null, hasSampleData: bool, canRemoveSampleData: bool}|null
     */
    public function for(User $user, Workspace $workspace): ?array
    {
        $steps = $this->guide->openSteps($user, $workspace);

        if ($steps === null) {
            return null;
        }

        $sync = $this->guide->emailSyncProgress($user, $workspace);

        return [
            'steps' => array_map(static fn (ActivationStepData $step): array => [
                'key' => $step->key,
                'label' => $step->label,
                'icon' => IconPath::for($step->icon),
                'url' => $step->url ?? ChatConversation::getUrl(['prompt' => $step->prompt]),
                'isDone' => $step->complete,
            ], $steps),
            'sync' => $sync === null ? null : ['percent' => $sync['showsPercent'] ? $sync['percent'] : null],
            'hasSampleData' => $this->guide->hasSampleData($workspace),
            'canRemoveSampleData' => $this->guide->canRemoveSampleData($user, $workspace),
        ];
    }
}
