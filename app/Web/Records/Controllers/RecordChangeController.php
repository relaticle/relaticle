<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Company\DeleteCompany;
use App\Domain\Companies\Actions\ForceDeleteCompany;
use App\Domain\Companies\Actions\RestoreCompany;
use App\Domain\Records\Support\RecordTable;
use App\Models\Company;
use App\Models\User;
use App\Support\CustomAttributes\RestoreConflictMessage;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Relaticle\CustomAttributes\Exceptions\UniqueCustomAttributeValueTaken;

final readonly class RecordChangeController
{
    public const array CHANGES = ['delete', 'restore', 'force-delete'];

    public function __construct(
        private RecordTable $table,
        private RestoreConflictMessage $conflicts,
    ) {}

    public function update(Request $request, #[RouteParameter('records')] RecordPage $records, #[RouteParameter('change')] string $change, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:'.RecordTable::MAX_SELECTED], 'ids.*' => ['string']]);
        $refusals = [];

        foreach ($this->table->records($records, $request->array('ids')) as $record) {
            try {
                $this->change($user, $record, $change);
            } catch (UniqueCustomAttributeValueTaken) {
                $refusals[] = __('filament/panel.restore_blocked.bulk_line', [
                    'record' => $record->name,
                    'conflict' => $this->conflicts->for($record, static fn (Model $holder): ?string => $holder->getAttribute($records->entity()->titleColumn())),
                ]);
            }
        }

        if ($refusals !== []) {
            return response()->json([
                'status' => 'warning',
                'title' => trans_choice('filament/panel.restore_blocked.bulk_title', count($refusals), ['count' => Number::format(count($refusals))]),
                'body' => implode(' ', $refusals),
            ]);
        }

        return response()->json([
            'status' => 'success',
            'title' => __($change === 'restore' ? 'filament-actions::restore.single.notifications.restored.title' : 'filament-actions::delete.single.notifications.deleted.title'),
        ]);
    }

    private function change(User $user, Company $record, string $change): void
    {
        match ($change) {
            'restore' => resolve(RestoreCompany::class)->execute($user, $record),
            'force-delete' => resolve(ForceDeleteCompany::class)->execute($user, $record),
            default => resolve(DeleteCompany::class)->execute($user, $record),
        };
    }
}
