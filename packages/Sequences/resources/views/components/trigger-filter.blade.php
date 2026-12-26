@use('App\Enums\FilterCondition')

<ul class="space-y-1">
    @foreach ($conditions as $key => $operand)
        <li class="flex flex-wrap gap-x-1.5 gap-y-1">
            @if (! is_int($key))
                <span class="font-medium">{{ ! str_starts_with($key, '$') ? str($key)->headline() : match ($key) {
                    '$eq' => FilterCondition::Is->label(),
                    '$gt' => '>', '$gte' => '≥', '$lt' => '<', '$lte' => '≤',
                    '$in' => FilterCondition::IsAnyOf->label(), '$not_in' => FilterCondition::IsNoneOf->label(),
                    '$has_any' => FilterCondition::HasAnyOf->label(), '$has_none' => FilterCondition::HasNoneOf->label(),
                    '$and', '$or', '$not' => strtoupper(substr($key, 1)),
                    '$is_empty' => ($operand ? FilterCondition::IsEmpty : FilterCondition::IsNotEmpty)->label(),
                    default => FilterCondition::tryFrom(substr($key, 1))?->label() ?? str(substr($key, 1))->headline(),
                } }}</span>
            @endif
            @if (is_array($operand))
                <div class="min-w-0 border-s border-gray-200 ps-2 dark:border-white/20">
                    @include('sequences::components.trigger-filter', ['conditions' => $operand])
                </div>
            @elseif ($key !== '$is_empty')
                <span class="text-gray-950 dark:text-white">{{ is_string($operand) ? $operand : json_encode($operand) }}</span>
            @endif
        </li>
    @endforeach
</ul>
