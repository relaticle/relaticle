@use('Relaticle\Sequences\Queries\SequenceReportQuery')

<x-sequences::filter-chip property="owner" icon="lucide-user-round" :label="__('sequences::report.owner')" :chosen="$report['filters']['owner']" :choices="[
    ['key' => '', 'label' => __('sequences::report.all_owners')],
    ...array_map(static fn (array $owner): array => [
        'key' => (string) $owner['id'], 'count' => $owner['runs'],
        'label' => $owner['name'] ?? __($owner['id'] === SequenceReportQuery::NO_OWNER ? 'sequences::report.no_owner' : 'sequences::sequences.former_member'),
    ], $report['owners']),
]" />
