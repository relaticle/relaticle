<?php

declare(strict_types=1);

namespace App\Queries\Sorts;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\JoinClause;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\VisibleEmailScope;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Spatie\QueryBuilder\Sorts\Sort;

/**
 * @implements Sort<Model>
 */
final readonly class VisibleLastEmailSort implements Sort
{
    private const string ALIAS = 'visible_last_emails';

    public function __construct(private User $user) {}

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function __invoke(Builder $query, bool $descending, string $property): void
    {
        $model = $query->getModel();

        $latestByRecord = Email::query()
            ->withGlobalScope('visible', new VisibleEmailScope($this->user))
            ->join('emailables', 'emailables.email_id', '=', 'emails.id')
            ->where('emailables.emailable_type', $model->getMorphClass())
            ->whereIn('emailables.emailable_id', $query->clone()->reorder()->select($model->getQualifiedKeyName())->toBase())
            ->whereNotIn('emailables.emailable_id', resolve(EmailVisibilityService::class)->hiddenMailboxRecordIds($model, (string) $this->user->current_workspace_id))
            ->where('emails.is_internal', false)
            ->whereNotNull('emails.sent_at')
            ->groupBy('emailables.emailable_id')
            ->select('emailables.emailable_id')
            ->selectRaw('max(emails.sent_at) as visible_last_email_at')
            ->toBase();

        if ($query->getQuery()->columns === null) {
            $query->select($model->qualifyColumn('*'));
        }

        $query
            ->leftJoinSub($latestByRecord, self::ALIAS, function (JoinClause $join) use ($model): void {
                $join->on(self::ALIAS.'.emailable_id', '=', $model->getQualifiedKeyName());
            })
            ->orderByRaw(self::ALIAS.'.visible_last_email_at '.($descending ? 'desc' : 'asc').' nulls last');
    }
}
