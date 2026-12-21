@php
    $formatStars = function (array $facts): string {
        if ($facts['stars'] === 0) {
            return __('No public GitHub repository');
        }

        return __(':stars stars (as of :date)', [
            'stars' => \Illuminate\Support\Number::format($facts['stars']),
            'date' => \Carbon\CarbonImmutable::parse($facts['stars_verified'])->isoFormat('ll'),
        ]);
    };

    $formatContributors = function (array $facts): string {
        if (! is_int($facts['contributors'])) {
            return isset($facts['source_urls']['repository'])
                ? __('Count not verified')
                : __('Not applicable: closed-source, no public repository');
        }

        return __(':count contributors (as of :date)', [
            'count' => \Illuminate\Support\Number::format($facts['contributors']),
            'date' => \Carbon\CarbonImmutable::parse($facts['contributors_verified'])->isoFormat('ll'),
        ]);
    };

    $rows = [
        'license' => [__('License'), $relaticle['license'], $competitor['license']],
        'pricing' => [__('Pricing model'), $relaticle['pricing'], $competitor['pricing']],
        'stars' => [__('GitHub stars'), $formatStars($relaticle), $formatStars($competitor)],
        'contributors' => [__('Contributors'), $formatContributors($relaticle), $formatContributors($competitor)],
        'stack' => [__('Tech stack'), $relaticle['stack'], $competitor['stack']],
        'ai' => [__('AI & MCP capabilities'), $relaticle['ai'], $competitor['ai']],
        'self_host' => [__('Self-hosting & deployment'), $relaticle['self_host'], $competitor['self_host']],
        'extensibility' => [__('Extensibility'), $relaticle['extensibility'], $competitor['extensibility']],
    ];
@endphp

<div class="bg-rail grid gap-px">
    @foreach ($rows as $fact => [$label, $relaticleValue, $competitorValue])
        <div data-fact="{{ $fact }}" class="bg-rail grid grid-cols-1 gap-px md:grid-cols-12">
            <p class="bg-surface px-6 py-5 text-sm font-medium text-gray-950 md:col-span-3 md:px-10 dark:text-white">{{ $label }}</p>
            <p class="bg-surface px-6 py-5 md:col-span-5 md:px-8">
                <span class="type-label mb-1 block text-gray-500 dark:text-gray-400">{{ $relaticle['name'] }}:</span>
                <span class="type-prose text-gray-700 dark:text-gray-300">{{ $relaticleValue }}</span>
            </p>
            <p class="bg-surface px-6 py-5 md:col-span-4 md:px-8">
                <span class="type-label mb-1 block text-gray-500 dark:text-gray-400">{{ $competitor['name'] }}:</span>
                <span class="type-prose text-gray-700 dark:text-gray-300">{{ $competitorValue }}</span>
            </p>
        </div>
    @endforeach
</div>
