<?php

declare(strict_types=1);

return [
    // The public site's languages, a subset of app.available_locales: each needs packages/Cloud/lang
    // and the help content translated before it joins, or the site serves English under its prefix.
    'locales' => ['en', 'de', 'es', 'fr', 'it'],

    'testimonials' => [],

    'logos' => [],

    'docs' => [
        // Matched in order and the first hit is stored, so Anthropic stays last: Claude agents name anthropic.com.
        'agent_user_agents' => [
            'GPTBot',
            'OAI-SearchBot',
            'ChatGPT-User',
            'ClaudeBot',
            'Claude-User',
            'Claude-SearchBot',
            'Claude-Web',
            'PerplexityBot',
            'Perplexity-User',
            'Bytespider',
            'Anthropic',
        ],
    ],
];
