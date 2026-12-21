<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MediaCollection;
use App\Models\People;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * @extends Factory<People>
 */
final class PeopleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'workspace_id' => Workspace::factory(),
        ];
    }

    /** @phpstan-return static */
    public function configure(): static
    {
        $factory = $this->sequence(fn (Sequence $sequence): array => [
            'created_at' => now()->subMinutes($sequence->index),
            'updated_at' => now()->subMinutes($sequence->index),
        ]);

        if (config('scribe.generating')) {
            return $factory->state(['workspace_id' => (string) Str::ulid()]);
        }

        return $factory;
    }

    public function withAvatar(): static
    {
        return $this->afterCreating(function (People $person): void {
            $person->addMedia(UploadedFile::fake()->image('avatar.jpg', 400, 300))
                ->withAttributes(['workspace_id' => $person->workspace_id])
                ->toMediaCollection(MediaCollection::Avatar->value);
        });
    }
}
