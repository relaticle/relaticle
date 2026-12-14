<?php

declare(strict_types=1);

return [
    'summary' => [
        'approved' => [
            'full' => ':owner a partagé l\'e-mail et les pièces jointes',
            'subject' => ':owner a partagé l\'objet',
        ],
        'denied' => [
            'full' => ':owner a refusé votre demande d\'accès à l\'e-mail et aux pièces jointes',
            'subject' => ':owner a refusé votre demande d\'accès à l\'objet',
        ],
        'expired' => [
            'full' => 'Votre demande d\'accès à l\'e-mail et aux pièces jointes envoyée à :owner a expiré',
            'subject' => 'Votre demande d\'accès à l\'objet envoyée à :owner a expiré',
        ],
    ],
    'changed' => 'Les droits d\'accès ont changé depuis l\'approbation de votre demande.',
    'unavailable' => 'Cet e-mail est indisponible.',
    'view_request' => 'Voir la demande',
    'retry' => 'Renouveler la demande',
    'approved' => [
        'title' => 'Accès à l\'e-mail accordé',
        'body' => ':owner a accepté votre demande.',
        'body_without_owner' => 'Votre demande a été acceptée.',
    ],

    'denied' => [
        'title' => 'Accès à l\'e-mail refusé',
        'body' => ':owner a refusé votre demande.',
        'body_without_owner' => 'Votre demande a été refusée.',
    ],

    'expired' => [
        'title' => 'Demande d\'accès à l\'e-mail expirée',
        'body' => ':owner n\'a pas répondu à temps.',
        'body_without_owner' => 'Votre demande a expiré sans réponse.',
    ],

    'mail' => [
        'subject_line' => 'Objet : :subject',
        'action_view' => 'Voir l\'e-mail',
    ],
];
