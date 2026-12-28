<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Company\DeleteCompany;
use App\Actions\Company\ForceDeleteCompany;
use App\Actions\Company\RestoreCompany;
use App\Models\Company;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use App\Support\CustomAttributes\RestoreConflictMessage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Relaticle\CustomAttributes\Exceptions\UniqueCustomAttributeValueTaken;

final readonly class CompanyRecordsController
{
    public const array CHANGES = ['delete', 'restore', 'force-delete'];

    private const int MAX_RECORDS = 500;

    public function __construct(
        private CompaniesTable $table,
        private DeleteCompany $delete,
        private RestoreCompany $restore,
        private ForceDeleteCompany $forceDelete,
        private RestoreConflictMessage $conflicts,
    ) {}

    public function update(Request $request, #[RouteParameter('change')] string $change, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:'.self::MAX_RECORDS], 'ids.*' => ['string']]);
        $refusals = [];

        foreach (Company::withTrashed()->whereBelongsTo($this->table->workspace())->findMany($request->array('ids')) as $company) {
            try {
                match ($change) {
                    'restore' => $this->restore->execute($user, $company),
                    'force-delete' => $this->forceDelete->execute($user, $company),
                    default => $this->delete->execute($user, $company),
                };
            } catch (UniqueCustomAttributeValueTaken) {
                $refusals[] = __('filament/panel.restore_blocked.bulk_line', [
                    'record' => $company->name,
                    'conflict' => $this->conflicts->for($company, static fn (Model $holder): ?string => $holder instanceof Company ? $holder->name : null),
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
}
