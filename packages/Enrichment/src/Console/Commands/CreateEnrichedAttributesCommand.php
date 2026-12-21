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
        if (! EnrichmentGate::configured()) {
            $this->info('Enrichment is not configured, so no workspace has an allowance.');

            return;
        }

        $force = $this->option('force') === true;
        $workspaces = 0;
        $attributes = 0;
        Workspace::query()->eachById(function (Workspace $workspace) use ($create, $force, &$workspaces, &$attributes): void {
            if (! $force) {
                $workspaces += EnrichmentGate::allowance($workspace->getKey()) > 0 ? 1 : 0;

                return;
            }

            $created = $create->execute($workspace);
            $attributes += $created;
            $workspaces += $created > 0 ? 1 : 0;
        });

        $this->info($force
            ? "Created or adopted {$attributes} enriched attribute(s) in {$workspaces} workspace(s)."
            : "{$workspaces} workspace(s) have an allowance. Run with --force to create their enriched attributes.");
    }
}
