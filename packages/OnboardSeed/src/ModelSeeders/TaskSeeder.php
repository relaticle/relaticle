<?php

declare(strict_types=1);

namespace Relaticle\OnboardSeed\ModelSeeders;

use App\Enums\CustomAttributes\TaskField as TaskCustomAttribute;
use App\Models\Task;
use App\Models\Workspace;
use Carbon\CarbonInterface;
use Exception;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Relaticle\OnboardSeed\Support\BaseModelSeeder;
use Relaticle\OnboardSeed\Support\FixtureRegistry;

final class TaskSeeder extends BaseModelSeeder
{
    protected string $modelClass = Task::class;

    protected string $entityType = 'tasks';

    protected array $fieldCodes = [
        TaskCustomAttribute::DESCRIPTION->value,
        TaskCustomAttribute::DUE_DATE->value,
        TaskCustomAttribute::STATUS->value,
        TaskCustomAttribute::PRIORITY->value,
    ];

    protected function createEntitiesFromFixtures(Workspace $workspace, Authenticatable $user): void
    {
        $fixtures = $this->loadEntityFixtures();

        foreach ($fixtures as $key => $data) {
            $task = $this->createTaskFromFixture($workspace, $user, $key, $data);

            // The dashboard's "My tasks" panel reads task_user, so seeded tasks must be
            // assigned to the new owner. Attaching CRM people alone leaves a brand-new
            // workspace showing an empty task list on its very first screen.
            $task->assignees()->syncWithoutDetaching([$user->getAuthIdentifier()]);

            if (isset($data['assigned_people']) && is_array($data['assigned_people'])) {
                $this->assignPeopleToTask($task, $data['assigned_people']);
            }
        }
    }

    /**
     * Assign people to a task based on people keys
     *
     * @param  array<int, string>  $peopleKeys
     */
    private function assignPeopleToTask(Task $task, array $peopleKeys): void
    {
        foreach ($peopleKeys as $personKey) {
            $person = FixtureRegistry::get('people', $personKey);

            if (! $person instanceof Model) {
                Log::warning("Person not found for task assignment: {$personKey}");

                continue;
            }

            try {
                $task->people()->attach($person->getKey());
            } catch (Exception $e) {
                report($e);
            }
        }
    }

    /**
     * Create a task from fixture data
     *
     * @param  array<string, mixed>  $data
     */
    private function createTaskFromFixture(
        Workspace $workspace,
        Authenticatable $user,
        string $key,
        array $data
    ): Task {
        $attributes = [
            'title' => $data['title'],
            'workspace_id' => $workspace->id,
        ];

        $customAttributes = $data['custom_attributes'] ?? [];

        // Define field mappings for custom processing
        $fieldMappings = [
            TaskCustomAttribute::DUE_DATE->value => fn (mixed $value): mixed => is_string($value)
                ? $this->formatDate($this->evaluateTemplateExpression($value))
                : $value,
            TaskCustomAttribute::STATUS->value => 'option',
            TaskCustomAttribute::PRIORITY->value => 'option',
        ];

        // Process custom attributes using utility method
        $processedFields = $this->processCustomAttributeValues($customAttributes, $fieldMappings);

        /** @var Task */
        return $this->registerEntityFromFixture($key, $attributes, $processedFields, $workspace, $user);
    }

    /**
     * Format a date value for the task due date
     *
     * @param  mixed  $dateValue  The date value returned from template expression
     * @return string The formatted date string
     */
    private function formatDate(mixed $dateValue): string
    {
        if ($dateValue instanceof CarbonInterface) {
            return $dateValue->format('Y-m-d H:i:s');
        }

        return (string) $dateValue;
    }
}
