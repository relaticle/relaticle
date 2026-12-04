<?php

declare(strict_types=1);

return [
    'copy_code' => 'Copy code to clipboard',
    'agent_index' => 'For AI agents, every page of these docs is listed in Markdown at :url.',
    'stale_translation' => 'This page changed after it was translated, so you are reading the English version.',
    'menu' => [
        'open_in_chatgpt' => 'Open in ChatGPT',
        'open_in_claude' => 'Open in Claude',
        'prompt' => 'Read :url and answer my questions about it.',
    ],
    'feedback' => [
        'question' => 'Was this page helpful?',
        'yes' => 'Yes',
        'no' => 'No',
        'comment_label' => 'What was missing or wrong?',
        'comment_hint' => 'Optional, up to 500 characters.',
        'send' => 'Send',
        'thanks' => 'Thanks for your feedback.',
        'failed' => 'Your answer was not sent. Try again.',
        'reload' => 'Your session expired. Reload the page and try again.',
    ],
    'hub' => [
        'questions_heading' => 'Common questions',
        'questions' => [
            'help' => [
                'custom_attribute' => ['question' => 'How do I add a custom attribute?', 'search' => 'add attribute'],
                'roles' => ['question' => 'What can each role do?', 'search' => 'roles'],
                'restore' => ['question' => 'Can I restore a deleted record?', 'search' => 'restore deleted'],
                'approval' => ['question' => 'Does the AI assistant change records without asking?', 'search' => 'approve changes'],
            ],
            'docs' => [
                'docker' => ['question' => 'How do I self-host Relaticle with Docker?', 'search' => 'self-hosting docker'],
                'upgrade' => ['question' => 'How do I upgrade a self-hosted install?', 'search' => 'upgrading'],
                'authentication' => ['question' => 'How do I authenticate REST API requests?', 'search' => 'api authentication'],
                'rate_limits' => ['question' => 'What are the REST API rate limits?', 'search' => 'api rate limits'],
            ],
        ],
        'start_here' => 'Start here',
        'start_here_intro' => 'Go from an empty workspace to a working pipeline.',
        'connect_agent' => 'Connect an AI agent',
        'connect_agent_intro' => 'Read and update your CRM from the assistant you already use.',
        'browse' => 'Browse by topic',
        'building' => 'Building on Relaticle?',
    ],
    'tabs' => [
        'help' => 'Help',
        'developers' => 'Developers',
        'api' => 'API',
    ],
    'facts' => [
        'plan' => 'Plan',
        'workspace_requests' => 'Requests a minute per workspace',
        'token_reads' => 'Reads a minute per token',
        'token_writes' => 'Writes a minute per token',
        'billed_monthly' => 'Billed monthly',
        'billed_yearly' => 'Billed yearly',
        'credits' => 'AI credits a month',
        'mailboxes' => 'Connected mailboxes',
        'throughput' => 'REST API and MCP throughput',
        'messages' => 'Messages a minute',
        'a_month' => ':price a month',
        'a_year' => ':price a year (:per_month a month)',
        'from_a_year' => 'From :price a year',
        'yearly_only' => 'Yearly only',
        'unlimited' => 'Unlimited',
        'standard_throughput' => 'Standard',
        'multiplied_throughput' => ':multiplierx standard',
        'trial' => ':plan trial',
    ],
];
