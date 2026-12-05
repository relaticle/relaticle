<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Relaticle\CustomAttributes\Console\Upgrade\Steps\CleanMultiValueValidationRulesStep;
use Relaticle\CustomAttributes\Console\Upgrade\Steps\ClearCachesStep;
use Relaticle\CustomAttributes\Console\Upgrade\Steps\MigrateEmailFormatStep;
use Relaticle\CustomAttributes\Console\Upgrade\Steps\MigrateLookupFieldsStep;
use Relaticle\CustomAttributes\Console\Upgrade\Steps\MigratePhoneFormatStep;
use Relaticle\CustomAttributes\Console\Upgrade\Steps\MigrateValidationRulesFormatStep;
use Relaticle\CustomAttributes\Console\Upgrade\Steps\ValidateSchemaStep;
use Relaticle\CustomAttributes\Console\Upgrade\UpgradeStep;
use Relaticle\CustomAttributes\Console\Upgrade\UpgradeStepResult;

/**
 * Main upgrade command for custom-fields 2.x → 3.x migration.
 */
#[Description('Upgrade custom-fields data from 2.x to 3.x')]
#[Signature('custom-fields:upgrade
                            {--dry-run : Show what would be migrated without making changes}
                            {--force : Run without confirmation prompts}
                            {--skip= : Skip specific steps (comma-separated: lookup-fields,email-format,phone-format,validate-schema,clear-caches)}')]
final class UpgradeCommand extends Command
{
    /** @var array<string, class-string<UpgradeStep>> */
    private const array STEPS = [
        'lookup-fields' => MigrateLookupFieldsStep::class,
        'email-format' => MigrateEmailFormatStep::class,
        'phone-format' => MigratePhoneFormatStep::class,
        'migrate-validation-format' => MigrateValidationRulesFormatStep::class,
        'clean-multivalue-rules' => CleanMultiValueValidationRulesStep::class,
        'validate-schema' => ValidateSchemaStep::class,
        'clear-caches' => ClearCachesStep::class,
    ];

    public function handle(): int
    {
        $this->displayHeader();

        $isDryRun = (bool) $this->option('dry-run');
        $isForced = (bool) $this->option('force');
        $stepsToSkip = $this->getSkippedSteps();

        if ($isDryRun) {
            $this->warn('Running in DRY RUN mode - no changes will be made');
            $this->newLine();
        }

        if (! $isForced && ! $isDryRun && ! $this->confirm('This will upgrade your custom-fields data. Continue?', true)) {
            $this->info('Upgrade cancelled.');

            return self::SUCCESS;
        }

        $results = $this->runSteps($isDryRun, $stepsToSkip);
        $this->displaySummary($results, $isDryRun);

        return $this->hasErrors($results) ? self::FAILURE : self::SUCCESS;
    }

    private function displayHeader(): void
    {
        $this->newLine();
        $this->line('<fg=cyan>Custom Fields Upgrade: 2.x → 3.x</>');
        $this->line(str_repeat('=', 40));
        $this->newLine();
    }

    /**
     * @return list<string>
     */
    private function getSkippedSteps(): array
    {
        $skipOption = $this->option('skip');

        if (! is_string($skipOption) || $skipOption === '') {
            return [];
        }

        return array_map(trim(...), explode(',', $skipOption));
    }

    /**
     * @param  list<string>  $stepsToSkip
     * @return array<string, UpgradeStepResult>
     */
    private function runSteps(bool $isDryRun, array $stepsToSkip): array
    {
        $results = [];
        $stepNumber = 1;
        $totalSteps = count(self::STEPS) - count($stepsToSkip);

        foreach (self::STEPS as $key => $stepClass) {
            if (in_array($key, $stepsToSkip, true)) {
                $this->line(sprintf('<comment>Skipping: %s</comment>', $key));
                $this->newLine();

                continue;
            }

            /** @var UpgradeStep $step */
            $step = resolve($stepClass);

            $this->displayStepHeader($stepNumber, $totalSteps, $step);

            $result = $step->execute($isDryRun, $this);
            $results[$key] = $result;

            $this->displayStepResult($result);
            $this->newLine();

            $stepNumber++;
        }

        return $results;
    }

    private function displayStepHeader(int $stepNumber, int $totalSteps, UpgradeStep $step): void
    {
        $this->line(sprintf(
            '<fg=white>Step %d/%d: %s</>',
            $stepNumber,
            $totalSteps,
            $step->name()
        ));
        $this->line(str_repeat('-', 50));
        $this->line(sprintf('  <fg=gray>%s</>', $step->description()));
    }

    private function displayStepResult(UpgradeStepResult $result): void
    {
        foreach ($result->warnings as $warning) {
            $this->line(sprintf('  <comment>○</comment> %s', $warning));
        }

        foreach ($result->errors as $error) {
            $this->line(sprintf('  <error>✗</error> %s', $error));
        }

        if ($result->success && $result->itemsProcessed > 0) {
            $this->line(sprintf(
                '  <info>Completed:</info> %d processed%s',
                $result->itemsProcessed,
                $result->itemsFailed > 0 ? sprintf(', %d failed', $result->itemsFailed) : ''
            ));
        }
    }

    /**
     * @param  array<string, UpgradeStepResult>  $results
     */
    private function displaySummary(array $results, bool $isDryRun): void
    {
        $this->newLine();
        $this->line(str_repeat('═', 50));

        $hasErrors = $this->hasErrors($results);

        if ($isDryRun) {
            $this->info('DRY RUN COMPLETE - No changes were made');
        } elseif ($hasErrors) {
            $this->error('UPGRADE COMPLETED WITH ERRORS');
        } else {
            $this->info('UPGRADE COMPLETE');
        }

        $this->line(str_repeat('═', 50));

        // Summary stats
        $totalProcessed = 0;
        $totalFailed = 0;
        foreach ($results as $result) {
            $totalProcessed += $result->itemsProcessed;
            $totalFailed += $result->itemsFailed;
        }

        $this->newLine();
        $this->line(sprintf('  Total items processed: %d', $totalProcessed));
        if ($totalFailed > 0) {
            $this->line(sprintf('  <error>Total items failed: %d</error>', $totalFailed));
        }

        // Manual action reminder
        $this->newLine();
        $this->warn('Manual Action Required:');
        $this->line('  Update config/custom-fields.php to use the new format if needed.');
        $this->line('  See: https://relaticle.github.io/custom-fields/getting-started/upgrade-guide');
    }

    /**
     * @param  array<string, UpgradeStepResult>  $results
     */
    private function hasErrors(array $results): bool
    {
        return collect($results)->contains(fn (UpgradeStepResult $result): bool => ! $result->success);
    }
}
