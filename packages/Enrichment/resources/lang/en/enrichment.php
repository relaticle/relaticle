<?php

declare(strict_types=1);

return [
    'edit_conflict' => 'Someone changed this field. Review the latest value before saving your changes.',
    'autofill' => [
        'label' => 'Fill automatically',
        'off' => 'Off',
        'ai' => 'With AI',
        'mode_required' => 'Choose how this attribute fills.',
        'prompt_required' => 'Write what AI should fill in.',
        'prompt' => 'Prompt',
        'template' => 'Start from a template',
        'templates' => [
            'summarize' => ['label' => 'Summarize this record', 'prompt' => 'Summarize this record in two sentences.'],
            'describe' => ['label' => 'Describe this company', 'prompt' => 'Describe what this company does in one sentence.'],
            'news' => ['label' => 'Recent news', 'prompt' => 'Find the most recent news about this record and sum it up in two sentences.'],
        ],
        'web' => 'Search the web',
        'web_help' => 'Up to 3 searches and 3 page reads for each record. Your workspace must allow web search.',
        'run' => 'Fill with AI',
        'run_column' => 'Fill a column with AI',
        'attribute' => 'Attribute',
        'confirm' => 'Fill',
        'cost' => '{1} Fills 1 value for up to :credits AI credits.|[2,*] Fills :count values for up to :credits AI credits.',
        'free' => '{1} Fills 1 value.|[2,*] Fills :count values.',
        'nothing' => 'Every value is already filled.',
        'queued' => 'AI is filling the values. Each one appears when it is ready.',
        'credits' => 'Your workspace is out of AI credits.',
        'partial' => 'AI is filling :queued of :count values. Your workspace is out of AI credits for the rest.',
        'confidence' => ':percent% confident',
        'never' => 'Not filled by AI yet',
        'sources' => 'Sources',
    ],
    'badge' => 'Enriched',
    'marker' => [
        'enriched' => 'This is an enriched attribute. Relaticle fills it with data from GetLeads, Descovo, Crawl4AI and HarvestAPI.',
        'ai_autofill' => 'AI autofill',
    ],
    'attributes' => [
        'location' => 'Location',
        'description' => 'Description',
        'industry' => 'Industry',
        'employee_range' => 'Employee range',
        'founded_year' => 'Founded year',
        'revenue_range' => 'Revenue range',
    ],
];
