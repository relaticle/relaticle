<?php

declare(strict_types=1);

namespace App\Actions\Views;

use App\Actions\Task\ChangeTask;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;

final readonly class MoveBoardCard
{
    public function __construct(private ChangeTask $change) {}

    public function execute(User $user, Model&HasCustomAttributes $card, string $positionAttribute, string $position, CustomAttribute $columnField, ?string $columnValue): void
    {
        abort_unless($user->can('update', $card), 403);

        $move = static function (Model&HasCustomAttributes $record) use ($positionAttribute, $position, $columnField, $columnValue): void {
            $record->update([$positionAttribute => $position]);
            $record->saveCustomAttributeValue($columnField, $columnValue);
        };
        if ($card instanceof Task) {
            $this->change->execute($user, $card, $move);

            return;
        }

        $move($card);
    }
}
