<?php

declare(strict_types=1);

return [
    'title' => 'Access Tokens',

    'sections' => [
        'create' => [
            'title' => 'Create Access Token',
            'description' => 'Access tokens allow third-party services and AI agents to authenticate with our application on your behalf.',
        ],
        'manage' => [
            'title' => 'Manage Access Tokens',
            'description' => 'You may delete any of your existing tokens if they are no longer needed.',
        ],
    ],

    'form' => [
        'name' => 'Token Name',
        'workspace' => 'Workspace',
        'expiration' => 'Expiration',
        'expiration_placeholder' => 'Select expiration...',
        'permissions' => 'Permissions',
        'token' => 'Token',
    ],

    'table' => [
        'columns' => [
            'name' => 'Name',
            'workspace' => 'Workspace',
            'abilities' => 'Permissions',
            'expires_at' => 'Expires',
            'last_used_at' => 'Last Used',
            'created_at' => 'Created',
        ],
        'placeholders' => [
            'no_workspace' => '—',
            'never' => 'Never',
        ],
    ],

    'actions' => [
        'create' => 'Create',
    ],

    'permissions' => [
        'all' => 'All',
        'read' => 'Read',
        'create' => 'Create',
        'update' => 'Update',
        'delete' => 'Delete',
        'email_read' => 'Read email',
        'email_draft' => 'Draft email',
        'email_send' => 'Send email',
        'enrichment' => 'Find LinkedIn profiles',
        'enrichment_description' => 'Share details with search providers to find and save LinkedIn URLs within your monthly limit.',
        'enrichment_requires' => 'Also select :read and :update.',
    ],

    'modals' => [
        'show_token' => [
            'title' => 'Access Token',
            'description' => 'Please copy your new access token. For your security, it won\'t be shown again.',
            'cancel_label' => 'Close',
            'copy_to_clipboard_tooltip' => 'Copy to clipboard',
            'copied_tooltip' => 'Copied!',
        ],
        'permissions' => [
            'title' => 'Access Token Permissions',
            'action_label' => 'Permissions',
            'tooltip' => 'Edit Permissions',
            'heading' => 'Permissions: :name',
        ],
        'delete' => [
            'title' => 'Delete Access Token',
            'description' => 'Are you sure you would like to delete this access token?',
        ],
    ],

    'expirations' => [
        '1' => '1 Day',
        '7' => '7 Days',
        '30' => '30 Days',
        '60' => '60 Days',
        '90' => '90 Days',
        '180' => '180 Days',
        '365' => '1 Year',
        '0' => 'No Expiration',
    ],

    'notifications' => [
        'workspace_not_member' => 'You do not belong to this workspace.',
        'permissions_updated' => 'Access token permissions updated.',
        'deleted' => 'Access token deleted.',
    ],

    'empty_state' => [
        'heading' => 'No access tokens',
        'description' => 'Create a token above to get started.',
    ],

    'connectors' => [
        'title' => 'AI Connectors',
        'description' => 'Assistants and apps, such as Claude, ChatGPT and Maxforms, that you connected through the consent screen. Revoking one immediately invalidates its access.',
        'columns' => [
            'name' => 'Connector',
            'workspace' => 'Workspace',
            'active_tokens' => 'Active tokens',
        ],
        'actions' => [
            'revoke' => 'Revoke',
        ],
        'modals' => [
            'revoke' => [
                'title' => 'Revoke connector',
                'description' => 'The assistant will lose access to this workspace immediately. You can connect it again at any time.',
            ],
        ],
        'notifications' => [
            'revoked' => 'Connector revoked.',
        ],
        'empty_state' => [
            'heading' => 'No AI connectors',
            'description' => 'Connect Relaticle from Claude or ChatGPT and the connector will appear here.',
        ],
    ],

    'integrations' => [
        'heading' => 'What to do next',
        'api_link' => 'REST API',
        'api_description' => 'Manage CRM data programmatically.',
        'mcp_link' => 'MCP Server',
        'mcp_description' => 'Connect AI assistants like Claude.',
        'forms_link' => 'Web forms',
        'forms_description' => 'Turn form submissions into records with Maxforms.',
    ],

    'user_menu' => 'Access Tokens',
];
