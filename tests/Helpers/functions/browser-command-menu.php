<?php

declare(strict_types=1);

use App\Models\Company;
use Pest\Browser\Api\AwaitableWebpage;

const COMMAND_INPUT = '[data-command-menu] input[role="combobox"]';

function commandRow(Company|string $row): string
{
    $key = $row instanceof Company ? "company:{$row->getKey()}" : $row;

    return "[data-command-row=\"{$key}\"]";
}

function openCompaniesPage(?int $width = 1440, ?int $height = 900): AwaitableWebpage
{
    return visitAs(test()->user, '/app/'.test()->workspace->slug.'/companies', $width, $height)
        ->assertScript(asyncAlpineComponentsLoaded());
}

function commandAction(string $action): string
{
    return "[data-command-action=\"{$action}\"]";
}
