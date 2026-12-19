<?php

declare(strict_types=1);

namespace App\Actions\Views;

use App\Models\CustomAttribute;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;

final readonly class MoveBoardCard
{
    public function execute(User $user, Model&HasCustomAttributes $card, string $positionAttribute, string $position, CustomAttribute $columnField, ?string $columnValue): void
    {
        abort_unless($user->can('update', $card), 403);

        $card->update([$positionAttribute => $position]);
        $card->saveCustomAttributeValue($columnField, $columnValue);
    }
}
