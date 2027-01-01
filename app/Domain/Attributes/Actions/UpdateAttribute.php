<?php

declare(strict_types=1);

namespace App\Domain\Attributes\Actions;

use App\Actions\CustomAttributes\SetCustomAttributeOptions;
use App\Actions\CustomAttributes\UpdateCustomAttribute;
use App\Models\CustomAttribute;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class UpdateAttribute
{
    public function __construct(
        private UpdateCustomAttribute $updateAttribute,
        private SetCustomAttributeOptions $setOptions,
    ) {}

    /**
     * Saves an attribute and its options together, or neither.
     *
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>|null  $options  what `SetCustomAttributeOptions` takes, or null to leave them alone
     */
    public function execute(User $user, CustomAttribute $attribute, array $changes, ?array $options = null): void
    {
        DB::transaction(function () use ($user, $attribute, $changes, $options): void {
            if ($changes !== []) {
                $attribute = $this->updateAttribute->execute($user, $attribute, $changes);
            }

            if ($options !== null) {
                // Removing an option here clears it from records, as deleting a board stage does.
                $this->setOptions->execute($user, $attribute, $options, capsClears: false);
            }
        });
    }
}
