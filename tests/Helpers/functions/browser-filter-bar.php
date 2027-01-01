<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use Pest\Browser\Api\AwaitableWebpage;

const FILTER_STRIP = '[role=group][aria-label="Filters"]';

function openOn(User $user, Workspace $workspace, string $list, int $width = 1440, int $height = 900): AwaitableWebpage
{
    return visitAs($user, "/app/{$workspace->slug}/{$list}", $width, $height)
        ->assertPresent('internal:role=button[name="Add filter"s][include-hidden=true]');
}

function nameRules(int $count): string
{
    return companiesFilterQuery(companiesRules(array_map(
        static fn (int $index): array => ['field' => 'name', 'condition' => 'contains', 'value' => "chip{$index}"],
        range(0, $count - 1),
    )));
}

function chipPart(string $chip, string $part): string
{
    return inRole('group', $chip, "[data-filter-segment={$part}]");
}

function stripShows(string $element): string
{
    return '(() => { const strip = document.querySelector(`'.FILTER_STRIP."`).getBoundingClientRect(); const box = ({$element}).getBoundingClientRect(); return box.width > 0 && box.left >= strip.left - 1 && box.right <= strip.right + 1; })()";
}
