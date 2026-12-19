<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Console\Commands;

use App\Models\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Relaticle\Enrichment\Actions\CreateEnrichedAttributes;
use Relaticle\Enrichment\EnrichmentGate;

#[Description('Create the enriched attributes in every workspace with an enrichment allowance')]
#[Signature('enrichment:attributes {--force : Create them, instead of only reporting the workspaces}')]
final class CreateEnrichedAttributesCommand extends Command
{
    public function handle(CreateEnrichedAttributes $create): void
    {
        $workspaces = 0;
        $attributes = 0;
        Workspace::query()->eachById(function (Workspace $workspace) use ($create, &$workspaces, &$attributes): void {
            if (EnrichmentGate::allowance($workspace->getKey()) <= 0) {
                return;
            }

            $workspaces++;
            if ($this->option('force') === true) {
                $attributes += $create->execute($workspace);
            }
        });

        $this->info($this->option('force') === true
            ? "Created or adopted {$attributes} enriched attribute(s) in {$workspaces} workspace(s)."
            : "{$workspaces} workspace(s) have an allowance. Run with --force to create their enriched attributes.");
    }
}
